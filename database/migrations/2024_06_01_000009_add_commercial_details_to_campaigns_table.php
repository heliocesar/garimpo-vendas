<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->decimal('monthly_recurring_fee', 10, 2)->nullable()->default(50.00)->after('offer_price');
            $table->boolean('recurring_is_optional')->default(true)->after('monthly_recurring_fee');
            $table->text('recurring_benefits')->nullable()->after('recurring_is_optional');
            $table->string('payment_terms', 255)->nullable()->after('recurring_benefits');
            $table->text('onboarding_requirements')->nullable()->after('payment_terms');
            $table->text('offer_inclusions')->nullable()->after('onboarding_requirements');
        });

        DB::table('campaigns')->update([
            'monthly_recurring_fee' => 50.00,
            'recurring_is_optional' => true,
            'recurring_benefits' => 'Hospedagem gerenciada, SSL, backup e alterações ilimitadas de fotos e textos pelo WhatsApp.',
            'payment_terms' => 'Pagamento 100% na entrega após aprovação, via Pix ou Cartão',
            'onboarding_requirements' => 'Logo, fotos dos serviços/espaço, endereço e WhatsApp de atendimento',
            'offer_inclusions' => 'Design profissional exclusivo, botão direto para WhatsApp, otimização para buscas no Google e entrega em 48h',
        ]);
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn([
                'monthly_recurring_fee',
                'recurring_is_optional',
                'recurring_benefits',
                'payment_terms',
                'onboarding_requirements',
                'offer_inclusions',
            ]);
        });
    }
};
