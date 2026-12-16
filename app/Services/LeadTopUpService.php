<?php

namespace App\Services;

use App\Enums\CampaignCityStatus;
use App\Enums\CampaignStatus;
use App\Enums\InstanceStatus;
use App\Enums\LeadStatus;
use App\Enums\TargetScope;
use App\Jobs\ScrapeCityLeadsJob;
use App\Models\Campaign;
use App\Models\CampaignCity;
use App\Models\City;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class LeadTopUpService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ScrapeBudgetService $budget,
        private readonly BrazilGeoService $geo,
    ) {}

    /**
     * @return array{dispatched: int, pruned: int, ready: int, target: int, remaining_searches: int, reason: string}
     */
    public function topUp(?int $campaignId = null): array
    {
        $this->resetStuckScraping();

        $ready = $this->readyLeadCount();
        $target = $this->stockTarget();
        $base = [
            'dispatched' => 0,
            'pruned' => 0,
            'ready' => $ready,
            'target' => $target,
            'remaining_searches' => $this->budget->remainingSearches(),
            'reason' => '',
        ];

        $campaigns = $campaignId
            ? Campaign::query()->where('id', $campaignId)->get()
            : Campaign::query()->where('status', CampaignStatus::Active)->orderBy('id')->get();

        $pruned = 0;
        foreach ($campaigns as $campaign) {
            $pruned += $this->pruneOutOfScope($campaign);
        }
        $base['pruned'] = $pruned;

        if ($this->leadsNeeded() <= 0) {
            $base['reason'] = 'Estoque de leads já cobre os próximos '.$this->settings->leadStockDays().' dia(s) de disparo.';

            return $base;
        }

        if ($this->budget->remainingSearches() <= 0) {
            $base['reason'] = 'Teto diário de buscas Serper já foi atingido.';

            return $base;
        }

        $sorted = $campaigns
            ->filter(fn (Campaign $campaign) => $campaign->status === CampaignStatus::Active)
            ->sortBy(fn (Campaign $campaign) => $this->readyLeadCountFor($campaign));

        $dispatched = 0;
        foreach ($sorted as $campaign) {
            if ($this->leadsNeeded() <= 0 || $this->budget->remainingSearches() <= 0) {
                break;
            }

            $dispatched += $this->dispatchForCampaign($campaign);
        }

        $base['dispatched'] = $dispatched;
        $base['remaining_searches'] = $this->budget->remainingSearches();
        $base['ready'] = $this->readyLeadCount();
        $base['reason'] = $dispatched > 0
            ? "{$dispatched} cidade(s) na fila, respeitando o teto Serper e o estoque do dia."
            : 'Nenhuma cidade pendente no escopo da campanha.';

        return $base;
    }

    public function readyLeadCount(): int
    {
        return Lead::query()
            ->whereIn('status', [LeadStatus::WhatsappValid, LeadStatus::QueuedOutreach])
            ->whereHas('campaign', fn ($query) => $query->where('status', CampaignStatus::Active))
            ->count();
    }

    public function stockTarget(): int
    {
        return $this->dailyOutreachCapacity() * $this->settings->leadStockDays();
    }

    public function leadsNeeded(): int
    {
        return max(0, $this->stockTarget() - $this->readyLeadCount());
    }

    public function dailyOutreachCapacity(): int
    {
        $instances = WhatsappInstance::query()
            ->whereIn('status', [InstanceStatus::Active, InstanceStatus::WarmingUp])
            ->get();

        $sum = $instances->sum(fn (WhatsappInstance $instance) => $instance->effectiveColdLimit());

        return max((int) config('garimpo.outreach.daily_cold_limit', 20), (int) $sum);
    }

    public function pruneOutOfScope(Campaign $campaign): int
    {
        if ($campaign->target_scope === TargetScope::Cities) {
            return 0;
        }

        $inScope = $this->scopeCityQuery($campaign)->pluck('id');

        if ($inScope->isEmpty()) {
            return 0;
        }

        return CampaignCity::query()
            ->where('campaign_id', $campaign->id)
            ->whereNotIn('city_id', $inScope)
            ->delete();
    }

    public function cityIsInScope(Campaign $campaign, City $city): bool
    {
        return $this->scopeCityQuery($campaign)->where('cities.id', $city->id)->exists();
    }

    /**
     * @return Builder<City>
     */
    public function scopeCityQuery(Campaign $campaign): Builder
    {
        $query = City::query()->with('state')->orderByDesc('population')->orderBy('name');

        return match ($campaign->target_scope) {
            TargetScope::State => $query->whereHas('state', fn ($q) => $q->where('uf', $campaign->target_uf)),
            TargetScope::Population => $query->where('population', '>=', (int) $campaign->min_population),
            TargetScope::Cities => $query->whereIn('id', $campaign->campaignCities()->pluck('city_id')),
            TargetScope::Brazil => $query,
        };
    }

    private function dispatchForCampaign(Campaign $campaign): int
    {
        $needed = $this->leadsNeeded();
        $remaining = $this->budget->remainingSearches();
        $maxCities = $this->settings->scraperMaxCitiesPerRun();
        $byNeed = (int) ceil($needed / $this->settings->expectedLeadsPerCity());
        $slots = max(1, min($maxCities, $remaining, $byNeed));

        $cities = $this->nextCities($campaign, $remaining, $slots);
        $delay = 0;

        foreach ($cities as $city) {
            CampaignCity::query()->firstOrCreate(
                ['campaign_id' => $campaign->id, 'city_id' => $city->id],
                ['status' => CampaignCityStatus::Pending],
            );

            ScrapeCityLeadsJob::dispatch($campaign->id, $city->id)
                ->delay(now()->addSeconds($delay))
                ->onQueue('scraper');

            $delay += 25;
        }

        if ($cities->isNotEmpty()) {
            Log::info('Garimpo reabastecendo fila', [
                'campaign' => $campaign->id,
                'cities' => $cities->pluck('id')->all(),
                'needed' => $needed,
                'remaining_searches' => $remaining,
            ]);
        }

        return $cities->count();
    }

    /**
     * @return Collection<int, City>
     */
    private function nextCities(Campaign $campaign, int $searchBudget, int $maxCities): Collection
    {
        $busy = CampaignCity::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', [CampaignCityStatus::Completed, CampaignCityStatus::Scraping])
            ->pluck('city_id');

        $candidates = $this->scopeCityQuery($campaign)
            ->whereNotIn('id', $busy)
            ->get();

        $picked = collect();
        $left = $searchBudget;

        foreach ($candidates as $city) {
            if ($picked->count() >= $maxCities || $left <= 0) {
                break;
            }

            $cost = $this->searchCost($city);
            if ($cost > $left) {
                continue;
            }

            $picked->push($city);
            $left -= $cost;
        }

        return $picked;
    }

    private function searchCost(City $city): int
    {
        return max(1, count($this->geo->searchDistricts($city)));
    }

    private function readyLeadCountFor(Campaign $campaign): int
    {
        return $campaign->leads()
            ->whereIn('status', [LeadStatus::WhatsappValid, LeadStatus::QueuedOutreach])
            ->count();
    }

    private function resetStuckScraping(): void
    {
        CampaignCity::query()
            ->where('status', CampaignCityStatus::Scraping)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->update(['status' => CampaignCityStatus::Pending]);
    }
}
