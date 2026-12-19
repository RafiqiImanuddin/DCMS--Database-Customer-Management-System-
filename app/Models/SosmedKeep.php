<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SosmedKeep extends Model
{
    use HasFactory;

    protected $table = 'sosmed_keeps';

    protected $guarded = ['id'];

    /** @var array<int, string> */
    public const DELETED_STATUSES = [
        'DIHAPUS GRUP',
        'HAPUS GRUP',
        'DELETED_IN_GROUP',
        'HAPUS',
    ];

    protected $casts = [
        'keep_timestamp' => 'datetime',
        'tanggal_input_ar' => 'datetime',
        'fu_h1_sent_at' => 'datetime',
        'reaction_queue' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (SosmedKeep $keep): void {
            if (self::hasValidReportAr($keep->report_ar)) {
                $keep->status = self::resolveAutoStatusFromReportAr($keep->status, $keep->report_ar);
            }

            if (! Schema::hasColumn($keep->getTable(), 'kode_sosmed_norm')) {
                return;
            }

            $norm = User::normalizeKodeSosmed($keep->kode_sosmed ?: $keep->remarks);
            $keep->kode_sosmed_norm = $norm !== '' ? $norm : null;
        });
    }

    /**
     * Pastikan nilai Report AR benar-benar berisi nomor dokumen yang valid (bukan placeholder).
     */
    public static function hasValidReportAr(?string $reportAr): bool
    {
        $clean = trim((string) $reportAr);
        if ($clean === '') {
            return false;
        }

        return ! in_array(strtoupper($clean), ['-', '—', '--', '""', 'NULL', 'N/A', 'NA'], true);
    }

    /**
     * Otomatis selesaikan status Format Keep menjadi WIN jika Report AR valid tersedia,
     * dengan tetap menghormati status eksplisit seperti DIHAPUS GRUP, NEED TO CHECK, atau LOSE.
     */
    public static function resolveAutoStatusFromReportAr(?string $currentStatus, ?string $reportAr, bool $forceManualAr = false): string
    {
        $normStatus = strtoupper(trim((string) $currentStatus));
        $deletedStatuses = self::DELETED_STATUSES;

        if (! self::hasValidReportAr($reportAr)) {
            return $normStatus !== '' ? $normStatus : 'PENDING';
        }

        if (in_array($normStatus, $deletedStatuses, true)) {
            return $normStatus;
        }

        if (
            ! $forceManualAr &&
            (
                $normStatus === 'NEED TO CHECK' ||
                $normStatus === 'LOSE' ||
                $normStatus === 'TAKE OUT' ||
                str_contains($normStatus, 'CANCEL') ||
                str_contains($normStatus, 'BATAL')
            )
        ) {
            return $normStatus;
        }

        return 'WIN';
    }

    /**
     * Scope visibilitas data Format Keep berdasarkan role & kode admin sosmed user login.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return $query;
        }

        if (Schema::hasColumn($this->getTable(), 'kode_sosmed_norm')) {
            return $query->where('kode_sosmed_norm', $userNorm);
        }

        return $query->whereRaw('UPPER(TRIM(COALESCE(kode_sosmed, ""))) LIKE ?', ['%' . $userNorm . '%']);
    }

    /**
     * Cek apakah akun berhak membaca/mengubah baris Format Keep ini.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->canViewAllOperationalData()) {
            return true;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return false;
        }

        $rowNorm = User::normalizeKodeSosmed($this->kode_sosmed_norm ?: ($this->kode_sosmed ?: $this->remarks));

        return $rowNorm !== '' && $rowNorm === $userNorm;
    }
}
