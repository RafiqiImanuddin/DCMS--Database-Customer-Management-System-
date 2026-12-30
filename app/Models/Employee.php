<?php

namespace App\Models;

use Database\Seeders\SosmedDefaultAccountsSeeder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'nik',
    'name',
    'role',
    'level',
    'target',
    'cabang',
    'phone',
    'email',
    'status',
    'joined_date',
    'avatar_color',
    'notes',
])]
class Employee extends Model
{
    use HasFactory;

    public const SETTINGS_SOSMED_MAP_KEY = 'employee_sosmed_map';

    /**
     * Ambil peta relasi eksplisit employee_id -> kode Sosmed normal (mis. "SOSMED 15").
     *
     * @return array<int, string>
     */
    public static function getSosmedMap(): array
    {
        $raw = Setting::get(self::SETTINGS_SOSMED_MAP_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $normalized = [];
        foreach ($decoded as $empId => $kode) {
            $id = (int) $empId;
            $norm = User::normalizeKodeSosmed((string) $kode);
            if ($id > 0 && $norm !== '') {
                $normalized[$id] = $norm;
            }
        }

        return $normalized;
    }

    /**
     * Simpan atau hapus pemetaan eksplisit Kode Sosmed untuk karyawan tertentu.
     */
    public static function setSosmedMapping(int $employeeId, ?string $rawKode): void
    {
        if ($employeeId <= 0) {
            return;
        }

        $map = self::getSosmedMap();
        $norm = User::normalizeKodeSosmed($rawKode);
        if ($norm === '') {
            unset($map[$employeeId]);
        } else {
            $map[$employeeId] = $norm;
        }

        Setting::set(self::SETTINGS_SOSMED_MAP_KEY, json_encode($map, JSON_PRETTY_PRINT));
    }

    /**
     * Ekstrak kode Sosmed kanonik (mis. "SOSMED 15") hanya jika teks mengandung pola SOSMED/.SOS.
     */
    public static function extractSosmedCode(?string $raw): string
    {
        $val = strtoupper(trim((string) $raw));
        if ($val === '') {
            return '';
        }

        if (preg_match('/\bSOSMED\s*[-_.]*\s*0*(\d+)/i', $val, $m)) {
            return 'SOSMED ' . (int) $m[1];
        }

        if (preg_match('/\.SOS\.0*(\d+)\b/i', $val, $m)) {
            return 'SOSMED ' . (int) $m[1];
        }

        return '';
    }

    /**
     * Ambil daftar pilihan kode Sosmed yang tersedia untuk form pemetaan karyawan.
     *
     * @return array<int, string>
     */
    public static function availableSosmedOptions(): array
    {
        $codes = [];
        foreach (SosmedDefaultAccountsSeeder::DEFAULT_NUMBERS as $num) {
            $codes[] = "SOSMED {$num}";
        }

        try {
            $userCodes = User::query()
                ->whereNotNull('kode_sosmed_norm')
                ->where('kode_sosmed_norm', '!=', '')
                ->pluck('kode_sosmed_norm')
                ->all();
            foreach ($userCodes as $uc) {
                $norm = User::normalizeKodeSosmed((string) $uc);
                if ($norm !== '') {
                    $codes[] = $norm;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan bila schema lama belum memiliki kode_sosmed_norm
        }

        foreach (self::getSosmedMap() as $mappedCode) {
            if ($mappedCode !== '') {
                $codes[] = $mappedCode;
            }
        }

        $codes = array_values(array_unique($codes));
        natsort($codes);

        return array_values($codes);
    }

    /**
     * Resolusi kode Sosmed efektif milik karyawan ini (eksplisit -> NIK -> nama -> catatan -> email).
     *
     * @param  array<int, string>|null  $explicitMap
     */
    public function resolvedKodeSosmed(?array $explicitMap = null): string
    {
        $explicitMap ??= self::getSosmedMap();
        if (isset($explicitMap[$this->id]) && $explicitMap[$this->id] !== '') {
            return $explicitMap[$this->id];
        }

        foreach ([$this->nik, $this->name, $this->notes, $this->email] as $candidate) {
            $extracted = self::extractSosmedCode((string) $candidate);
            if ($extracted !== '') {
                return $extracted;
            }
        }

        return '';
    }

    /**
     * Cek apakah baris karyawan ini terhubung dengan Kode Sosmed / akun user tertentu.
     *
     * @param  array<int, string>|null  $explicitMap
     */
    public function matchesSosmedCode(string $kodeNorm, ?array $explicitMap = null, ?User $user = null): bool
    {
        $target = User::normalizeKodeSosmed($kodeNorm);
        if ($target === '') {
            return false;
        }

        $explicitMap ??= self::getSosmedMap();

        // Jika sudah ada pemetaan eksplisit untuk kode target, utamakan karyawan yang dipetakan tersebut
        $hasExplicitForTarget = in_array($target, $explicitMap, true);
        if ($hasExplicitForTarget) {
            return ($explicitMap[$this->id] ?? '') === $target;
        }

        // Jika karyawan ini secara eksplisit dipetakan ke kode Sosmed lain, jangan cocokkan via fallback
        if (isset($explicitMap[$this->id]) && $explicitMap[$this->id] !== '') {
            return false;
        }

        if ($this->resolvedKodeSosmed($explicitMap) === $target) {
            return true;
        }

        if ($user && trim((string) $user->email) !== '' && trim((string) $this->email) !== '') {
            return strtolower(trim((string) $user->email)) === strtolower(trim((string) $this->email));
        }

        return false;
    }

    /**
     * Batasi query karyawan agar akun Admin Sosmed hanya melihat data miliknya (fail-closed).
     */
    public function scopeForSosmedUser(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        $kodeNorm = $user->normalizedKodeSosmed();
        if ($kodeNorm === '') {
            return $query->whereRaw('1 = 0');
        }

        $explicitMap = self::getSosmedMap();
        $candidates = (clone $query)->select(['id', 'nik', 'name', 'notes', 'email'])->get();
        $matchedIds = $candidates
            ->filter(fn (self $emp): bool => $emp->matchesSosmedCode($kodeNorm, $explicitMap, $user))
            ->pluck('id')
            ->all();

        if (empty($matchedIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', $matchedIds);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_date' => 'date',
            'target' => 'float',
        ];
    }

    /**
     * Get all assessments for this employee.
     *
     * @return HasMany<SalesAssessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(SalesAssessment::class);
    }

    /**
     * Get assessment for a specific period or date.
     *
     * @param string|null $period YYYY-MM-DD or YYYY-MM
     * @return HasOne<SalesAssessment, $this>
     */
    public function assessmentForPeriod(?string $period = null): HasOne
    {
        $relation = $this->hasOne(SalesAssessment::class);

        if ($period !== null) {
            $relation->where('period', $period);
        }

        return $relation;
    }

    /**
     * Get recent daily assessments for history / trend tracking.
     *
     * @return HasMany<SalesAssessment, $this>
     */
    public function recentAssessments(): HasMany
    {
        return $this->hasMany(SalesAssessment::class)
            ->where('period', 'like', '____-__-__')
            ->orderBy('period', 'desc')
            ->limit(10);
    }

    /**
     * Get initials of employee name (e.g. Siti Rahmawati -> SR).
     */
    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/', trim($this->name));
        if (empty($words)) {
            return 'EM';
        }

        if (count($words) === 1) {
            return strtoupper(substr($words[0], 0, 2));
        }

        return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    }

    /**
     * Check if employee is currently active.
     */
    public function isActive(): bool
    {
        return ($this->status ?? 'active') === 'active';
    }
}
