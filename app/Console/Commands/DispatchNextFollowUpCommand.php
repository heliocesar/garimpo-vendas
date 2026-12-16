<?php

namespace App\Console\Commands;

use App\Enums\LeadStatus;
use App\Jobs\FollowUpOutreachJob;
use App\Models\Lead;
use App\Services\WhatsappGuardService;
use App\Services\WhatsappPoolService;
use Illuminate\Console\Command;

class DispatchNextFollowUpCommand extends Command
{
    protected $signature = 'outreach:dispatch-followup';

    protected $description = 'Enfileira no máximo 1 follow-up de 24h para lead CONTACTED, respeitando o guard do chip';

    public function handle(WhatsappGuardService $guard, WhatsappPoolService $pool): int
    {
        if ($guard->isGlobalPaused() || ! $guard->isWithinBusinessHours()) {
            return self::SUCCESS;
        }

        $instance = $pool->claimAvailableInstance();
        if (! $instance) {
            return self::SUCCESS;
        }

        $now = $guard->now();
        $lead = Lead::query()
            ->where('status', LeadStatus::Contacted)
            ->where('ai_paused', false)
            ->whereNull('followup_sent_at')
            ->whereNotNull('last_interaction_at')
            ->where('last_interaction_at', '<=', $now->copy()->subHours(24))
            ->where('last_interaction_at', '>=', $now->copy()->subHours(72))
            ->orderByDesc('priority_score')
            ->orderBy('id')
            ->first();

        if (! $lead) {
            return self::SUCCESS;
        }

        $elapsed = $instance->last_outreach_at
            ? $instance->last_outreach_at->diffInSeconds($now)
            : null;

        $jitter = $guard->jitterDelay($instance);
        $delay = $elapsed === null ? random_int(15, 45) : max(0, $jitter - $elapsed);

        FollowUpOutreachJob::dispatch($lead->id, $instance->id)
            ->delay(now()->addSeconds($delay))
            ->onQueue('outreach');

        $this->info("Follow-up do lead #{$lead->id} na fila do chip {$instance->instance_key} com delay de {$delay}s.");

        return self::SUCCESS;
    }
}
