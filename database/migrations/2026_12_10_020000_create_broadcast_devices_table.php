<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('broadcast_devices')) {
            Schema::create('broadcast_devices', function (Blueprint $table) {
                $table->id();
                $table->string('label', 100);
                $table->string('session_key', 60)->unique();
                $table->string('server_url', 255)->nullable();
                $table->string('api_key', 255)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('wa_name', 120)->nullable();
                $table->string('status', 30)->default('disconnected');
                $table->timestamp('connected_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_devices');
    }
};
