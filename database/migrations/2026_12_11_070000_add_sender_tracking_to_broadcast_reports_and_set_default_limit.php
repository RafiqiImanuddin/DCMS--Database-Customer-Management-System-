<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('broadcast_reports')) {
            Schema::table('broadcast_reports', function (Blueprint $table) {
                if (! Schema::hasColumn('broadcast_reports', 'broadcast_device_id')) {
                    $table->unsignedBigInteger('broadcast_device_id')->nullable()->after('broadcast_batch_id');
                    $table->index('broadcast_device_id', 'br_reports_device_idx');
                }
                if (! Schema::hasColumn('broadcast_reports', 'sender_key')) {
                    $table->string('sender_key', 64)->nullable()->after('broadcast_device_id');
                    $table->index(['sender_key', 'status', 'sent_at'], 'br_reports_sender_quota_idx');
                }
            });

            if (Schema::hasTable('broadcast_batches')) {
                $batches = DB::table('broadcast_batches')
                    ->whereNotNull('gateway_target')
                    ->where('gateway_target', '!=', 'rotate')
                    ->select(['id', 'gateway_target'])
                    ->get();

                foreach ($batches as $batch) {
                    $target = trim((string) $batch->gateway_target);
                    if ($target === '') {
                        continue;
                    }

                    $deviceId = null;
                    if (str_starts_with($target, 'device:')) {
                        $deviceId = (int) substr($target, 7) ?: null;
                    } elseif (! in_array($target, ['broadcast', 'default'], true)) {
                        continue;
                    }

                    DB::table('broadcast_reports')
                        ->where('broadcast_batch_id', $batch->id)
                        ->whereNull('sender_key')
                        ->update([
                            'broadcast_device_id' => $deviceId,
                            'sender_key' => $target,
                        ]);
                }
            }
        }

        if (Schema::hasTable('settings')) {
            $existing = DB::table('settings')->where('key', 'broadcast_daily_limit')->first();
            if (! $existing) {
                DB::table('settings')->insert([
                    'key' => 'broadcast_daily_limit',
                    'value' => '20',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ((string) $existing->value === '250') {
                DB::table('settings')
                    ->where('key', 'broadcast_daily_limit')
                    ->update([
                        'value' => '20',
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('broadcast_reports')) {
            Schema::table('broadcast_reports', function (Blueprint $table) {
                if (Schema::hasColumn('broadcast_reports', 'sender_key')) {
                    $table->dropIndex('br_reports_sender_quota_idx');
                    $table->dropColumn('sender_key');
                }
                if (Schema::hasColumn('broadcast_reports', 'broadcast_device_id')) {
                    $table->dropIndex('br_reports_device_idx');
                    $table->dropColumn('broadcast_device_id');
                }
            });
        }
    }
};
