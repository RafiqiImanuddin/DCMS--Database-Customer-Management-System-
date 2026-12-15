<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kembalikan tiket CRM yang salah ditandai RESPONDED akibat paket protokol/kosong Baileys ke status NEW.
     */
    public function up(): void
    {
        if (! Schema::hasTable('crm_follow_ups')) {
            return;
        }

        DB::table('crm_follow_ups')
            ->whereRaw("UPPER(COALESCE(status, '')) = 'RESPONDED'")
            ->whereNotNull('last_reply_at')
            ->where(function ($q): void {
                $q->whereNull('last_reply_snippet')
                    ->orWhereRaw("TRIM(last_reply_snippet) = ''");
            })
            ->where(function ($q): void {
                $q->whereNull('feedback')
                    ->orWhereRaw("TRIM(feedback) = ''");
            })
            ->update([
                'status' => 'NEW',
                'last_reply_at' => null,
                'last_reply_snippet' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Data phantom RESPONDED tidak perlu dikembalikan ke state invalid
    }
};
