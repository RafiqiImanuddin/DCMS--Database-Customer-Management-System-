<?php

namespace App\Console\Commands;

use App\Services\GoogleSheetKeepSyncService;
use Illuminate\Console\Command;

class SyncGoogleSheetKeepCommand extends Command
{
    protected $signature = 'keep:sync-google-sheet
                            {--url= : URL Google Spreadsheet}
                            {--sheet=DATA KEEP : Nama sheet yang akan disinkron}
                            {--latest-only : Sinkronkan hanya periode terbaru / bulan berjalan}
                            {--periode= : Sinkronkan periode tertentu (mis. Desember-26)}
                            {--truncate : Kosongkan tabel sebelum sinkronisasi}';

    protected $description = 'Sinkronisasi Smart Upsert data format keep dari Google Spreadsheet ke tabel sosmed_keeps';

    public function handle(GoogleSheetKeepSyncService $syncService): int
    {
        $rawUrl = trim((string) ($this->option('url') ?: ''));
        $periode = trim((string) ($this->option('periode') ?: ''));
        $scope = $periode !== '' ? 'periode' : ($this->option('latest-only') ? 'latest' : 'all');

        $this->info('Memulai Smart Sync Google Spreadsheet (Sheet: ' . ($this->option('sheet') ?: 'DATA KEEP') . ', Scope: ' . $scope . ')...');

        $result = $syncService->sync([
            'url' => $rawUrl !== '' ? $rawUrl : null,
            'scope' => $scope,
            'periode' => $periode,
            'truncate' => (bool) $this->option('truncate'),
            'trigger' => 'artisan',
        ]);

        if (! $result['success']) {
            $this->error($result['message']);

            return 1;
        }

        $this->info('✅ ' . $result['message']);
        $this->line(sprintf(
            'Diproses: %d baris | Dilewati (kosong/hapus): %d | Durasi: %d ms',
            $result['processed'],
            $result['skipped'],
            $result['duration_ms']
        ));

        return 0;
    }
}
