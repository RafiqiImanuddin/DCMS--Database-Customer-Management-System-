<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan pelacakan status pengiriman (sent/delivered/read) pada BroadcastReport dan CrmFollowUp.
     */
    public function up(): void
    {
        if (Schema::hasTable('broadcast_reports')) {
            Schema::table('broadcast_reports', function (Blueprint $table): void {
                if (! Schema::hasColumn('broadcast_reports', 'external_message_id')) {
                    $table->string('external_message_id', 120)->nullable()->index()->after('status');
                }
                if (! Schema::hasColumn('broadcast_reports', 'delivery_status')) {
                    $table->string('delivery_status', 20)->default('sent')->index()->after('external_message_id');
                }
                if (! Schema::hasColumn('broadcast_reports', 'delivered_at')) {
                    $table->timestamp('delivered_at')->nullable()->after('sent_at');
                }
                if (! Schema::hasColumn('broadcast_reports', 'read_at')) {
                    $table->timestamp('read_at')->nullable()->after('delivered_at');
                }
            });

            DB::table('broadcast_reports')
                ->where('status', 'failed')
                ->update(['delivery_status' => 'failed']);
        }

        if (Schema::hasTable('crm_follow_ups')) {
            Schema::table('crm_follow_ups', function (Blueprint $table): void {
                if (! Schema::hasColumn('crm_follow_ups', 'broadcast_delivery_status')) {
                    $table->string('broadcast_delivery_status', 20)->default('sent')->index()->after('broadcasted_at');
                }
                if (! Schema::hasColumn('crm_follow_ups', 'broadcast_read_at')) {
                    $table->timestamp('broadcast_read_at')->nullable()->after('broadcast_delivery_status');
                }
            });

            // Tiket CRM yang sudah jelas memiliki balasan WA menandakan pesan broadcast sebelumnya sudah dibaca
            DB::table('crm_follow_ups')
                ->where(function ($q): void {
                    $q->whereRaw("UPPER(COALESCE(status, '')) = 'RESPONDED'")
                        ->orWhereNotNull('last_reply_at')
                        ->orWhere(function ($sub): void {
                            $sub->whereNotNull('last_reply_snippet')->whereRaw("TRIM(last_reply_snippet) != ''");
                        });
                })
                ->update([
                    'broadcast_delivery_status' => 'read',
                    'broadcast_read_at' => DB::raw('COALESCE(broadcast_read_at, last_reply_at, updated_at)'),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_follow_ups')) {
            Schema::table('crm_follow_ups', function (Blueprint $table): void {
                foreach (['broadcast_read_at', 'broadcast_delivery_status'] as $col) {
                    if (Schema::hasColumn('crm_follow_ups', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('broadcast_reports')) {
            Schema::table('broadcast_reports', function (Blueprint $table): void {
                foreach (['read_at', 'delivered_at', 'delivery_status', 'external_message_id'] as $col) {
                    if (Schema::hasColumn('broadcast_reports', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
