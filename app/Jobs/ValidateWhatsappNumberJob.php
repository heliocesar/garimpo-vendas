<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\LeadScraperService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ValidateWhatsappNumberJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $leadId)
    {
        $this->onQueue('default');
    }

    public function handle(LeadScraperService $scraper): void
    {
        $lead = Lead::query()->find($this->leadId);
        if ($lead) {
            $scraper->validateWhatsapp($lead);
        }
    }
}
