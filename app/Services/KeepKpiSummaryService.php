<?php

namespace App\Services;

use App\Models\SosmedKeep;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KeepKpiSummaryService
{
    public const MARKETPLACE_GROUP_ID = '120363374619118540@g.us';

    public function __construct(private readonly FonnteService $fonnteService)
    {
    }

    /**
     * Resolusi status efektif tunggal berdasarkan status kolom, validitas Report AR, dan keterisian Tim Follow Up.
     */
    public function resolveEffectiveStatus(
        ?string $status,
        ?string $reportAr,
        ?string $namaTimFu = null,
        ?string $nomorFu = null,
        ?string $nomorFollowUp = null
    ): string {
        return SosmedKeep::resolveAutoStatus($status, $reportAr, $namaTimFu, $nomorFu, $nomorFollowUp);
    }

    /**
     * Klasifikasikan status efektif ke bucket KPI standar DCMS.
     */
    public function classifyBucket(string $effectiveStatus): string
    {
        $st = strtoupper(trim($effectiveStatus));

        if (in_array($st, SosmedKeep::DELETED_STATUSES, true)) {
            return 'DELETED';
        }

        if ($st === 'WIN') {
            return 'WIN';
        }

        if ($st === 'NEED TO CHECK') {
            return 'NEED_TO_CHECK';
        }

        if (str_contains($st, 'PROGRESS')) {
            return 'ON_PROGRESS';
        }

        if (
            in_array($st, ['LOSE', 'TAKE OUT', 'DOUBLE KEEP'], true) ||
            str_contains($st, 'CANCEL') ||
            str_contains($st, 'BATAL')
        ) {
            return 'LOSE';
        }

        return 'PENDING';
    }

    /**
     * Ekstrak digit murni nomor dokumen AR yang valid (minimal 4 digit dan bukan nol semua).
     */
    public function normalizeArDocDigits(?string $reportAr): string
    {
        $digits = preg_replace('/\D/', '', (string) ($reportAr ?? '')) ?: '';
        if (strlen($digits) < 4 || preg_match('/^0+$/', $digits)) {
            return '';
        }

        return $digits;
    }

    /**
     * Ambil peta total omset (SUM harga_jual) khusus dari tabel cross_sellings (batch import terbaru per periode)
     * berdasarkan daftar nomor dokumen AR.
     *
     * @param  array<int, string|null>  $arNumbers
     * @return array<string, float>
     */
    public function resolveCrossSellingOmzetMap(array $arNumbers): array
    {
        if (! Schema::hasTable('cross_sellings')) {
            return [];
        }

        $docSet = [];
        foreach ($arNumbers as $rawAr) {
            $digits = $this->normalizeArDocDigits($rawAr);
            if ($digits !== '') {
                $docSet[$digits] = true;
            }
        }

        $uniqueDocs = array_keys($docSet);
        if (empty($uniqueDocs)) {
            return [];
        }

        $activeCrossImportIds = Schema::hasTable('cross_selling_imports')
            ? DB::table('cross_selling_imports')
                ->where('status', 'completed')
                ->groupBy('batch_label')
                ->selectRaw('MAX(id) as id')
                ->pluck('id')
            : collect();

        $omzetMap = [];
        $latestImportPerDoc = [];

        foreach (array_chunk($uniqueDocs, 500) as $chunk) {
            $query = DB::table('cross_sellings')
                ->select('document_number', 'cross_selling_import_id', DB::raw('SUM(harga_jual) as total_omzet'))
                ->whereIn('document_number', $chunk)
                ->groupBy('document_number', 'cross_selling_import_id');

            if ($activeCrossImportIds->isNotEmpty()) {
                $query->whereIn('cross_selling_import_id', $activeCrossImportIds);
            }

            $rows = $query->orderByDesc('cross_selling_import_id')->get();
            foreach ($rows as $row) {
                $doc = $this->normalizeArDocDigits((string) ($row->document_number ?? ''));
                if ($doc === '') {
                    continue;
                }
                $impId = (int) ($row->cross_selling_import_id ?? 0);
                if (! isset($latestImportPerDoc[$doc]) || $impId > $latestImportPerDoc[$doc]) {
                    $latestImportPerDoc[$doc] = $impId;
                    $omzetMap[$doc] = round((float) ($row->total_omzet ?? 0), 2);
                }
            }
        }

        return $omzetMap;
    }

    /**
     * Tempelkan nominal omzet_ar (khusus dari cross_sellings) ke koleksi baris sosmed_keeps.
     *
     * @param  Collection<int, object>  $keeps
     * @return Collection<int, object>
     */
    public function attachCrossSellingOmzetToKeepCollection(Collection $keeps, ?User $user = null): Collection
    {
        if ($keeps->isEmpty()) {
            return $keeps;
        }

        if ($user?->isGuest()) {
            return $keeps->map(function ($row) {
                $arr = (array) $row;
                $arr['omzet_ar'] = null;
                return (object) $arr;
            });
        }

        $arList = $keeps->map(fn ($row) => (string) ($row->report_ar ?? ''))->all();
        $omzetMap = $this->resolveCrossSellingOmzetMap($arList);

        return $keeps->map(function ($row) use ($omzetMap) {
            $arr = (array) $row;
            $doc = $this->normalizeArDocDigits((string) ($arr['report_ar'] ?? ''));
            $arr['omzet_ar'] = ($doc !== '' && array_key_exists($doc, $omzetMap))
                ? (float) $omzetMap[$doc]
                : null;

            return (object) $arr;
        });
    }

    /**
     * Deteksi cabang efektif per baris Keep (selaras dengan SESQ priority & grup map).
     */
    public function resolveEffectiveCabang(object $row): string
    {
        $rawCabang = trim((string) ($row->cabang ?? ''));
        $catatan = (string) ($row->catatan ?? '');
        $remarks = (string) ($row->remarks ?? '');
        $barangKeep = (string) ($row->barang_keep ?? '');
        $grup = (string) ($row->grup ?? '');
        $grupId = trim((string) ($row->grup_id ?? ''));

        $combined = "{$rawCabang} {$catatan} {$remarks} {$barangKeep} {$grup}";
        if (preg_match('/\b(SESQ|SES\s*QMALL|SES\s*Q|SAMSUNG\s*QMALL)\b/i', $combined)) {
            return 'SESQ';
        }

        if ($rawCabang !== '' && $rawCabang !== '-' && $rawCabang !== '""') {
            return $rawCabang;
        }

        if ($grupId !== '' && isset(FonnteService::GROUP_CABANG_MAP[$grupId])) {
            return FonnteService::GROUP_CABANG_MAP[$grupId]['cabang'];
        }

        return '-';
    }

    /**
     * Tentukan apakah baris Keep termasuk transaksi cabang ONLINE / Marketplace.
     */
    public function isMarketplaceRecord(object $row): bool
    {
        $cabangUpper = strtoupper(trim($this->resolveEffectiveCabang($row)));
        if ($cabangUpper === 'ONLINE' || $cabangUpper === 'MARKETPLACE') {
            return true;
        }

        return trim((string) ($row->grup_id ?? '')) === self::MARKETPLACE_GROUP_ID;
    }

    /**
     * Tentukan apakah baris Keep belum di-claim Tim Follow Up.
     */
    public function isUnassignedRecord(object $row): bool
    {
        $fuName = trim((string) ($row->nama_tim_follow_up ?? ''));
        $rawFu = trim((string) ($row->nomor_follow_up ?? ($row->nomor_fu ?? '')));
        $cleanDigits = preg_replace('/\D/', '', $rawFu) ?: '';

        $hasPic = ($fuName !== '' && $fuName !== '-' && $fuName !== '""') || strlen($cleanDigits) >= 8;

        return ! $hasPic;
    }

    /**
     * Hitung Closing Rate dengan format baku 2 desimal.
     *
     * @return array{rate: float, formatted: string}
     */
    public function formatClosingRate(int $winCount, int $totalKeep): array
    {
        if ($totalKeep <= 0) {
            return [
                'rate' => 0.0,
                'formatted' => '0.00%',
            ];
        }

        $rate = round(($winCount / $totalKeep) * 100, 2);

        return [
            'rate' => $rate,
            'formatted' => number_format($rate, 2, '.', '') . '%',
        ];
    }

    /**
     * Bangun ringkasan KPI Format Keep terpusat langsung dari database.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildSummary(?User $user, array $filters = []): array
    {
        $scope = strtolower(trim((string) ($filters['scope'] ?? 'regular')));
        if (! in_array($scope, ['regular', 'marketplace', 'all'], true)) {
            $scope = 'regular';
        }

        if (! Schema::hasTable('sosmed_keeps')) {
            return $this->emptySummaryPayload($scope, $filters);
        }

        $query = SosmedKeep::query()->visibleTo($user);

        $periode = trim((string) ($filters['periode'] ?? ''));
        if ($periode !== '' && strtoupper($periode) !== 'ALL') {
            $query->where('periode', $periode);
        }

        $kodeSosmed = trim((string) ($filters['kode_sosmed'] ?? ''));
        if ($kodeSosmed !== '' && strtoupper($kodeSosmed) !== 'ALL') {
            $normTarget = User::normalizeKodeSosmed($kodeSosmed);
            if ($normTarget !== '' && Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
                $query->where(function ($q) use ($kodeSosmed, $normTarget): void {
                    $q->where('kode_sosmed_norm', $normTarget)
                        ->orWhere('kode_sosmed', $kodeSosmed);
                });
            } else {
                $query->where('kode_sosmed', $kodeSosmed);
            }
        }

        $reportArFilter = strtolower(trim((string) ($filters['report_ar'] ?? '')));
        if ($reportArFilter !== '') {
            $query->where('report_ar', 'like', "%{$reportArFilter}%");
        }

        $tanggal = trim((string) ($filters['tanggal'] ?? ''));
        if ($tanggal !== '') {
            try {
                $dateStr = Carbon::parse($tanggal)->toDateString();
                $query->whereDate('keep_timestamp', $dateStr);
            } catch (\Throwable) {
                // Abaikan tanggal tidak valid agar tidak mematahkan query KPI
            }
        }

        $search = strtolower(trim((string) ($filters['q'] ?? '')));
        $cabangFilter = strtoupper(trim((string) ($filters['cabang'] ?? 'ALL')));

        $desiredFields = [
            'id', 'keep_timestamp', 'grup_id', 'grup', 'nama', 'nomor_wa',
            'barang_keep', 'catatan', 'remarks', 'kode_sosmed', 'kode_sosmed_norm',
            'report_ar', 'cabang', 'nomor_follow_up', 'nomor_fu', 'nama_tim_follow_up',
            'status', 'feedback_tim_fu', 'user_kredit', 'periode',
        ];
        $existingCols = Schema::getColumnListing('sosmed_keeps');
        $selectFields = ! empty($existingCols) ? array_values(array_intersect($desiredFields, $existingCols)) : ['*'];

        $rows = $query->toBase()->get($selectFields);

        $totalKeep = 0;
        $deletedInGroup = 0;
        $unassign = 0;
        $closingWin = 0;
        $winByStatus = 0;
        $winByReportAr = 0;
        $needToCheck = 0;
        $onProgress = 0;
        $lose = 0;
        $pending = 0;

        /** @var array<string, array<string, mixed>> $cabangMap */
        $cabangMap = [];
        /** @var array<string, array<string, mixed>> $sosmedMap */
        $sosmedMap = [];
        /** @var array<string, bool> $winArDocs */
        $winArDocs = [];

        foreach ($rows as $row) {
            $isMarketplace = $this->isMarketplaceRecord($row);
            if ($scope === 'regular' && $isMarketplace) {
                continue;
            }
            if ($scope === 'marketplace' && ! $isMarketplace) {
                continue;
            }

            $effectiveCabang = $this->resolveEffectiveCabang($row);
            $effectiveCabangUpper = strtoupper($effectiveCabang);
            if ($cabangFilter !== '' && $cabangFilter !== 'ALL' && $effectiveCabangUpper !== $cabangFilter) {
                continue;
            }

            if ($search !== '') {
                $digits = preg_replace('/\D/', '', $search) ?: '';
                $haystack = strtolower(
                    ($row->nama ?? '') . ' ' .
                    ($row->nomor_wa ?? '') . ' ' .
                    ($row->barang_keep ?? '') . ' ' .
                    ($row->report_ar ?? '') . ' ' .
                    ($row->catatan ?? '') . ' ' .
                    ($row->feedback_tim_fu ?? '') . ' ' .
                    $effectiveCabang . ' ' .
                    ($row->kode_sosmed ?? '') . ' ' .
                    ($row->nama_tim_follow_up ?? '') . ' ' .
                    ($row->nomor_fu ?? '')
                );
                if (! str_contains($haystack, $search) && ($digits === '' || ! str_contains($haystack, $digits))) {
                    continue;
                }
            }

            $rawStatusUpper = strtoupper(trim((string) ($row->status ?? '')));
            $effectiveStatus = $this->resolveEffectiveStatus(
                $row->status ?? null,
                $row->report_ar ?? null,
                $row->nama_tim_follow_up ?? null,
                $row->nomor_fu ?? null,
                $row->nomor_follow_up ?? null
            );
            $bucket = $this->classifyBucket($effectiveStatus);

            if ($bucket === 'DELETED') {
                $deletedInGroup++;
                continue;
            }

            $totalKeep++;
            if ($this->isUnassignedRecord($row)) {
                $unassign++;
            }

            if ($bucket === 'WIN') {
                $closingWin++;
                $winArDoc = $this->normalizeArDocDigits((string) ($row->report_ar ?? ''));
                if ($winArDoc !== '') {
                    $winArDocs[$winArDoc] = true;
                }
                if ($rawStatusUpper === 'WIN') {
                    $winByStatus++;
                } else {
                    $winByReportAr++;
                }
            } elseif ($bucket === 'NEED_TO_CHECK') {
                $needToCheck++;
            } elseif ($bucket === 'ON_PROGRESS') {
                $onProgress++;
            } elseif ($bucket === 'LOSE') {
                $lose++;
            } else {
                $pending++;
            }

            // Breakdown Cabang
            if (! isset($cabangMap[$effectiveCabangUpper])) {
                $cabangMap[$effectiveCabangUpper] = [
                    'cabang' => $effectiveCabangUpper,
                    'total_keep' => 0,
                    'closing_win' => 0,
                    'on_progress' => 0,
                    'lose' => 0,
                    'need_to_check' => 0,
                    'pending' => 0,
                    'unassign' => 0,
                ];
            }
            $cabangMap[$effectiveCabangUpper]['total_keep']++;
            if ($this->isUnassignedRecord($row)) {
                $cabangMap[$effectiveCabangUpper]['unassign']++;
            }
            if ($bucket === 'WIN') {
                $cabangMap[$effectiveCabangUpper]['closing_win']++;
            } elseif ($bucket === 'ON_PROGRESS') {
                $cabangMap[$effectiveCabangUpper]['on_progress']++;
            } elseif ($bucket === 'LOSE') {
                $cabangMap[$effectiveCabangUpper]['lose']++;
            } elseif ($bucket === 'NEED_TO_CHECK') {
                $cabangMap[$effectiveCabangUpper]['need_to_check']++;
            } else {
                $cabangMap[$effectiveCabangUpper]['pending']++;
            }

            // Breakdown Kode Sosmed
            $rawKode = trim((string) ($row->kode_sosmed ?? ($row->kode_sosmed_norm ?? '')));
            $kodeKey = User::normalizeKodeSosmed($rawKode) ?: 'LAINNYA';
            if (! isset($sosmedMap[$kodeKey])) {
                $sosmedMap[$kodeKey] = [
                    'kode_sosmed' => $kodeKey,
                    'total_keep' => 0,
                    'closing_win' => 0,
                    'on_progress' => 0,
                    'lose' => 0,
                    'need_to_check' => 0,
                    'pending' => 0,
                ];
            }
            $sosmedMap[$kodeKey]['total_keep']++;
            if ($bucket === 'WIN') {
                $sosmedMap[$kodeKey]['closing_win']++;
            } elseif ($bucket === 'ON_PROGRESS') {
                $sosmedMap[$kodeKey]['on_progress']++;
            } elseif ($bucket === 'LOSE') {
                $sosmedMap[$kodeKey]['lose']++;
            } elseif ($bucket === 'NEED_TO_CHECK') {
                $sosmedMap[$kodeKey]['need_to_check']++;
            } else {
                $sosmedMap[$kodeKey]['pending']++;
            }
        }

        $rateInfo = $this->formatClosingRate($closingWin, $totalKeep);

        $totalOmzet = 0.0;
        $omzetArCount = 0;
        if (! $user?->isGuest() && ! empty($winArDocs)) {
            $omzetMap = $this->resolveCrossSellingOmzetMap(array_keys($winArDocs));
            foreach ($omzetMap as $arOmzet) {
                $totalOmzet += (float) $arOmzet;
                $omzetArCount++;
            }
        }
        $totalOmzet = round($totalOmzet, 2);

        $cabangBreakdown = array_values(array_map(function (array $entry): array {
            $cabRate = $this->formatClosingRate($entry['closing_win'], $entry['total_keep']);

            return array_merge($entry, [
                'closing_rate' => $cabRate['rate'],
                'closing_rate_formatted' => $cabRate['formatted'],
            ]);
        }, $cabangMap));
        usort(
            $cabangBreakdown,
            fn (array $a, array $b): int => ($b['closing_rate'] <=> $a['closing_rate'])
                ?: ($b['closing_win'] <=> $a['closing_win'])
                ?: ($b['total_keep'] <=> $a['total_keep'])
        );

        $sosmedBreakdown = array_values(array_map(function (array $entry): array {
            $sRate = $this->formatClosingRate($entry['closing_win'], $entry['total_keep']);

            return array_merge($entry, [
                'closing_rate' => $sRate['rate'],
                'closing_rate_formatted' => $sRate['formatted'],
            ]);
        }, $sosmedMap));
        usort($sosmedBreakdown, fn (array $a, array $b): int => ($b['closing_win'] <=> $a['closing_win']) ?: ($b['total_keep'] <=> $a['total_keep']));

        return [
            'success' => true,
            'meta' => [
                'scope' => $scope,
                'periode' => $periode !== '' ? $periode : 'ALL',
                'win_rule' => 'STATUS_WIN_OR_VALID_REPORT_AR',
                'excludes_deleted_in_group' => true,
                'decimal_places' => 2,
                'generated_at' => now('Asia/Makassar')->toIso8601String(),
            ],
            'summary' => [
                'total_keep' => $totalKeep,
                'deleted_in_group' => $deletedInGroup,
                'unassign' => $unassign,
                'closing_win' => $closingWin,
                'win_by_status' => $winByStatus,
                'win_by_report_ar' => $winByReportAr,
                'need_to_check' => $needToCheck,
                'on_progress' => $onProgress,
                'lose' => $lose,
                'pending' => $pending,
                'closing_rate' => $rateInfo['rate'],
                'closing_rate_formatted' => $rateInfo['formatted'],
                'total_omzet' => $totalOmzet,
                'omzet_ar_count' => $omzetArCount,
            ],
            'cabang_breakdown' => $cabangBreakdown,
            'kode_sosmed_breakdown' => $sosmedBreakdown,
        ];
    }

    /**
     * Payload default jika tabel sosmed_keeps belum tersedia.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function emptySummaryPayload(string $scope, array $filters): array
    {
        return [
            'success' => true,
            'meta' => [
                'scope' => $scope,
                'periode' => trim((string) ($filters['periode'] ?? '')) ?: 'ALL',
                'win_rule' => 'STATUS_WIN_OR_VALID_REPORT_AR',
                'excludes_deleted_in_group' => true,
                'decimal_places' => 2,
                'generated_at' => now('Asia/Makassar')->toIso8601String(),
            ],
            'summary' => [
                'total_keep' => 0,
                'deleted_in_group' => 0,
                'unassign' => 0,
                'closing_win' => 0,
                'win_by_status' => 0,
                'win_by_report_ar' => 0,
                'need_to_check' => 0,
                'on_progress' => 0,
                'lose' => 0,
                'pending' => 0,
                'closing_rate' => 0.0,
                'closing_rate_formatted' => '0.00%',
                'total_omzet' => 0.0,
                'omzet_ar_count' => 0,
            ],
            'cabang_breakdown' => [],
            'kode_sosmed_breakdown' => [],
        ];
    }
}
