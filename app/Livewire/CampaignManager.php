<?php

namespace App\Livewire;

use App\Enums\CampaignCityStatus;
use App\Enums\CampaignStatus;
use App\Enums\ScraperFilterMode;
use App\Enums\TargetScope;
use App\Models\Campaign;
use App\Models\CampaignCity;
use App\Models\City;
use App\Models\State;
use App\Services\BrazilianPhoneNormalizer;
use App\Services\LeadTopUpService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Campanhas')]
class CampaignManager extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $niche = '';

    public string $scraper_filter_mode = 'no_website';

    public string $partner_client_name = '';

    public string $handoff_whatsapp_override = '';

    public string $custom_outreach_template = '';

    public string $custom_followup_template = '';

    public string $custom_sales_prompt = '';

    public bool $showMultiNiche = false;

    public string $demo_url = '';

    public string $offer_price = '500.00';

    public string $monthly_recurring_fee = '50.00';

    public bool $recurring_is_optional = true;

    public string $recurring_benefits = Campaign::DEFAULT_RECURRING_BENEFITS;

    public string $offer_inclusions = Campaign::DEFAULT_OFFER_INCLUSIONS;

    public string $payment_terms = Campaign::DEFAULT_PAYMENT_TERMS;

    public string $onboarding_requirements = Campaign::DEFAULT_ONBOARDING;

    public string $target_scope = 'brazil';

    public ?string $target_uf = null;

    public ?int $min_population = 250000;

    public string $citySearch = '';

    /** @var list<int> */
    public array $selectedCityIds = [];

    public bool $showForm = false;

    public function addCity(int $id): void
    {
        if (! in_array($id, $this->selectedCityIds, true)) {
            $this->selectedCityIds[] = $id;
        }
        $this->citySearch = '';
    }

    public function removeCity(int $id): void
    {
        $this->selectedCityIds = array_values(array_filter($this->selectedCityIds, fn ($cid) => $cid !== $id));
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
        $this->showMultiNiche = false;
    }

    public function toggleMultiNiche(): void
    {
        $this->showMultiNiche = ! $this->showMultiNiche;
    }

    public function edit(int $id): void
    {
        $campaign = Campaign::query()->with('campaignCities')->findOrFail($id);

        $this->editingId = $campaign->id;
        $this->name = $campaign->name;
        $this->niche = $campaign->niche;
        $this->scraper_filter_mode = $campaign->scraperFilterMode()->value;
        $this->partner_client_name = (string) ($campaign->partner_client_name ?? '');
        $this->handoff_whatsapp_override = (string) ($campaign->handoff_whatsapp_override ?? '');
        $this->custom_outreach_template = (string) ($campaign->custom_outreach_template ?? '');
        $this->custom_followup_template = (string) ($campaign->custom_followup_template ?? '');
        $this->custom_sales_prompt = (string) ($campaign->custom_sales_prompt ?? '');
        $this->showMultiNiche = $campaign->hasPartnerOperation();
        $this->demo_url = (string) $campaign->demo_url;
        $this->offer_price = number_format((float) $campaign->offer_price, 2, '.', '');
        $this->monthly_recurring_fee = number_format((float) ($campaign->monthly_recurring_fee ?? 50), 2, '.', '');
        $this->recurring_is_optional = (bool) $campaign->recurring_is_optional;
        $this->recurring_benefits = (string) ($campaign->recurring_benefits ?: Campaign::DEFAULT_RECURRING_BENEFITS);
        $this->offer_inclusions = (string) ($campaign->offer_inclusions ?: Campaign::DEFAULT_OFFER_INCLUSIONS);
        $this->payment_terms = (string) ($campaign->payment_terms ?: Campaign::DEFAULT_PAYMENT_TERMS);
        $this->onboarding_requirements = (string) ($campaign->onboarding_requirements ?: Campaign::DEFAULT_ONBOARDING);
        $this->target_scope = $campaign->target_scope->value;
        $this->target_uf = $campaign->target_uf;
        $this->min_population = $campaign->min_population ? (int) $campaign->min_population : 250000;
        $this->selectedCityIds = $campaign->campaignCities->pluck('city_id')->map(fn ($id) => (int) $id)->all();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:150',
            'niche' => 'required|string|max:120',
            'scraper_filter_mode' => 'required|in:no_website,all_businesses,low_reviews,no_booking_link',
            'partner_client_name' => 'nullable|string|max:120',
            'handoff_whatsapp_override' => 'nullable|string|max:30',
            'custom_outreach_template' => 'nullable|string',
            'custom_followup_template' => 'nullable|string',
            'custom_sales_prompt' => 'nullable|string',
            'demo_url' => 'nullable|url|max:255',
            'offer_price' => 'required|numeric|min:0',
            'monthly_recurring_fee' => 'nullable|numeric|min:0',
            'recurring_benefits' => 'nullable|string',
            'offer_inclusions' => 'nullable|string',
            'payment_terms' => 'nullable|string|max:255',
            'onboarding_requirements' => 'nullable|string',
            'target_scope' => 'required|in:brazil,state,population,cities',
            'target_uf' => 'nullable|required_if:target_scope,state|size:2',
        ]);

        $handoffOverride = $this->normalizedHandoffWhatsapp();
        if (filled($this->handoff_whatsapp_override) && $handoffOverride === null) {
            $this->addError('handoff_whatsapp_override', 'Informe um WhatsApp válido no formato 55… (E.164).');

            return;
        }

        $payload = [
            'name' => $this->name,
            'niche' => $this->niche,
            'scraper_filter_mode' => ScraperFilterMode::from($this->scraper_filter_mode),
            'partner_client_name' => $this->nullableText($this->partner_client_name),
            'handoff_whatsapp_override' => $handoffOverride,
            'custom_outreach_template' => $this->nullableText($this->custom_outreach_template),
            'custom_followup_template' => $this->nullableText($this->custom_followup_template),
            'custom_sales_prompt' => $this->nullableText($this->custom_sales_prompt),
            'demo_url' => $this->demo_url ?: null,
            'offer_price' => $this->offer_price,
            'monthly_recurring_fee' => $this->monthly_recurring_fee !== '' ? $this->monthly_recurring_fee : 50,
            'recurring_is_optional' => $this->recurring_is_optional,
            'recurring_benefits' => $this->recurring_benefits ?: Campaign::DEFAULT_RECURRING_BENEFITS,
            'offer_inclusions' => $this->offer_inclusions ?: Campaign::DEFAULT_OFFER_INCLUSIONS,
            'payment_terms' => $this->payment_terms ?: Campaign::DEFAULT_PAYMENT_TERMS,
            'onboarding_requirements' => $this->onboarding_requirements ?: Campaign::DEFAULT_ONBOARDING,
            'target_scope' => TargetScope::from($this->target_scope),
            'target_uf' => $this->target_uf,
            'min_population' => $this->target_scope === 'population' ? $this->min_population : null,
        ];

        if ($this->editingId) {
            $campaign = Campaign::query()->findOrFail($this->editingId);
            $campaign->fill($payload)->save();
        } else {
            $campaign = Campaign::query()->create(array_merge($payload, [
                'status' => CampaignStatus::Active,
            ]));
        }

        if ($this->target_scope === 'cities') {
            $keep = $this->selectedCityIds;
            CampaignCity::query()
                ->where('campaign_id', $campaign->id)
                ->whereNotIn('city_id', $keep ?: [0])
                ->delete();

            foreach ($keep as $cityId) {
                CampaignCity::query()->firstOrCreate(
                    ['campaign_id' => $campaign->id, 'city_id' => $cityId],
                    ['status' => CampaignCityStatus::Pending],
                );
            }
        } else {
            app(LeadTopUpService::class)->pruneOutOfScope($campaign);
        }

        $this->resetForm();
        session()->flash('status', 'Campanha salva com as regras comerciais.');
    }

    public function startScrape(int $id, LeadTopUpService $topUp): void
    {
        $result = $topUp->topUp($id);
        session()->flash('status', $result['reason'].' Estoque '.$result['ready'].'/'.$result['target'].' · Serper restante hoje: '.$result['remaining_searches'].'.');
    }

    public function toggle(int $id): void
    {
        $campaign = Campaign::query()->findOrFail($id);
        $campaign->status = $campaign->status === CampaignStatus::Active
            ? CampaignStatus::Paused
            : CampaignStatus::Active;
        $campaign->save();
    }

    public function resetForm(): void
    {
        $this->reset(
            'editingId',
            'name',
            'niche',
            'partner_client_name',
            'handoff_whatsapp_override',
            'custom_outreach_template',
            'custom_followup_template',
            'custom_sales_prompt',
            'demo_url',
            'target_uf',
            'selectedCityIds',
            'showForm',
            'showMultiNiche',
            'citySearch',
        );
        $this->scraper_filter_mode = ScraperFilterMode::NoWebsite->value;
        $this->offer_price = '500.00';
        $this->monthly_recurring_fee = '50.00';
        $this->recurring_is_optional = true;
        $this->recurring_benefits = Campaign::DEFAULT_RECURRING_BENEFITS;
        $this->offer_inclusions = Campaign::DEFAULT_OFFER_INCLUSIONS;
        $this->payment_terms = Campaign::DEFAULT_PAYMENT_TERMS;
        $this->onboarding_requirements = Campaign::DEFAULT_ONBOARDING;
        $this->target_scope = 'brazil';
        $this->min_population = 250000;
    }

    public function render()
    {
        $cityResults = [];
        if (mb_strlen($this->citySearch) >= 2) {
            $cityResults = City::query()
                ->with('state')
                ->where('name', 'like', '%'.$this->citySearch.'%')
                ->orderBy('name')
                ->limit(12)
                ->get();
        }

        $campaigns = Campaign::query()
            ->withCount(['leads', 'campaignCities'])
            ->with(['campaignCities' => fn ($q) => $q->select('id', 'campaign_id', 'status')])
            ->latest()
            ->get();

        return view('livewire.campaigns', [
            'campaigns' => $campaigns,
            'states' => State::query()->orderBy('name')->get(),
            'cityResults' => $cityResults,
            'selectedCities' => City::query()->with('state')->whereIn('id', $this->selectedCityIds)->get(),
            'cityCount' => City::query()->count(),
            'scraperFilterModes' => ScraperFilterMode::cases(),
        ]);
    }

    private function nullableText(string $value): ?string
    {
        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function normalizedHandoffWhatsapp(): ?string
    {
        $raw = trim($this->handoff_whatsapp_override);
        if ($raw === '') {
            return null;
        }

        return app(BrazilianPhoneNormalizer::class)->normalize($raw);
    }
}
