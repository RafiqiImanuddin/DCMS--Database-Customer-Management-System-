<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sosmed_keeps') || ! Schema::hasColumn('sosmed_keeps', 'reaction_queue')) {
            return;
        }

        DB::table('sosmed_keeps')
            ->whereNotNull('reaction_queue')
            ->select(['id', 'nomor_fu', 'nomor_follow_up', 'reaction_queue'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $rawFu = preg_replace('/\D/', '', (string) ($row->nomor_fu ?: $row->nomor_follow_up)) ?: '';
                    $isCurrentLid = $rawFu === '' || strlen($rawFu) > 13 || (! str_starts_with($rawFu, '628') && ! str_starts_with($rawFu, '08') && ! str_starts_with($rawFu, '8'));
                    if (! $isCurrentLid) {
                        continue;
                    }

                    $queue = is_string($row->reaction_queue)
                        ? json_decode($row->reaction_queue, true)
                        : $row->reaction_queue;
                    if (! is_array($queue) || empty($queue)) {
                        continue;
                    }

                    $first = $queue[0] ?? null;
                    $candidatePhone = preg_replace('/\D/', '', (string) ($first['phone'] ?? '')) ?: '';
                    if ($candidatePhone === '' || strlen($candidatePhone) > 13) {
                        continue;
                    }
                    if (str_starts_with($candidatePhone, '08')) {
                        $candidatePhone = '628'.substr($candidatePhone, 2);
                    } elseif (str_starts_with($candidatePhone, '8')) {
                        $candidatePhone = '62'.$candidatePhone;
                    }
                    if (! str_starts_with($candidatePhone, '628') || strlen($candidatePhone) < 10) {
                        continue;
                    }

                    $queue[0]['phone'] = $candidatePhone;
                    $queue[0]['norm'] = $candidatePhone;

                    DB::table('sosmed_keeps')
                        ->where('id', $row->id)
                        ->update([
                            'nomor_fu' => $candidatePhone,
                            'nomor_follow_up' => $candidatePhone,
                            'reaction_queue' => json_encode(array_values($queue)),
                        ]);
                }
            });
    }

    public function down(): void
    {
        // Non-destructive data cleanup
    }
};
