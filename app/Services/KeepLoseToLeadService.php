<?php

namespace App\Services;

use App\Models\BroadcastReport;
use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Models\SosmedKeep;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class KeepLoseToLeadService
{
    /**
     * Status keep yang dikategorikan sebagai transaksi batal/lose dan layak dianalisis ulang.
     *
     * @var array<int, string>
     */
    public const LOSE_STATUSES = [
        'LOSE',
        'TAKE OUT',
        'CANCEL',
        'BATAL',
    ];

    /**
     * Ambil daftar opsi filter (Periode, Cabang, Brand/Item) dari data keep berstatus LOSE.
     *
     * @return array{periods: array<int, string>, branches: array<int, string>, brands: array<int, string>}
     */
    public function getFilterOptions(): array
    {
        if (! Schema::hasTable('sosmed_keeps')) {
            return ['periods' => [], 'branches' => [], 'brands' => []];
        }

        $placeholders = implode(', ', array_fill(0, count(self::LOSE_STATUSES), '?'));
        $rows = SosmedKeep::query()
            ->whereRaw("UPPER(TRIM(COALESCE(status, ''))) IN ({$placeholders})", self::LOSE_STATUSES)
            ->select(['periode', 'cabang', 'item'])
            ->toBase()
            ->get();

        $periodWeights = [];
        $branches = [];
        $brands = [];

        foreach ($rows as $row) {
            $periode = trim((string) ($row->periode ?? ''));
            if ($periode !== '' && $periode !== 'Desember-99') {
                $periodWeights[$periode] = $this->periodSortWeight($periode);
            }

            $cabang = strtoupper(trim((string) ($row->cabang ?? '')));
            if ($cabang !== '' && $cabang !== '-' && $cabang !== '""') {
                $branches[$cabang] = true;
            }

            $brand = strtoupper(trim((string) ($row->item ?? '')));
            if ($brand !== '' && $brand !== '-') {
                $brands[$brand] = true;
            }
        }

        arsort($periodWeights);
        $sortedBranches = array_keys($branches);
        sort($sortedBranches);
        $sortedBrands = array_keys($brands);
        sort($sortedBrands);

        return [
            'periods' => array_keys($periodWeights),
            'branches' => $sortedBranches,
            'brands' => $sortedBrands,
        ];
    }

    /**
     * Analisa kandidat customer LOSE dari sosmed_keeps dengan proteksi anti-spam dan smart suppression.
     *
     * @param  array{
     *     periode?: ?string,
     *     cabang?: ?string,
     *     brand?: ?string,
     *     reason_segment?: ?string,
     *     min_age_days?: int,
     *     cooldown_days?: int,
     *     classification?: ?string
     * }  $filters
     * @return array{
     *     stats: array{
     *         raw_lose_rows: int,
     *         invalid_phone: int,
     *         too_recent: int,
     *         suppressed_won_active: int,
     *         suppressed_cooldown: int,
     *         suppressed_reason_mismatch: int,
     *         duplicate_phone_merged: int,
     *         ready_count: int,
     *         reason_breakdown: array{harga: int, stok: int, kredit: int, no_respon: int, lainnya: int}
     *     },
     *     preview: array<int, array<string, mixed>>,
     *     candidates: array<int, array<string, mixed>>
     * }
     */
    public function analyzeCandidates(array $filters, WatzapService $watzap): array
    {
        $stats = [
            'raw_lose_rows' => 0,
            'invalid_phone' => 0,
            'too_recent' => 0,
            'suppressed_won_active' => 0,
            'suppressed_cooldown' => 0,
            'suppressed_reason_mismatch' => 0,
            'duplicate_phone_merged' => 0,
            'ready_count' => 0,
            'reason_breakdown' => [
                'harga' => 0,
                'stok' => 0,
                'kredit' => 0,
                'no_respon' => 0,
                'lainnya' => 0,
            ],
        ];

        if (! Schema::hasTable('sosmed_keeps')) {
            return ['stats' => $stats, 'preview' => [], 'candidates' => []];
        }

        $periode = trim((string) ($filters['periode'] ?? 'ALL'));
        $cabang = strtoupper(trim((string) ($filters['cabang'] ?? 'ALL')));
        $brand = strtoupper(trim((string) ($filters['brand'] ?? 'ALL')));
        $reasonSegment = strtolower(trim((string) ($filters['reason_segment'] ?? 'ALL')));
        $minAgeDays = max(0, min(90, (int) ($filters['min_age_days'] ?? 3)));
        $cooldownDays = max(0, min(90, (int) ($filters['cooldown_days'] ?? 7)));
        $targetClassification = strtolower(trim((string) ($filters['classification'] ?? 'auto')));

        $placeholders = implode(', ', array_fill(0, count(self::LOSE_STATUSES), '?'));
        $query = SosmedKeep::query()
            ->whereRaw("UPPER(TRIM(COALESCE(status, ''))) IN ({$placeholders})", self::LOSE_STATUSES)
            ->orderByDesc('keep_timestamp')
            ->orderByDesc('id');

        if ($periode !== '' && strtoupper($periode) !== 'ALL') {
            $query->where('periode', $periode);
        }

        if ($cabang !== '' && $cabang !== 'ALL') {
            $query->whereRaw("UPPER(TRIM(COALESCE(cabang, ''))) = ?", [$cabang]);
        }

        if ($brand !== '' && $brand !== 'ALL') {
            $query->whereRaw("UPPER(TRIM(COALESCE(item, ''))) = ?", [$brand]);
        }

        $loseRows = $query->toBase()->get([
            'id', 'keep_timestamp', 'created_at', 'nama', 'nomor_wa', 'barang_keep',
            'cabang', 'item', 'status', 'feedback_tim_fu', 'nama_toko_kompetitor',
            'user_kredit', 'periode',
        ]);

        $stats['raw_lose_rows'] = $loseRows->count();
        if ($loseRows->isEmpty()) {
            return ['stats' => $stats, 'preview' => [], 'candidates' => []];
        }

        $activeOrWonByLast9 = $this->loadActiveOrWonKeepPhonesMap();
        $cooldownPhonesByLast9 = $cooldownDays > 0 ? $this->loadBroadcastCooldownPhonesMap($cooldownDays) : [];
        $cutoffAge = $minAgeDays > 0 ? now('Asia/Makassar')->subDays($minAgeDays) : null;

        /** @var array<string, array<string, mixed>> $uniqueByPhone */
        $uniqueByPhone = [];

        foreach ($loseRows as $row) {
            $normPhone = $watzap->normalizePhone((string) ($row->nomor_wa ?? ''));
            if ($normPhone === null || strlen($normPhone) < 10) {
                $stats['invalid_phone']++;
                continue;
            }

            $keepDt = $this->parseDate($row->keep_timestamp ?? $row->created_at ?? null);
            if ($cutoffAge !== null && $keepDt !== null && $keepDt->gt($cutoffAge)) {
                $stats['too_recent']++;
                continue;
            }

            $last9 = substr($normPhone, -9);

            // Smart Suppression 1: Customer sudah closing WIN atau sedang ON PROGRESS aktif setelah/di luar keep LOSE ini
            if (isset($activeOrWonByLast9[$last9])) {
                $latestActiveTs = $activeOrWonByLast9[$last9];
                $loseEpoch = $keepDt ? $keepDt->timestamp : 0;
                if ($latestActiveTs >= $loseEpoch || $latestActiveTs === 0) {
                    $stats['suppressed_won_active']++;
                    continue;
                }
            }

            // Smart Suppression 2: Cooldown broadcast terbaru agar tidak spam
            if ($cooldownDays > 0 && isset($cooldownPhonesByLast9[$last9])) {
                $stats['suppressed_cooldown']++;
                continue;
            }

            $reason = $this->classifyLoseReason(
                (string) ($row->feedback_tim_fu ?? ''),
                (string) ($row->nama_toko_kompetitor ?? ''),
                (string) ($row->user_kredit ?? '')
            );

            if ($reasonSegment !== '' && $reasonSegment !== 'all' && $reason !== $reasonSegment) {
                $stats['suppressed_reason_mismatch']++;
                continue;
            }

            // Deduplikasi nomor HP (ambil transaksi LOSE paling baru)
            if (isset($uniqueByPhone[$normPhone])) {
                $stats['duplicate_phone_merged']++;
                continue;
            }

            $resolvedClass = $this->resolveLeadClassification($targetClassification, $reason);
            $brandLabel = strtoupper(trim((string) ($row->item ?? '')));
            $barangKeep = trim((string) ($row->barang_keep ?? ''));
            $itemCode = $brandLabel !== ''
                ? Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9.\-_]/', '-', $brandLabel) ?? 'KEEP-LOSE', 32, ''))
                : 'KEEP-LOSE';

            $stats['reason_breakdown'][$reason]++;

            $uniqueByPhone[$normPhone] = [
                'keep_id' => (int) $row->id,
                'name' => trim((string) ($row->nama ?? '')) ?: 'Pelanggan',
                'phone' => $normPhone,
                'cabang' => strtoupper(trim((string) ($row->cabang ?? ''))) ?: '-',
                'brand' => $brandLabel,
                'item_code' => $itemCode,
                'item' => $barangKeep !== '' ? $barangKeep : 'Promo Produk Gadgetmart',
                'classification' => $resolvedClass,
                'reason' => $reason,
                'reason_label' => $this->reasonLabel($reason),
                'status_asal' => strtoupper(trim((string) ($row->status ?? 'LOSE'))),
                'feedback' => trim((string) ($row->feedback_tim_fu ?? '')) ?: '-',
                'periode' => trim((string) ($row->periode ?? '')) ?: '-',
                'lose_date' => $keepDt ? $keepDt->format('d M Y') : '-',
            ];
        }

        $candidates = array_values($uniqueByPhone);
        $stats['ready_count'] = count($candidates);

        return [
            'stats' => $stats,
            'preview' => array_slice($candidates, 0, 8),
            'candidates' => $candidates,
        ];
    }

    /**
     * Eksekusi penarikan kandidat Keep LOSE ke antrean Leads Customer dengan kode sumber KPL-DDMMYYYY-001.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function importToLeads(array $filters, int $userId, WatzapService $watzap): array
    {
        $analysis = $this->analyzeCandidates($filters, $watzap);
        $candidates = $analysis['candidates'];
        $stats = $analysis['stats'];

        if ($candidates === []) {
            return [
                'success' => false,
                'message' => 'Tidak ada kandidat Keep LOSE yang lolos penyaringan untuk ditarik ke Leads.',
                'stats' => $stats,
                'created' => 0,
                'updated' => 0,
            ];
        }

        $dayPrefix = 'KPL-' . now()->format('dmY') . '-';
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($candidates, $userId, $dayPrefix, &$created, &$updated): void {
            $phones = array_column($candidates, 'phone');

            $existingLeads = LeadCustomer::where('user_id', $userId)
                ->whereIn('no_hp_customer', $phones)
                ->get()
                ->keyBy('no_hp_customer');

            $existingPredictions = RepeatOrderPrediction::whereIn('no_hp_customer', $phones)
                ->get()
                ->keyBy('no_hp_customer');

            $nextSeq = $this->resolveNextDailyCodeSequence($dayPrefix);

            foreach ($candidates as $entry) {
                $phone = $entry['phone'];
                $existingLead = $existingLeads->get($phone);

                if ($existingLead) {
                    $existingLead->update([
                        'customer_vendor_name' => $entry['name'] !== 'Pelanggan'
                            ? $entry['name']
                            : $existingLead->getRawOriginal('customer_vendor_name'),
                        'item_code' => $entry['item_code'],
                        'dscription' => $entry['item'],
                        'classification' => $entry['classification'],
                        'status' => 'follow_up',
                        'assigned_at' => now(),
                    ]);

                    if ($existingLead->prediction) {
                        $existingLead->prediction->update([
                            'customer_vendor_name' => $entry['name'] !== 'Pelanggan'
                                ? $entry['name']
                                : $existingLead->prediction->getRawOriginal('customer_vendor_name'),
                            'cabang' => $entry['cabang'] !== '-' ? $entry['cabang'] : $existingLead->prediction->cabang,
                            'item_code' => $entry['item_code'],
                            'dscription' => $entry['item'],
                        ]);
                    }

                    $updated++;
                    continue;
                }

                $prediction = $existingPredictions->get($phone);
                if (! $prediction) {
                    $generatedCode = $dayPrefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
                    $nextSeq++;

                    $prediction = RepeatOrderPrediction::create([
                        'cross_selling_import_id' => null,
                        'customer_vendor_code' => $generatedCode,
                        'customer_vendor_name' => $entry['name'],
                        'no_hp_customer' => $phone,
                        'cabang' => $entry['cabang'] !== '-' ? $entry['cabang'] : null,
                        'item_code' => $entry['item_code'],
                        'dscription' => $entry['item'],
                        'classification' => $entry['classification'],
                        'transaction_count' => 0,
                        'total_quantity' => 0,
                        'total_value' => 0,
                        'confidence' => 0,
                    ]);
                    $existingPredictions->put($phone, $prediction);
                }

                LeadCustomer::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'repeat_order_prediction_id' => $prediction->id,
                    ],
                    [
                        'customer_vendor_code' => $prediction->customer_vendor_code,
                        'customer_vendor_name' => $entry['name'],
                        'no_hp_customer' => $phone,
                        'classification' => $entry['classification'],
                        'item_code' => $entry['item_code'],
                        'dscription' => $entry['item'],
                        'status' => 'follow_up',
                        'assigned_at' => now(),
                    ]
                );

                $created++;
            }
        });

        return [
            'success' => true,
            'message' => sprintf(
                'Berhasil menarik %d data Keep LOSE ke Leads Broadcast (%d lead baru berkode KPL, %d lead diperbarui).',
                $created + $updated,
                $created,
                $updated
            ),
            'stats' => $stats,
            'created' => $created,
            'updated' => $updated,
        ];
    }

    /**
     * Peta 9 digit terakhir nomor WA yang sudah WIN atau sedang ON PROGRESS aktif di sosmed_keeps.
     *
     * @return array<string, int>
     */
    private function loadActiveOrWonKeepPhonesMap(): array
    {
        $rows = SosmedKeep::query()
            ->whereNotNull('nomor_wa')
            ->where('nomor_wa', '!=', '')
            ->where(function ($q): void {
                $q->whereRaw("UPPER(TRIM(COALESCE(status, ''))) LIKE '%WIN%'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(status, ''))) LIKE '%CLOSING%'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(status, ''))) LIKE '%PROGRESS%'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(status, ''))) = 'NEED TO CHECK'");
            })
            ->toBase()
            ->get(['nomor_wa', 'keep_timestamp', 'created_at']);

        $map = [];
        foreach ($rows as $row) {
            $digits = preg_replace('/\D/', '', (string) ($row->nomor_wa ?? '')) ?? '';
            if (strlen($digits) < 9) {
                continue;
            }
            $last9 = substr($digits, -9);
            $dt = $this->parseDate($row->keep_timestamp ?? $row->created_at ?? null);
            $epoch = $dt ? $dt->timestamp : 0;
            if (! isset($map[$last9]) || $epoch > $map[$last9]) {
                $map[$last9] = $epoch;
            }
        }

        return $map;
    }

    /**
     * Peta 9 digit terakhir nomor WA yang baru saja dikirimi broadcast dalam $cooldownDays hari terakhir.
     *
     * @return array<string, bool>
     */
    private function loadBroadcastCooldownPhonesMap(int $cooldownDays): array
    {
        if (! Schema::hasTable('broadcast_reports')) {
            return [];
        }

        $since = now()->subDays($cooldownDays);
        $phones = BroadcastReport::query()
            ->whereIn('status', ['sent', 'delivered', 'read'])
            ->where(function ($q) use ($since): void {
                $q->where('sent_at', '>=', $since)
                    ->orWhere(function ($sub) use ($since): void {
                        $sub->whereNull('sent_at')->where('created_at', '>=', $since);
                    });
            })
            ->pluck('phone_number');

        $map = [];
        foreach ($phones as $raw) {
            $digits = preg_replace('/\D/', '', (string) $raw) ?? '';
            if (strlen($digits) >= 9) {
                $map[substr($digits, -9)] = true;
            }
        }

        return $map;
    }

    /**
     * Klasifikasikan alasan batal dari feedback Tim Follow Up.
     */
    public function classifyLoseReason(string $feedback, string $kompetitor = '', string $userKredit = ''): string
    {
        $text = strtolower(trim($feedback));
        $comp = trim($kompetitor);

        if ($comp !== '' || preg_match('/mahal|harga|kompetitor|toko\s*lain|diskon|cashback|selisih|banding/i', $text)) {
            return 'harga';
        }

        if (preg_match('/stok|kosong|habis|indent|warna|varian|ready|kosongnya/i', $text)) {
            return 'stok';
        }

        if (preg_match('/kredit|limit|leasing|cicilan|dp\b|tolak|acc|kredivo|home\s*credit|akulaku|spay|finan/i', $text)) {
            return 'kredit';
        }

        if (preg_match('/respon|balas|pending|baca|read|centang|ghost|tidak\s*aktif|no\s*respon|sibuk/i', $text)) {
            return 'no_respon';
        }

        if (str_contains(strtoupper($userKredit), 'KREDIT') && ! str_contains(strtoupper($userKredit), 'NON')) {
            return $text === '' ? 'kredit' : 'lainnya';
        }

        return 'lainnya';
    }

    private function reasonLabel(string $reason): string
    {
        return match ($reason) {
            'harga' => 'Harga / Kompetitor',
            'stok' => 'Stok / Warna Kosong',
            'kredit' => 'Kendala Kredit / Limit',
            'no_respon' => 'Tidak Respon',
            default => 'Alasan Lainnya',
        };
    }

    private function resolveLeadClassification(string $requested, string $reason): string
    {
        if (in_array($requested, ['tinggi', 'sedang', 'rendah', 'baru'], true)) {
            return $requested;
        }

        return match ($reason) {
            'harga', 'stok' => 'tinggi',
            'kredit' => 'sedang',
            default => 'rendah',
        };
    }

    private function resolveNextDailyCodeSequence(string $dayPrefix): int
    {
        $maxSeq = 0;
        $codes = RepeatOrderPrediction::where('customer_vendor_code', 'like', $dayPrefix . '%')
            ->pluck('customer_vendor_code')
            ->merge(
                LeadCustomer::where('customer_vendor_code', 'like', $dayPrefix . '%')
                    ->pluck('customer_vendor_code')
            );

        foreach ($codes as $code) {
            if (preg_match('/-(\d+)$/', (string) $code, $matches)) {
                $maxSeq = max($maxSeq, (int) $matches[1]);
            }
        }

        return $maxSeq + 1;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        try {
            return Carbon::parse($str, 'Asia/Makassar');
        } catch (\Throwable) {
            return null;
        }
    }

    private function periodSortWeight(string $periode): int
    {
        $months = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];

        if (preg_match('/^([a-z]+)[-\s]+(\d{2,4})$/i', trim($periode), $m)) {
            $month = $months[strtolower($m[1])] ?? 0;
            $year = (int) $m[2];
            if ($year < 100) {
                $year += 2000;
            }
            if ($month > 0 && $year < 2090) {
                return ($year * 100) + $month;
            }
        }

        return 0;
    }
}
