<?php

namespace App\Console\Commands;

use App\Enums\LeadStatus;
use App\Jobs\DispatchOutreachJob;
use App\Models\Lead;
use App\Services\WhatsappGuardService;
use App\Services\WhatsappPoolService;
use Illuminate\Console\Command;

class DispatchNextOutreachCommand extends Command
{
    protected $signature = 'outreach:dispatch-next';

    protected $description = 'Seleciona o próximo lead WHATSAPP_VALID e agenda o disparo frio com jitter de 10 a 15 minutos';

    public function handle(WhatsappGuardService $guard, WhatsappPoolService $pool): int
    {
        if ($guard->isGlobalPaused() || ! $guard->isWithinBusinessHours()) {
            return self::SUCCESS;
        }

        $instance = $pool->claimAvailableInstance();
        if (! $instance) {
            return self::SUCCESS;
        }

        $lead = Lead::query()
            ->readyForOutreach()
            ->whereHas('campaign', fn ($q) => $q->where('status', 'active'))
            ->first();

        if (! $lead) {
            return self::SUCCESS;
        }

        $lead->status = LeadStatus::QueuedOutreach;
        $lead->whatsapp_instance_id = $instance->id;
        $lead->save();

        $elapsed = $instance->last_outreach_at
            ? $instance->last_outreach_at->diffInSeconds($guard->now())
            : null;

        $jitter = $guard->jitterDelay($instance);
        $delay = $elapsed === null ? random_int(15, 45) : max(0, $jitter - $elapsed);

        DispatchOutreachJob::dispatch($lead->id, $instance->id)
            ->delay(now()->addSeconds($delay))
            ->onQueue('outreach');

        $this->info("Lead #{$lead->id} na fila do chip {$instance->instance_key} com delay de {$delay}s.");

        return self::SUCCESS;
    }
}
