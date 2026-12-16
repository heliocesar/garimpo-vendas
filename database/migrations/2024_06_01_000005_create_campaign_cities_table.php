<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('city_id')->constrained('cities')->cascadeOnDelete();
            $table->enum('status', ['pending', 'scraping', 'completed'])->default('pending')->index();
            $table->unsignedInteger('leads_found')->default(0);
            $table->timestamp('scraped_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'city_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_cities');
    }
};
