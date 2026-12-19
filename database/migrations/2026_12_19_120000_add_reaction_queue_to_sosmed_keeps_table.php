<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sosmed_keeps', function (Blueprint $table) {
            if (! Schema::hasColumn('sosmed_keeps', 'reaction_queue')) {
                $table->json('reaction_queue')->nullable()->after('nama_tim_follow_up');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sosmed_keeps', function (Blueprint $table) {
            if (Schema::hasColumn('sosmed_keeps', 'reaction_queue')) {
                $table->dropColumn('reaction_queue');
            }
        });
    }
};
