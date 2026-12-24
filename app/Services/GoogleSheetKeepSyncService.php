<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GoogleSheetKeepSyncService
{
    public const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/1V0pIa0NZCprJqRwnSnikFaLZ-dd50nY0uE3bjVYsUe0/edit?gid=1014933310#gid=1014933310';

    public const DEFAULT_GID = '1014933310';

    public const SETTING_URL_KEY = 'google_sheet_keep_url';

    public const SETTING_AUTO_SYNC_KEY = 'google_sheet_keep_auto_sync';

    public const SETTING_LAST_SYNC_AT_KEY = 'google_sheet_keep_last_sync_at';

    public const SETTING_LAST_SUMMARY_KEY = 'google_sheet_keep_last_summary';

    /**
     * Status yang berasal dari aksi khusus DCMS dan tidak boleh ditimpa menjadi kosong/pending saat sync.
     *
     * @var array<int, string>
     */
    private const PROTECTED_DCMS_STATUSES = [
        'DIHAPUS GRUP',
        'HAPUS GRUP',
        'DELETED_IN_GROUP',
        'HAPUS',
    ];

    /**
     * Sinkronisasi Smart Upsert dari Google Spreadsheet sheet DATA KEEP ke tabel sosmed_keeps.
     *
     * @param  array{url?: ?string, scope?: ?string, periode?: ?string, truncate?: bool, trigger?: ?string}  $options
     * @return array{
     *     success: bool,
     *     message: string,
     *     scope: string,
     *     target_periods: array<int, string>,
     *     total_csv_rows: int,
     *     processed: int,
     *     inserted: int,
     *     updated: int,
     *     unchanged: int,
     *     skipped: int,
     *     duration_ms: int,
     *     synced_at: string,
     *     url: string
     * }
     */
    public function sync(array $options = []): array
    {
        $startedAt = microtime(true);
        $rawUrl = trim((string) ($options['url'] ?? Setting::get(self::SETTING_URL_KEY, self::DEFAULT_SHEET_URL)));
        if ($rawUrl === '') {
            $rawUrl = self::DEFAULT_SHEET_URL;
        }

        $scope = strtolower(trim((string) ($options['scope'] ?? 'latest')));
        if (! in_array($scope, ['latest', 'all', 'periode'], true)) {
            $scope = 'latest';
        }
        $explicitPeriode = trim((string) ($options['periode'] ?? ''));
        $shouldTruncate = (bool) ($options['truncate'] ?? false);
        $trigger = trim((string) ($options['trigger'] ?? 'manual'));

        if (! Schema::hasTable('sosmed_keeps')) {
            return $this->errorResult('Tabel sosmed_keeps belum tersedia di database.', $scope, $rawUrl, $startedAt);
        }

        $coords = $this->extractSpreadsheetCoordinates($rawUrl);
        $exportUrl = "https://docs.google.com/spreadsheets/d/{$coords['spreadsheet_id']}/export?format=csv&gid={$coords['gid']}";

        $httpTimeoutSeconds = $trigger === 'auto_cron' ? 18 : 60;

        try {
            $response = Http::connectTimeout(8)
                ->timeout($httpTimeoutSeconds)
                ->withoutVerifying()
                ->withHeaders(['User-Agent' => 'DCMS-GoogleSheet-Sync/1.0'])
                ->get($exportUrl);
        } catch (\Throwable $e) {
            Log::warning('Google Sheet Keep fetch failed: ' . $e->getMessage());

            return $this->errorResult('Gagal menghubungi Google Spreadsheet: ' . $e->getMessage(), $scope, $rawUrl, $startedAt);
        }

        if (! $response->successful()) {
            return $this->errorResult('Gagal mengunduh CSV Google Spreadsheet (HTTP ' . $response->status() . '). Pastikan akses sheet minimal "Anyone with the link - Viewer".', $scope, $rawUrl, $startedAt);
        }

        $body = (string) $response->body();
        if (strlen($body) < 50 || str_contains(strtolower(substr($body, 0, 500)), '<html')) {
            return $this->errorResult('Respons Google Spreadsheet bukan CSV yang valid (kemungkinan link belum publik atau diblokir login Google).', $scope, $rawUrl, $startedAt);
        }

        $parsed = $this->parseCsvBody($body);
        if (! $parsed['success']) {
            return $this->errorResult($parsed['message'], $scope, $rawUrl, $startedAt);
        }

        /** @var array<int, array<string, mixed>> $sheetRows */
        $sheetRows = $parsed['rows'];
        $totalCsvRows = $parsed['total_raw_rows'];
        $skipped = $parsed['skipped_empty_or_deleted'];

        if ($scope === 'all') {
            $localSnapshot = public_path('workspace-sosmed' . DIRECTORY_SEPARATOR . 'keep-data.csv');
            @file_put_contents($localSnapshot, $body);
        }

        $targetPeriods = $this->resolveTargetPeriods($sheetRows, $scope, $explicitPeriode);
        if ($scope !== 'all' && ! empty($targetPeriods)) {
            $targetSet = array_flip(array_map('strtolower', $targetPeriods));
            $sheetRows = array_values(array_filter($sheetRows, function (array $row) use ($targetSet): bool {
                $p = strtolower(trim((string) ($row['periode'] ?? '')));

                return $p !== '' && isset($targetSet[$p]);
            }));
        }

        if ($shouldTruncate) {
            DB::table('sosmed_keeps')->truncate();
        }

        $stats = $this->upsertRows($sheetRows, $scope, $targetPeriods);
        $nowIso = now('Asia/Makassar')->toIso8601String();
        $totalDbRows = (int) DB::table('sosmed_keeps')->count();
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        Setting::set(self::SETTING_URL_KEY, $rawUrl);
        Setting::set(self::SETTING_LAST_SYNC_AT_KEY, $nowIso);
        Setting::set('workspace_keep_last_sync', $nowIso);
        Setting::set('workspace_keep_last_count', (string) $totalDbRows);

        $summary = [
            'success' => true,
            'message' => sprintf(
                'Smart Sync selesai (%s): +%d data baru, ↻%d diperbarui, =%d sama (Total DB: %s).',
                $scope === 'all' ? 'Semua Periode' : implode(', ', $targetPeriods ?: ['Terbaru']),
                $stats['inserted'],
                $stats['updated'],
                $stats['unchanged'],
                number_format($totalDbRows, 0, ',', '.')
            ),
            'scope' => $scope,
            'target_periods' => $targetPeriods,
            'total_csv_rows' => $totalCsvRows,
            'processed' => count($sheetRows),
            'inserted' => $stats['inserted'],
            'updated' => $stats['updated'],
            'unchanged' => $stats['unchanged'],
            'skipped' => $skipped,
            'total_db_rows' => $totalDbRows,
            'duration_ms' => $durationMs,
            'synced_at' => $nowIso,
            'synced_at_formatted' => now('Asia/Makassar')->format('d M Y, H:i') . ' WITA',
            'trigger' => $trigger,
            'url' => $rawUrl,
        ];

        Setting::set(self::SETTING_LAST_SUMMARY_KEY, json_encode($summary, JSON_UNESCAPED_UNICODE));

        return $summary;
    }

    /**
     * Ambil status dan konfigurasi terakhir sinkronisasi Google Sheet.
     *
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $summaryJson = Setting::get(self::SETTING_LAST_SUMMARY_KEY);
        $summary = null;
        if (is_string($summaryJson) && $summaryJson !== '') {
            $decoded = json_decode($summaryJson, true);
            if (is_array($decoded)) {
                $summary = $decoded;
            }
        }

        return [
            'url' => (string) Setting::get(self::SETTING_URL_KEY, self::DEFAULT_SHEET_URL),
            'auto_sync' => Setting::get(self::SETTING_AUTO_SYNC_KEY, '1') === '1',
            'last_sync_at' => Setting::get(self::SETTING_LAST_SYNC_AT_KEY),
            'last_summary' => $summary,
        ];
    }

    /**
     * Jalankan auto-sync berkala hanya jika diaktifkan dan melewati jeda minimum (default 15 menit).
     */
    public function runScheduledAutoSyncIfDue(int $minIntervalMinutes = 15): ?array
    {
        if (Setting::get(self::SETTING_AUTO_SYNC_KEY, '1') !== '1') {
            return null;
        }

        $lastAt = Setting::get(self::SETTING_LAST_SYNC_AT_KEY);
        if ($lastAt) {
            try {
                if (Carbon::parse($lastAt)->gt(now()->subMinutes($minIntervalMinutes))) {
                    return null;
                }
            } catch (\Throwable) {
                // Continue if last timestamp cannot be parsed
            }
        }

        return $this->sync([
            'scope' => 'latest',
            'trigger' => 'auto_cron',
        ]);
    }

    /**
     * Ekstrak Spreadsheet ID dan GID dari URL Google Spreadsheet.
     *
     * @return array{spreadsheet_id: string, gid: string}
     */
    public function extractSpreadsheetCoordinates(string $rawUrl): array
    {
        $spreadsheetId = '1V0pIa0NZCprJqRwnSnikFaLZ-dd50nY0uE3bjVYsUe0';
        if (preg_match('#/spreadsheets/d/([a-zA-Z0-9-_]+)#', $rawUrl, $matches)) {
            $spreadsheetId = $matches[1];
        }

        $gid = self::DEFAULT_GID;
        if (preg_match('/[?&#]gid=([0-9]+)/', $rawUrl, $gidMatches)) {
            $gid = $gidMatches[1];
        }

        return [
            'spreadsheet_id' => $spreadsheetId,
            'gid' => $gid,
        ];
    }

    /**
     * Parse isi CSV mentah menjadi array baris Keep yang terstruktur dan terbersihkan.
     *
     * @return array{success: bool, message: string, total_raw_rows: int, skipped_empty_or_deleted: int, rows: array<int, array<string, mixed>>}
     */
    protected function parseCsvBody(string $body): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $body);
        rewind($stream);

        $header = fgetcsv($stream);
        if (! is_array($header) || empty($header)) {
            fclose($stream);

            return [
                'success' => false,
                'message' => 'Header CSV tidak ditemukan pada Google Spreadsheet.',
                'total_raw_rows' => 0,
                'skipped_empty_or_deleted' => 0,
                'rows' => [],
            ];
        }

        $cleanHeader = array_map(function ($col): string {
            $c = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', trim((string) $col));

            return strtolower(preg_replace('/\s+/', ' ', $c) ?? $c);
        }, $header);

        $rows = [];
        $totalRaw = 0;
        $skipped = 0;
        $nowStr = now('Asia/Makassar')->format('Y-m-d H:i:s');

        while (($rawRow = fgetcsv($stream)) !== false) {
            if (count($rawRow) === 1 && trim((string) ($rawRow[0] ?? '')) === '') {
                continue;
            }

            $totalRaw++;
            $data = [];
            foreach ($cleanHeader as $idx => $key) {
                $data[$key] = $rawRow[$idx] ?? null;
            }

            $hapusData = strtoupper(trim((string) ($data['hapus data'] ?? 'FALSE')));
            if ($hapusData === 'TRUE' || $hapusData === '1' || $hapusData === 'YA') {
                $skipped++;
                continue;
            }

            $nama = $this->cleanUtf8($data['nama'] ?? null, 150);
            $barangKeep = $this->cleanUtf8($data['barang keep'] ?? $data['barang'] ?? null);
            $rawWA = $this->normalizePhone((string) ($data['nomor wa'] ?? $data['no wa'] ?? $data['nomor'] ?? ''));

            $timestampRaw = $this->cleanUtf8($data['timestamp'] ?? null);
            $parsedTimestamp = $this->parseSheetTimestamp($timestampRaw);
            if ($parsedTimestamp === null) {
                $tanggalRaw = $this->cleanUtf8($data['tanggal'] ?? null);
                $parsedTimestamp = $this->parseSheetTimestamp($tanggalRaw);
            }
            $timestampMissing = $parsedTimestamp === null;

            if ($nama === '' && $barangKeep === '' && $rawWA === '' && $parsedTimestamp === null) {
                $skipped++;
                continue;
            }

            $periode = $this->cleanUtf8($data['periode'] ?? null, 35);
            if ($periode === 'Desember-99' || ($periode === '' && $parsedTimestamp === null)) {
                $skipped++;
                continue;
            }

            if ($periode === '' && $parsedTimestamp !== null) {
                $periode = $this->formatPeriodeFromDate($parsedTimestamp);
            }

            $tglInputRaw = $this->cleanUtf8($data['tanggal input ar'] ?? null);
            $parsedTglInput = $this->parseSheetTimestamp($tglInputRaw);

            $rawFollowUpPhone = $this->normalizePhone((string) ($data['nomor follow up'] ?? ''));
            $rawFuColumnPhone = $this->normalizePhone((string) ($data['nomor fu'] ?? ''));
            $statusRaw = strtoupper($this->cleanUtf8($data['status'] ?? '', 50));

            $kompetitor = $this->cleanUtf8(
                $data['nama toko kompetitor (jika user deal di toko lain)']
                ?? $data['nama toko kompetitor']
                ?? null,
                150
            );

            $rawKodeSosmed = $this->cleanUtf8($data['kode sosmed'] ?? null, 60);
            $rawRemarks = $this->cleanUtf8($data['remarks'] ?? $data['remaks'] ?? null, 120);
            $normKodeSosmed = \App\Models\User::normalizeKodeSosmed($rawKodeSosmed ?: $rawRemarks);
            $reportArClean = $this->cleanUtf8($data['report ar'] ?? null, 50);

            $rawCodiceTsFu = $this->cleanUtf8($data['timestamp fu'] ?? $data['waktu fu'] ?? $data['tanggal fu'] ?? $data['tgl fu'] ?? null);
            $parsedTsFu = $this->parseSheetTimestamp($rawCodiceTsFu);

            $rowPayload = [
                'message_id' => $this->cleanUtf8($data['messageid'] ?? $data['message id'] ?? null, 100) ?: null,
                'keep_timestamp' => $parsedTimestamp ? $parsedTimestamp->format('Y-m-d H:i:s') : $nowStr,
                '_timestamp_missing' => $timestampMissing,
                'nomor_sender' => $this->normalizePhone((string) ($data['nomor sender'] ?? '')) ?: $this->cleanUtf8($data['nomor sender'] ?? null, 35),
                'grup_id' => $this->cleanUtf8($data['grup id'] ?? null, 120),
                'sender' => $this->cleanUtf8($data['sender'] ?? null, 120),
                'grup' => $this->cleanUtf8($data['grup'] ?? null, 150),
                'jenis_chat' => $this->cleanUtf8($data['!grup'] ?? $data['jenis chat'] ?? 'GRUP', 20) ?: 'GRUP',
                'nama' => $nama,
                'nomor_wa' => $rawWA,
                'barang_keep' => $barangKeep,
                'tanggal_ambil' => $this->cleanUtf8($data['tanggal ambil'] ?? null, 100),
                'catatan' => $this->cleanUtf8($data['catatan'] ?? null),
                'remarks' => $rawRemarks,
                'kode_sosmed' => $rawKodeSosmed,
                'report_ar' => $reportArClean,
                'tanggal_input_ar' => $parsedTglInput ? $parsedTglInput->format('Y-m-d H:i:s') : null,
                'ar_vlookup' => $this->cleanUtf8($data['ar dari vlookup'] ?? null, 50),
                'tanggal_vlookup' => $this->cleanUtf8($data['tanggal vlookup'] ?? null, 50),
                'cabang' => $this->cleanUtf8($data['cabang'] ?? null, 50),
                'evidence' => $this->cleanUtf8($data['evidence'] ?? null),
                'nomor_follow_up' => $rawFollowUpPhone ?: $this->cleanUtf8($data['nomor follow up'] ?? null, 35),
                'nama_tim_follow_up' => $this->cleanUtf8($data['nama tim follow up'] ?? null, 120),
                'timestamp_fu' => $parsedTsFu ? $parsedTsFu->format('Y-m-d H:i:s') : null,
                'status' => $statusRaw,
                'feedback_tim_fu' => $this->cleanUtf8($data['feedback tim fu'] ?? null),
                'nama_toko_kompetitor' => $kompetitor,
                'user_kredit' => $this->cleanUtf8($data['user kredit'] ?? null, 50) ?: 'NON KREDIT',
                'periode' => $periode,
                'item' => $this->cleanUtf8($data['item'] ?? null, 150),
                'nomor_fu' => $rawFuColumnPhone ?: ($rawFollowUpPhone ?: $this->cleanUtf8($data['nomor fu'] ?? null, 50)),
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
                $rowPayload['kode_sosmed_norm'] = $normKodeSosmed !== '' ? $normKodeSosmed : null;
            }
            $rows[] = $rowPayload;
        }

        fclose($stream);

        return [
            'success' => true,
            'message' => 'OK',
            'total_raw_rows' => $totalRaw,
            'skipped_empty_or_deleted' => $skipped,
            'rows' => $rows,
        ];
    }

    /**
     * Tentukan daftar periode yang akan disinkronisasi sesuai cakupan pilihan.
     *
     * @param  array<int, array<string, mixed>>  $sheetRows
     * @return array<int, string>
     */
    protected function resolveTargetPeriods(array $sheetRows, string $scope, string $explicitPeriode = ''): array
    {
        if ($scope === 'all') {
            return [];
        }

        if ($scope === 'periode' && $explicitPeriode !== '') {
            return [$explicitPeriode];
        }

        $periods = [];
        foreach ($sheetRows as $row) {
            $p = trim((string) ($row['periode'] ?? ''));
            if ($p !== '') {
                $periods[$p] = $this->periodSortWeight($p);
            }
        }

        if (empty($periods)) {
            return [$this->formatPeriodeFromDate(now('Asia/Makassar'))];
        }

        arsort($periods);
        $latestPeriod = (string) array_key_first($periods);
        $currentMonthPeriod = $this->formatPeriodeFromDate(now('Asia/Makassar'));

        $targets = [$latestPeriod];
        if (isset($periods[$currentMonthPeriod]) && $currentMonthPeriod !== $latestPeriod) {
            $targets[] = $currentMonthPeriod;
        }

        return $targets;
    }

    /**
     * Upsert baris hasil parsing ke sosmed_keeps dengan Spreadsheet sebagai patokan utama
     * sambil mempertahankan metadata realtime DCMS (message_id, fu_h1_*, DIHAPUS GRUP).
     *
     * @param  array<int, array<string, mixed>>  $sheetRows
     * @param  array<int, string>  $targetPeriods
     * @return array{inserted: int, updated: int, unchanged: int}
     */
    protected function upsertRows(array $sheetRows, string $scope, array $targetPeriods): array
    {
        if (empty($sheetRows)) {
            return ['inserted' => 0, 'updated' => 0, 'unchanged' => 0];
        }

        $selectCols = [
            'id', 'message_id', 'keep_timestamp', 'nomor_sender', 'grup_id', 'sender', 'grup',
            'jenis_chat', 'nama', 'nomor_wa', 'barang_keep', 'tanggal_ambil', 'catatan', 'remarks',
            'kode_sosmed', 'report_ar', 'tanggal_input_ar', 'ar_vlookup', 'tanggal_vlookup',
            'cabang', 'evidence', 'nomor_follow_up', 'nama_tim_follow_up', 'status',
            'feedback_tim_fu', 'nama_toko_kompetitor', 'user_kredit', 'periode', 'item', 'nomor_fu',
        ];
        $hasTimestampFuCol = \Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'timestamp_fu');
        if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
            $selectCols[] = 'kode_sosmed_norm';
        }
        if ($hasTimestampFuCol) {
            $selectCols[] = 'timestamp_fu';
        }
        $dbQuery = DB::table('sosmed_keeps')->select($selectCols);

        if ($scope !== 'all' && ! empty($targetPeriods)) {
            $dbQuery->where(function ($q) use ($targetPeriods): void {
                $q->whereIn('periode', $targetPeriods)
                    ->orWhereNull('periode')
                    ->orWhere('periode', '');
            });
        }

        $existingRows = $dbQuery->get();

        /** @var array<string, array<int, object>> $exactIndex */
        $exactIndex = [];
        /** @var array<string, array<int, object>> $dayPhoneIndex */
        $dayPhoneIndex = [];
        /** @var array<string, array<int, object>> $dayNameIndex */
        $dayNameIndex = [];

        foreach ($existingRows as $dbRow) {
            $tsStr = $this->normalizeDbTimestamp($dbRow->keep_timestamp ?? null);
            $dayStr = $tsStr !== '' ? substr($tsStr, 0, 10) : '';
            $last8 = $this->phoneLast8((string) ($dbRow->nomor_wa ?? ''));
            $cleanBarang = $this->cleanAlnum((string) ($dbRow->barang_keep ?? ''));
            $cleanNama = $this->cleanAlnum((string) ($dbRow->nama ?? ''));

            if ($tsStr !== '') {
                $exactKey = $tsStr . '|' . ($last8 !== '' ? $last8 : $cleanNama) . '|' . substr($cleanBarang, 0, 40);
                $exactIndex[$exactKey][] = $dbRow;
            }

            if ($dayStr !== '' && $last8 !== '') {
                $dayPhoneIndex[$dayStr . '|' . $last8][] = $dbRow;
            } elseif ($dayStr !== '' && $cleanNama !== '') {
                $dayNameIndex[$dayStr . '|' . $cleanNama][] = $dbRow;
            }
        }

        $matchedDbIds = [];
        $toInsert = [];
        $now = now('Asia/Makassar')->format('Y-m-d H:i:s');
        $inserted = 0;
        $updated = 0;
        $unchanged = 0;

        foreach ($sheetRows as $row) {
            $matched = $this->findMatchingExistingRow(
                $row,
                $exactIndex,
                $dayPhoneIndex,
                $dayNameIndex,
                $matchedDbIds
            );

            if ($matched === null) {
                $insertRow = $row;
                unset($insertRow['_timestamp_missing']);
                if ($hasTimestampFuCol) {
                    $hasFu = \App\Models\SosmedKeep::hasAssignedFollowUpData(
                        $insertRow['nama_tim_follow_up'] ?? null,
                        $insertRow['nomor_fu'] ?? null,
                        $insertRow['nomor_follow_up'] ?? null
                    );
                    if ($hasFu && empty($insertRow['timestamp_fu'])) {
                        $insertRow['timestamp_fu'] = $now;
                    }
                } else {
                    unset($insertRow['timestamp_fu']);
                }
                $insertRow['status'] = \App\Models\SosmedKeep::resolveAutoStatus(
                    $insertRow['status'] ?? null,
                    $insertRow['report_ar'] ?? null,
                    $insertRow['nama_tim_follow_up'] ?? null,
                    $insertRow['nomor_fu'] ?? null,
                    $insertRow['nomor_follow_up'] ?? null
                );
                $insertRow['created_at'] = $now;
                $insertRow['updated_at'] = $now;
                $toInsert[] = $insertRow;
                continue;
            }

            $matchedDbIds[(int) $matched->id] = true;
            $updates = $this->computeSpreadsheetOverrideDiff($matched, $row);

            if (empty($updates)) {
                $unchanged++;
                continue;
            }

            $updates['updated_at'] = $now;
            DB::table('sosmed_keeps')->where('id', $matched->id)->update($updates);
            $updated++;
        }

        if (! empty($toInsert)) {
            foreach (array_chunk($toInsert, 500) as $chunk) {
                DB::table('sosmed_keeps')->insert($chunk);
                $inserted += count($chunk);
            }
        }

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'unchanged' => $unchanged,
        ];
    }

    /**
     * Cari record existing yang cocok dengan baris Spreadsheet (exact timestamp dahulu, lalu tanggal + HP/nama + barang).
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array<int, object>>  $exactIndex
     * @param  array<string, array<int, object>>  $dayPhoneIndex
     * @param  array<string, array<int, object>>  $dayNameIndex
     * @param  array<int, bool>  $matchedDbIds
     */
    protected function findMatchingExistingRow(
        array $row,
        array $exactIndex,
        array $dayPhoneIndex,
        array $dayNameIndex,
        array $matchedDbIds
    ): ?object {
        $tsStr = (string) $row['keep_timestamp'];
        $dayStr = substr($tsStr, 0, 10);
        $last8 = $this->phoneLast8((string) $row['nomor_wa']);
        $cleanBarang = $this->cleanAlnum((string) $row['barang_keep']);
        $cleanNama = $this->cleanAlnum((string) $row['nama']);

        $exactKey = $tsStr . '|' . ($last8 !== '' ? $last8 : $cleanNama) . '|' . substr($cleanBarang, 0, 40);
        if (! empty($exactIndex[$exactKey])) {
            foreach ($exactIndex[$exactKey] as $cand) {
                if (! isset($matchedDbIds[(int) $cand->id])) {
                    return $cand;
                }
            }
        }

        $bucketKey = $dayStr . '|' . ($last8 !== '' ? $last8 : $cleanNama);
        $candidates = $last8 !== '' ? ($dayPhoneIndex[$bucketKey] ?? []) : ($dayNameIndex[$bucketKey] ?? []);

        $bestCandidate = null;
        $bestTimeDiff = PHP_INT_MAX;
        $rowTsEpoch = strtotime($tsStr) ?: 0;

        foreach ($candidates as $cand) {
            if (isset($matchedDbIds[(int) $cand->id])) {
                continue;
            }

            $candBarang = $this->cleanAlnum((string) ($cand->barang_keep ?? ''));
            $barangMatch = ($cleanBarang === '' && $candBarang === '')
                || $cleanBarang === $candBarang
                || (strlen($cleanBarang) >= 6 && strlen($candBarang) >= 6 && (str_contains($cleanBarang, $candBarang) || str_contains($candBarang, $cleanBarang)));

            if (! $barangMatch) {
                continue;
            }

            $candGroup = strtolower(trim((string) ($cand->grup_id ?: $cand->cabang ?: $cand->grup)));
            $rowGroup = strtolower(trim((string) ($row['grup_id'] ?: $row['cabang'] ?: $row['grup'])));
            if ($candGroup !== '' && $rowGroup !== '' && $candGroup !== $rowGroup) {
                continue;
            }

            $candEpoch = strtotime((string) ($cand->keep_timestamp ?? '')) ?: 0;
            $diff = abs($rowTsEpoch - $candEpoch);
            if ($diff < $bestTimeDiff) {
                $bestTimeDiff = $diff;
                $bestCandidate = $cand;
            }
        }

        return $bestCandidate;
    }

    /**
     * Hitung perbedaan kolom antara database dan Spreadsheet dengan Spreadsheet sebagai patokan utama.
     *
     * @param  array<string, mixed>  $sheetRow
     * @return array<string, mixed>
     */
    protected function computeSpreadsheetOverrideDiff(object $existing, array $sheetRow): array
    {
        $updates = [];

        $existingStatus = strtoupper(trim((string) ($existing->status ?? '')));
        $isProtectedDeleted = in_array($existingStatus, self::PROTECTED_DCMS_STATUSES, true);

        // Kolom teks transaksi utama: Spreadsheet menjadi patokan utama bila bernilai atau berubah
        $directSyncFields = [
            'keep_timestamp', 'nomor_sender', 'grup_id', 'sender', 'grup', 'jenis_chat',
            'nama', 'nomor_wa', 'barang_keep', 'tanggal_ambil', 'catatan', 'remarks',
            'kode_sosmed', 'report_ar', 'tanggal_input_ar', 'ar_vlookup', 'tanggal_vlookup',
            'cabang', 'evidence', 'nomor_follow_up', 'nama_tim_follow_up',
            'feedback_tim_fu', 'nama_toko_kompetitor', 'user_kredit', 'periode', 'item', 'nomor_fu',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
            $directSyncFields[] = 'kode_sosmed_norm';
        }

        foreach ($directSyncFields as $field) {
            $newVal = $sheetRow[$field] ?? null;
            $oldVal = $existing->{$field} ?? null;

            if ($field === 'keep_timestamp' || $field === 'tanggal_input_ar') {
                if ($field === 'keep_timestamp' && ! empty($sheetRow['_timestamp_missing'])) {
                    continue;
                }
                $normNew = $this->normalizeDbTimestamp($newVal);
                $normOld = $this->normalizeDbTimestamp($oldVal);
                if ($normNew !== '' && $normNew !== $normOld) {
                    $updates[$field] = $normNew;
                } elseif ($field === 'tanggal_input_ar' && $newVal === null && $normOld !== '' && trim((string) ($sheetRow['report_ar'] ?? '')) === '') {
                    $updates[$field] = null;
                }
                continue;
            }

            $strNew = trim((string) ($newVal ?? ''));
            $strOld = trim((string) ($oldVal ?? ''));

            // Untuk field yang diisi dari webhook/Baileys jika sheet masih kosong pada detik awal,
            // jangan hapus nomor_fu/nama_tim_follow_up yang sudah ter-claim jika di sheet belum masuk,
            // tetapi jika di sheet SUDAH terisi -> timpa sesuai Spreadsheet.
            if (in_array($field, ['nomor_follow_up', 'nama_tim_follow_up', 'nomor_fu'], true)) {
                if ($strNew !== '' && $strNew !== $strOld) {
                    $updates[$field] = $strNew;
                }
                continue;
            }

            if ($strNew !== '' && $strNew !== $strOld) {
                $updates[$field] = $strNew;
            }
        }

        // Sinkronisasi Status (Spreadsheet = patokan utama, kecuali label DIHAPUS GRUP di DCMS;
        // otomatis promosikan ke WIN jika Report AR valid, dan ke ON PROGRESS jika Tim Follow Up terisi saat masih PENDING)
        if (! $isProtectedDeleted) {
            $sheetStatus = strtoupper(trim((string) ($sheetRow['status'] ?? '')));
            $rawTargetStatus = $sheetStatus !== '' ? $sheetStatus : ($existingStatus !== '' ? $existingStatus : 'PENDING');
            $effectiveReportAr = (string) ($updates['report_ar'] ?? $existing->report_ar ?? '');
            $effectiveFuName = (string) ($updates['nama_tim_follow_up'] ?? $existing->nama_tim_follow_up ?? '');
            $effectiveNomorFu = (string) ($updates['nomor_fu'] ?? $existing->nomor_fu ?? '');
            $effectiveNomorFollowUp = (string) ($updates['nomor_follow_up'] ?? $existing->nomor_follow_up ?? '');

            $hasValidAr = \App\Models\SosmedKeep::hasValidReportAr($effectiveReportAr);
            $hasAssignedFu = \App\Models\SosmedKeep::hasAssignedFollowUpData($effectiveFuName, $effectiveNomorFu, $effectiveNomorFollowUp);
            $targetStatus = \App\Models\SosmedKeep::resolveAutoStatus(
                $rawTargetStatus,
                $effectiveReportAr,
                $effectiveFuName,
                $effectiveNomorFu,
                $effectiveNomorFollowUp
            );

            // Jangan turunkan status DCMS jika sheet masih kosong; tetap promosikan ke WIN / ON PROGRESS bila syarat terpenuhi
            if ($targetStatus !== $existingStatus && ($sheetStatus !== '' || $existingStatus === '' || $hasValidAr || $hasAssignedFu)) {
                $updates['status'] = $targetStatus;
            }
        }

        // Pertahankan timestamp_fu yang sudah tercatat di DCMS saat Sync GSheet (jangan timpa menjadi kosong jika sheet tidak punya kolom Timestamp FU)
        if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'timestamp_fu')) {
            $normSheetTsFu = $this->normalizeDbTimestamp($sheetRow['timestamp_fu'] ?? null);
            $normOldTsFu = $this->normalizeDbTimestamp($existing->timestamp_fu ?? null);
            $effectiveFuNameAfter = (string) ($updates['nama_tim_follow_up'] ?? $existing->nama_tim_follow_up ?? '');
            $effectiveNomorFuAfter = (string) ($updates['nomor_fu'] ?? $existing->nomor_fu ?? '');
            $effectiveNomorFollowUpAfter = (string) ($updates['nomor_follow_up'] ?? $existing->nomor_follow_up ?? '');
            $hasFuAfter = \App\Models\SosmedKeep::hasAssignedFollowUpData(
                $effectiveFuNameAfter,
                $effectiveNomorFuAfter,
                $effectiveNomorFollowUpAfter
            );

            if ($normSheetTsFu !== '' && $normSheetTsFu !== $normOldTsFu) {
                $updates['timestamp_fu'] = $normSheetTsFu;
            } elseif ($hasFuAfter && $normOldTsFu === '') {
                $updates['timestamp_fu'] = now('Asia/Makassar')->format('Y-m-d H:i:s');
            }
        }

        return $updates;
    }

    /**
     * Parse format tanggal dari Google Spreadsheet (m/d/Y, d/m/Y, ISO, lokal titik HH.mm.ss, atau bulan Indonesia).
     */
    public function parseSheetTimestamp(?string $val, bool $preferMonthFirst = true): ?Carbon
    {
        if ($val === null) {
            return null;
        }

        $trimmed = trim($val);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        // Bersihkan suffix zona waktu (WITA/WIB/WIT), koma pemisah tanggal-jam, dan spasi ganda
        $normalized = preg_replace('/\b(WITA|WIB|WIT)\b/iu', '', $trimmed) ?? $trimmed;
        $normalized = str_replace(',', ' ', $normalized);
        $normalized = trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})(?:\s+(\d{1,2})[:.](\d{1,2})(?:[:.](\d{1,2}))?(?:\s*(AM|PM))?)?$/i', $normalized, $m)) {
            $p1 = (int) $m[1];
            $p2 = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            $hour = (int) ($m[4] ?? 0);
            $minute = (int) ($m[5] ?? 0);
            $second = (int) ($m[6] ?? 0);
            $ampm = strtoupper((string) ($m[7] ?? ''));
            if ($ampm === 'PM' && $hour < 12) {
                $hour += 12;
            } elseif ($ampm === 'AM' && $hour === 12) {
                $hour = 0;
            }

            if ($p1 > 12) {
                $day = $p1;
                $month = $p2;
            } elseif ($p2 > 12) {
                $month = $p1;
                $day = $p2;
            } else {
                $month = $preferMonthFirst ? $p1 : $p2;
                $day = $preferMonthFirst ? $p2 : $p1;
            }

            if (checkdate($month, $day, $year)) {
                return Carbon::create($year, $month, $day, $hour, $minute, $second, 'Asia/Makassar');
            }
        }

        // Ubah pemisah jam bertitik pada format YYYY-MM-DD HH.MM.SS -> YYYY-MM-DD HH:MM:SS
        $normalized = preg_replace('/(\s\d{1,2})\.(\d{2})(?:\.(\d{2}))?$/', '$1:$2:$3', $normalized) ?? $normalized;
        $normalized = rtrim($normalized, ':');

        // Translasi nama bulan Indonesia ke Inggris agar Carbon::parse mengenali "23 Des 2026 14:20"
        $indoMonths = [
            '/\bjanuari\b/iu' => 'January', '/\bfebruari\b/iu' => 'February', '/\bpebruari\b/iu' => 'February',
            '/\bmaret\b/iu' => 'March', '/\bapril\b/iu' => 'April', '/\bmei\b/iu' => 'May',
            '/\bjuni\b/iu' => 'June', '/\bjuli\b/iu' => 'July', '/\bagustus\b/iu' => 'August',
            '/\bseptember\b/iu' => 'September', '/\boktober\b/iu' => 'October',
            '/\bnovember\b/iu' => 'November', '/\bnopember\b/iu' => 'November', '/\bdesember\b/iu' => 'December',
            '/\bjan\b/iu' => 'Jan', '/\bfeb\b/iu' => 'Feb', '/\bmar\b/iu' => 'Mar',
            '/\bapr\b/iu' => 'Apr', '/\bjun\b/iu' => 'Jun', '/\bjul\b/iu' => 'Jul',
            '/\bagu(?:st)?\b/iu' => 'Aug', '/\bsep(?:t)?\b/iu' => 'Sep', '/\bokt\b/iu' => 'Oct',
            '/\bnov\b/iu' => 'Nov', '/\bdes\b/iu' => 'Dec',
        ];
        $normalized = preg_replace(array_keys($indoMonths), array_values($indoMonths), $normalized) ?? $normalized;

        try {
            return Carbon::parse($normalized, 'Asia/Makassar');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{
     *     success: bool,
     *     message: string,
     *     scope: string,
     *     target_periods: array<int, string>,
     *     total_csv_rows: int,
     *     processed: int,
     *     inserted: int,
     *     updated: int,
     *     unchanged: int,
     *     skipped: int,
     *     duration_ms: int,
     *     synced_at: string,
     *     url: string
     * }
     */
    private function errorResult(string $message, string $scope, string $url, float $startedAt): array
    {
        return [
            'success' => false,
            'message' => $message,
            'scope' => $scope,
            'target_periods' => [],
            'total_csv_rows' => 0,
            'processed' => 0,
            'inserted' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'synced_at' => now('Asia/Makassar')->toIso8601String(),
            'url' => $url,
        ];
    }

    private function cleanUtf8(?string $str, int $limit = 0): string
    {
        if ($str === null || $str === '') {
            return '';
        }

        $clean = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean);
        $clean = trim((string) $clean);

        if ($limit > 0 && mb_strlen($clean) > $limit) {
            return mb_substr($clean, 0, $limit);
        }

        return $clean;
    }

    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8') && strlen($digits) >= 8 && strlen($digits) <= 13) {
            return '62' . $digits;
        }

        return $digits;
    }

    private function phoneLast8(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        return strlen($digits) >= 8 ? substr($digits, -8) : $digits;
    }

    private function cleanAlnum(string $val): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $val) ?? '');
    }

    private function normalizeDbTimestamp(mixed $val): string
    {
        if ($val === null) {
            return '';
        }

        $str = trim((string) $val);
        if ($str === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $str)) {
            return $str;
        }

        try {
            return Carbon::parse($str)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $str;
        }
    }

    private function formatPeriodeFromDate(Carbon $dt): string
    {
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return ($monthNames[$dt->month] ?? 'Bulan') . '-' . substr((string) $dt->year, -2);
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
