<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('city_id')->constrained('cities')->restrictOnDelete();
            $table->foreignId('whatsapp_instance_id')->nullable()->constrained('whatsapp_instances')->nullOnDelete();
            $table->string('place_id', 191)->unique();
            $table->string('business_name', 200);
            $table->string('phone_raw', 50)->nullable();
            $table->string('phone_e164', 20)->unique();
            $table->boolean('has_whatsapp')->default(false)->index();
            $table->string('original_website', 255)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('neighborhood', 120)->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->enum('status', [
                'SCRAPED',
                'WHATSAPP_VALID',
                'INVALID_PHONE',
                'QUEUED_OUTREACH',
                'CONTACTED',
                'IN_CONVERSATION',
                'QUALIFIED_HANDOFF',
                'WON',
                'LOST',
            ])->default('SCRAPED')->index();
            $table->boolean('ai_paused')->default(false);
            $table->string('handoff_reason', 255)->nullable();
            $table->text('handoff_summary')->nullable();
            $table->timestamp('last_interaction_at')->nullable()->index();
            $table->json('raw_data')->nullable();
            $table->timestamps();

            $table->index(['status', 'has_whatsapp', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
