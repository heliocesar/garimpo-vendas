<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('niche', 120);
            $table->enum('target_scope', ['brazil', 'state', 'population', 'cities'])->default('brazil');
            $table->char('target_uf', 2)->nullable();
            $table->unsignedBigInteger('min_population')->nullable();
            $table->decimal('offer_price', 10, 2)->default(500.00);
            $table->decimal('domain_annual_fee', 10, 2)->default(40.00);
            $table->unsignedSmallInteger('delivery_hours')->default(48);
            $table->string('demo_url', 255)->nullable();
            $table->enum('status', ['active', 'paused', 'completed'])->default('active')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
