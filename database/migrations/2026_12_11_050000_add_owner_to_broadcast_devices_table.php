<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('broadcast_devices')) {
            Schema::table('broadcast_devices', function (Blueprint $table) {
                if (! Schema::hasColumn('broadcast_devices', 'user_id')) {
                    $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('broadcast_devices', 'kode_sosmed_norm')) {
                    $table->string('kode_sosmed_norm', 40)->nullable()->index()->after('user_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('broadcast_devices')) {
            Schema::table('broadcast_devices', function (Blueprint $table) {
                if (Schema::hasColumn('broadcast_devices', 'kode_sosmed_norm')) {
                    $table->dropIndex(['kode_sosmed_norm']);
                    $table->dropColumn('kode_sosmed_norm');
                }
                if (Schema::hasColumn('broadcast_devices', 'user_id')) {
                    $table->dropConstrainedForeignId('user_id');
                }
            });
        }
    }
};
