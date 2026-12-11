<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_follow_ups')) {
            return;
        }

        Schema::create('crm_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('broadcast_report_id')->nullable()->unique();
            $table->unsignedBigInteger('broadcast_batch_id')->nullable()->index();
            $table->unsignedBigInteger('repeat_order_prediction_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('kode_sosmed', 80)->nullable()->index();
            $table->string('kode_sosmed_norm', 40)->nullable()->index();
            $table->string('customer_code', 64)->nullable()->index();
            $table->string('customer_name', 150);
            $table->string('phone_number', 32)->index();
            $table->string('cabang', 60)->nullable()->index();
            $table->string('item_name', 255)->nullable();
            $table->string('campaign_title', 180)->nullable();
            $table->string('sender_display', 120)->nullable();
            $table->text('broadcast_message')->nullable();
            $table->timestamp('broadcasted_at')->nullable()->index();
            $table->string('status', 40)->default('NEW')->index();
            $table->string('pic_name', 120)->nullable();
            $table->string('pic_phone', 40)->nullable();
            $table->text('feedback')->nullable();
            $table->string('report_ar', 60)->nullable();
            $table->string('lose_reason', 60)->nullable();
            $table->timestamp('last_reply_at')->nullable();
            $table->string('last_reply_snippet', 255)->nullable();
            $table->timestamp('last_follow_up_at')->nullable();
            $table->timestamp('next_follow_up_at')->nullable();
            $table->timestamps();

            $table->index(['kode_sosmed_norm', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_follow_ups');
    }
};
