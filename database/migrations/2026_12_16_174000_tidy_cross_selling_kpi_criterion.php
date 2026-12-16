<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rapikan parameter KPI Cross-Selling (nama, kode snake_case, deskripsi, dan benchmark target)
     * agar seragam dengan kriteria KPI lainnya.
     */
    public function up(): void
    {
        if (! Schema::hasTable('kpi_criteria')) {
            return;
        }

        $now = now();
        $candidates = DB::table('kpi_criteria')
            ->whereIn('code', ['cross-acc', 'cross_acc', 'cross_selling'])
            ->orWhereRaw("LOWER(TRIM(name)) IN ('crosselling', 'cross-selling', 'cross selling')")
            ->orderBy('id')
            ->get();

        foreach ($candidates as $crit) {
            $oldCode = (string) $crit->code;
            $targetCode = $oldCode;

            if (in_array($oldCode, ['cross-acc', 'cross_acc'], true)) {
                $existsTarget = DB::table('kpi_criteria')
                    ->where('code', 'cross_selling')
                    ->where('id', '!=', $crit->id)
                    ->exists();
                if (! $existsTarget) {
                    $targetCode = 'cross_selling';
                }
            }

            $currentName = trim((string) $crit->name);
            $newName = in_array(strtolower($currentName), ['crosselling', 'cross-selling', 'cross selling', ''], true)
                ? 'Penawaran Cross-Selling & Aksesoris'
                : $currentName;

            $currentDesc = trim((string) ($crit->description ?? ''));
            $newDesc = $currentDesc !== ''
                ? $currentDesc
                : 'Kepatuhan menawarkan produk tambahan, aksesoris, proteksi gadget, atau paket bundling relevan sesuai kebutuhan konsumen.';

            $currentBenchmark = trim((string) ($crit->target_benchmark ?? ''));
            $newBenchmark = $currentBenchmark !== ''
                ? $currentBenchmark
                : 'Aktif tawarkan aksesoris / produk tambahan';

            DB::table('kpi_criteria')
                ->where('id', $crit->id)
                ->update([
                    'code' => $targetCode,
                    'name' => $newName,
                    'description' => $newDesc,
                    'target_benchmark' => $newBenchmark,
                    'updated_at' => $now,
                ]);

            if ($oldCode !== $targetCode && Schema::hasTable('sales_assessments')) {
                $assessments = DB::table('sales_assessments')->select(['id', 'scores'])->get();
                foreach ($assessments as $assessment) {
                    $scores = json_decode((string) $assessment->scores, true);
                    if (! is_array($scores) || ! array_key_exists($oldCode, $scores)) {
                        continue;
                    }
                    if (! array_key_exists($targetCode, $scores)) {
                        $scores[$targetCode] = $scores[$oldCode];
                    }
                    unset($scores[$oldCode]);
                    DB::table('sales_assessments')
                        ->where('id', $assessment->id)
                        ->update([
                            'scores' => json_encode($scores),
                            'updated_at' => $now,
                        ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Biarkan data tetap rapi tanpa menghapus kriteria yang sudah aktif dipakai.
    }
};
