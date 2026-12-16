<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_instances', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('instance_key', 100)->unique();
            $table->string('phone_number', 20)->nullable();
            $table->enum('status', [
                'active',
                'warming_up',
                'paused',
                'paused_alert',
                'disconnected',
            ])->default('active')->index();
            $table->unsignedInteger('daily_cold_limit')->default(20);
            $table->unsignedInteger('daily_total_limit')->default(120);
            $table->unsignedInteger('cold_sent_today')->default(0);
            $table->unsignedInteger('total_sent_today')->default(0);
            $table->unsignedInteger('warmup_day')->default(15);
            $table->boolean('is_warming_up')->default(false);
            $table->unsignedInteger('min_delay_seconds')->default(600);
            $table->unsignedInteger('max_delay_seconds')->default(900);
            $table->timestamp('last_outreach_at')->nullable();
            $table->unsignedTinyInteger('consecutive_failures')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_instances');
    }
};
