<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcast_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('broadcast_batches', 'message_variants')) {
                $table->json('message_variants')->nullable()->after('message');
            }
        });
    }

    public function down(): void
    {
        Schema::table('broadcast_batches', function (Blueprint $table) {
            if (Schema::hasColumn('broadcast_batches', 'message_variants')) {
                $table->dropColumn('message_variants');
            }
        });
    }
};
