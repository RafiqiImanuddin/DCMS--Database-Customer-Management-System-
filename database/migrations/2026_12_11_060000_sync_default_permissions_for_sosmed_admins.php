<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'permissions')) {
            return;
        }

        $defaultPerms = json_encode(User::defaultSosmedAdminPermissions());
        $now = now();

        $users = DB::table('users')
            ->where('role', 'admin')
            ->whereRaw('LOWER(email) LIKE ?', ['%@dcms.local'])
            ->select(['id', 'email', 'username', 'kode_sosmed', 'kode_sosmed_norm'])
            ->get();

        foreach ($users as $row) {
            $email = strtolower(trim((string) ($row->email ?? '')));
            $kodeNorm = User::normalizeKodeSosmed($row->kode_sosmed_norm ?: ($row->kode_sosmed ?? ''));

            if (! str_contains($email, 'sosmed') && $kodeNorm === '') {
                continue;
            }

            DB::table('users')
                ->where('id', $row->id)
                ->update([
                    'permissions' => $defaultPerms,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // Tidak ada rollback otomatis untuk mencegah perubahan izin manual admin pasca deploy.
    }
};
