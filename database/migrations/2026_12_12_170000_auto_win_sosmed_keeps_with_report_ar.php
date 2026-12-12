<?php

use App\Models\SosmedKeep;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sinkronisasi status lama Format Keep menjadi WIN untuk baris yang sudah memiliki Report AR valid.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sosmed_keeps')) {
            return;
        }

        DB::table('sosmed_keeps')
            ->whereNotNull('report_ar')
            ->whereRaw("TRIM(report_ar) != ''")
            ->select(['id', 'status', 'report_ar'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $resolved = SosmedKeep::resolveAutoStatusFromReportAr($row->status, $row->report_ar);
                    $current = strtoupper(trim((string) ($row->status ?? '')));
                    if ($resolved === 'WIN' && $current !== 'WIN') {
                        DB::table('sosmed_keeps')
                            ->where('id', $row->id)
                            ->update([
                                'status' => 'WIN',
                                'updated_at' => now(),
                            ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Backfill data tidak di-rollback agar status transaksi WIN tetap aman
    }
};
