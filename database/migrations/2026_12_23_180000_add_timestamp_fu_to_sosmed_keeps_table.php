<?php

use App\Models\SosmedKeep;
use Carbon\Carbon;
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

        if (! Schema::hasColumn('sosmed_keeps', 'timestamp_fu')) {
            Schema::table('sosmed_keeps', function (Blueprint $table): void {
                $table->dateTime('timestamp_fu')->nullable()->index()->after('nama_tim_follow_up');
            });
        }

        // Backfill timestamp_fu untuk baris yang sudah di-claim agar tidak tampil '-' setelah migrasi
        $hasQueue = Schema::hasColumn('sosmed_keeps', 'reaction_queue');
        $cols = ['id', 'keep_timestamp', 'nama_tim_follow_up', 'nomor_fu', 'nomor_follow_up', 'updated_at', 'created_at'];
        if ($hasQueue) {
            $cols[] = 'reaction_queue';
        }

        DB::table('sosmed_keeps')
            ->whereNull('timestamp_fu')
            ->select($cols)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($hasQueue): void {
                foreach ($rows as $row) {
                    if (! SosmedKeep::hasAssignedFollowUpData(
                        $row->nama_tim_follow_up ?? null,
                        $row->nomor_fu ?? null,
                        $row->nomor_follow_up ?? null
                    )) {
                        continue;
                    }

                    $resolvedTs = null;
                    if ($hasQueue && ! empty($row->reaction_queue)) {
                        $queue = is_string($row->reaction_queue)
                            ? json_decode($row->reaction_queue, true)
                            : $row->reaction_queue;
                        $firstMs = is_array($queue) ? ($queue[0]['reacted_at_ms'] ?? null) : null;
                        if (is_numeric($firstMs) && (int) $firstMs > 0) {
                            try {
                                $resolvedTs = Carbon::createFromTimestampMs((int) $firstMs, 'Asia/Makassar')
                                    ->format('Y-m-d H:i:s');
                            } catch (\Throwable) {
                            }
                        }
                    }

                    if ($resolvedTs === null) {
                        $fallbackRaw = $row->updated_at ?: ($row->keep_timestamp ?: $row->created_at);
                        if (! empty($fallbackRaw)) {
                            try {
                                $resolvedTs = Carbon::parse((string) $fallbackRaw)->format('Y-m-d H:i:s');
                            } catch (\Throwable) {
                            }
                        }
                    }

                    if ($resolvedTs !== null) {
                        DB::table('sosmed_keeps')
                            ->where('id', $row->id)
                            ->update(['timestamp_fu' => $resolvedTs]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('sosmed_keeps') && Schema::hasColumn('sosmed_keeps', 'timestamp_fu')) {
            Schema::table('sosmed_keeps', function (Blueprint $table): void {
                $table->dropColumn('timestamp_fu');
            });
        }
    }
};
