<?php

use App\Services\KeepKpiSummaryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sosmed_keeps')) {
            return;
        }

        if (! Schema::hasColumn('sosmed_keeps', 'omzet_ar')) {
            Schema::table('sosmed_keeps', function (Blueprint $table): void {
                if (Schema::hasColumn('sosmed_keeps', 'report_ar')) {
                    $table->decimal('omzet_ar', 18, 2)->nullable()->after('report_ar');
                } else {
                    $table->decimal('omzet_ar', 18, 2)->nullable();
                }
            });
        }

        if (! Schema::hasTable('cross_sellings')) {
            return;
        }

        /** @var KeepKpiSummaryService $kpiService */
        $kpiService = app(KeepKpiSummaryService::class);

        DB::table('sosmed_keeps')
            ->whereNotNull('report_ar')
            ->where('report_ar', '!=', '')
            ->orderBy('id')
            ->select(['id', 'report_ar'])
            ->chunkById(500, function ($rows) use ($kpiService): void {
                $arList = $rows->pluck('report_ar')->all();
                $omzetMap = $kpiService->resolveCrossSellingOmzetMap($arList);
                if (empty($omzetMap)) {
                    return;
                }

                foreach ($rows as $row) {
                    $digits = $kpiService->normalizeArDocDigits((string) ($row->report_ar ?? ''));
                    if ($digits !== '' && array_key_exists($digits, $omzetMap)) {
                        DB::table('sosmed_keeps')
                            ->where('id', $row->id)
                            ->update(['omzet_ar' => $omzetMap[$digits]]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('sosmed_keeps') && Schema::hasColumn('sosmed_keeps', 'omzet_ar')) {
            Schema::table('sosmed_keeps', function (Blueprint $table): void {
                $table->dropColumn('omzet_ar');
            });
        }
    }
};
