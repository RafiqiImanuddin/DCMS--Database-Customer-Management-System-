<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'kode_sosmed')) {
                $table->string('kode_sosmed', 80)->nullable()->after('role')->index();
            }
            if (! Schema::hasColumn('users', 'kode_sosmed_norm')) {
                $table->string('kode_sosmed_norm', 40)->nullable()->after('kode_sosmed')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'kode_sosmed_norm')) {
                $table->dropColumn('kode_sosmed_norm');
            }
            if (Schema::hasColumn('users', 'kode_sosmed')) {
                $table->dropColumn('kode_sosmed');
            }
        });
    }
};
