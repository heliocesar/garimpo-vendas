<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\City;
use App\Services\LeadScraperService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScrapeCityLeadsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(
        public int $campaignId,
        public int $cityId,
    ) {
        $this->onQueue('scraper');
    }

    public function handle(LeadScraperService $scraper): void
    {
        $campaign = Campaign::query()->find($this->campaignId);
        $city = City::query()->with('state')->find($this->cityId);

        if (! $campaign || ! $city || $campaign->status !== CampaignStatus::Active) {
            return;
        }

        $scraper->scrapeCity($campaign, $city);
    }
}
