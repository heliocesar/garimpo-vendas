<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained('states')->cascadeOnDelete();
            $table->unsignedInteger('ibge_code')->unique();
            $table->string('name', 150);
            $table->unsignedBigInteger('population')->nullable()->index();
            $table->char('ddd', 2)->nullable()->index();
            $table->boolean('is_capital')->default(false);
            $table->timestamps();

            $table->index(['state_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};
