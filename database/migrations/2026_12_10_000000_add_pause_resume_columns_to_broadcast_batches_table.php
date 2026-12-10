<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcast_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('broadcast_batches', 'target_prediction_ids')) {
                $table->json('target_prediction_ids')->nullable()->after('image_url');
            }
            if (!Schema::hasColumn('broadcast_batches', 'gateway_target')) {
                $table->string('gateway_target', 30)->default('broadcast')->after('target_prediction_ids');
            }
            if (!Schema::hasColumn('broadcast_batches', 'redirect_to')) {
                $table->string('redirect_to', 60)->nullable()->after('gateway_target');
            }
        });
    }

    public function down(): void
    {
        Schema::table('broadcast_batches', function (Blueprint $table) {
            $columns = [];
            foreach (['target_prediction_ids', 'gateway_target', 'redirect_to'] as $col) {
                if (Schema::hasColumn('broadcast_batches', $col)) {
                    $columns[] = $col;
                }
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
