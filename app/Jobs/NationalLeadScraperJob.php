<?php

namespace App\Jobs;

use App\Services\LeadTopUpService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NationalLeadScraperJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public ?int $campaignId = null,
    ) {
        $this->onQueue('scraper');
    }

    public function handle(LeadTopUpService $topUp): void
    {
        $topUp->topUp($this->campaignId);
    }
}
