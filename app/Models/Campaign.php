<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Enums\ScraperFilterMode;
use App\Enums\TargetScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Campaign extends Model
{
    public const DEFAULT_RECURRING_BENEFITS = 'Hospedagem gerenciada, SSL, backup e alterações ilimitadas de fotos e textos pelo WhatsApp.';

    public const DEFAULT_PAYMENT_TERMS = 'Pagamento 100% na entrega após aprovação, via Pix ou Cartão';

    public const DEFAULT_ONBOARDING = 'Logo, fotos dos serviços/espaço, endereço e WhatsApp de atendimento';

    public const DEFAULT_OFFER_INCLUSIONS = 'Design profissional exclusivo, botão direto para WhatsApp, otimização para buscas no Google e entrega em 48h';

    protected $fillable = [
        'name',
        'niche',
        'scraper_filter_mode',
        'target_scope',
        'target_uf',
        'min_population',
        'offer_price',
        'monthly_recurring_fee',
        'recurring_is_optional',
        'recurring_benefits',
        'payment_terms',
        'onboarding_requirements',
        'offer_inclusions',
        'domain_annual_fee',
        'delivery_hours',
        'demo_url',
        'custom_outreach_template',
        'custom_followup_template',
        'custom_sales_prompt',
        'handoff_whatsapp_override',
        'partner_client_name',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'target_scope' => TargetScope::class,
            'scraper_filter_mode' => ScraperFilterMode::class,
            'status' => CampaignStatus::class,
            'offer_price' => 'decimal:2',
            'monthly_recurring_fee' => 'decimal:2',
            'recurring_is_optional' => 'boolean',
            'domain_annual_fee' => 'decimal:2',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function commercialDefaults(): array
    {
        return [
            'monthly_recurring_fee' => 50.00,
            'recurring_is_optional' => true,
            'recurring_benefits' => self::DEFAULT_RECURRING_BENEFITS,
            'payment_terms' => self::DEFAULT_PAYMENT_TERMS,
            'onboarding_requirements' => self::DEFAULT_ONBOARDING,
            'offer_inclusions' => self::DEFAULT_OFFER_INCLUSIONS,
        ];
    }

    public function campaignCities(): HasMany
    {
        return $this->hasMany(CampaignCity::class);
    }

    public function cities(): HasManyThrough
    {
        return $this->hasManyThrough(City::class, CampaignCity::class, 'campaign_id', 'id', 'id', 'city_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function formattedPrice(): string
    {
        return 'R$ '.number_format((float) $this->offer_price, 2, ',', '.');
    }

    public function formattedMonthlyFee(): string
    {
        return 'R$ '.number_format((float) ($this->monthly_recurring_fee ?? 50), 2, ',', '.');
    }

    public function priceBadge(): string
    {
        return $this->formattedPrice().' + '.$this->formattedMonthlyFee().'/mês';
    }

    public function scraperFilterMode(): ScraperFilterMode
    {
        return $this->scraper_filter_mode ?? ScraperFilterMode::NoWebsite;
    }

    public function hasPartnerOperation(): bool
    {
        return filled($this->partner_client_name)
            || filled($this->handoff_whatsapp_override)
            || filled($this->custom_outreach_template)
            || filled($this->custom_followup_template)
            || filled($this->custom_sales_prompt);
    }
}
