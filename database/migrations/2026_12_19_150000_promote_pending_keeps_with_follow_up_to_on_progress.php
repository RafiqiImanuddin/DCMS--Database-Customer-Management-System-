<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sosmed_keeps')) {
            return;
        }

        $placeholders = ['', '-', '—', '--', '""', 'NULL', 'N/A', 'NA'];
        $pendingStatuses = ['', 'PENDING', 'BELUM DIINPUT', 'BELUM DI-CLAIM', 'NEW', 'UNASSIGN'];

        DB::table('sosmed_keeps')
            ->where(function ($q) use ($pendingStatuses): void {
                $q->whereNull('status')
                    ->orWhereIn(DB::raw('UPPER(TRIM(status))'), $pendingStatuses);
            })
            ->where(function ($q) use ($placeholders): void {
                $q->where(function ($sq) use ($placeholders): void {
                    $sq->whereNotNull('nama_tim_follow_up')
                        ->whereNotIn(DB::raw('UPPER(TRIM(nama_tim_follow_up))'), $placeholders);
                })
                    ->orWhereRaw("LENGTH(TRIM(COALESCE(nomor_fu, ''))) >= 8")
                    ->orWhereRaw("LENGTH(TRIM(COALESCE(nomor_follow_up, ''))) >= 8");
            })
            ->update(['status' => 'ON PROGRESS']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Backfill data status historis tidak perlu di-rollback.
    }
};
