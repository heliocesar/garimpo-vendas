<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\AiSalesAgentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessDebouncedAiReplyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(
        public int $leadId,
        public string $token,
    ) {
        $this->onQueue('ai-replies');
    }

    public function handle(AiSalesAgentService $agent): void
    {
        $lead = Lead::query()->find($this->leadId);
        if (! $lead) {
            return;
        }

        $agent->replyIfTokenMatches($lead, $this->token);
    }
}
