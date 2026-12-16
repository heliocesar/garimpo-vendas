<?php

namespace App\Jobs;

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\SenderType;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use App\Services\EvolutionApiService;
use App\Services\NotificationService;
use App\Services\OutreachCopyGeneratorService;
use App\Services\WhatsappGuardService;
use App\Services\WhatsappPoolService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class DispatchOutreachJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(
        public int $leadId,
        public int $instanceId,
    ) {
        $this->onQueue('outreach');
    }

    public function handle(
        WhatsappGuardService $guard,
        WhatsappPoolService $pool,
        OutreachCopyGeneratorService $copy,
        EvolutionApiService $evolution,
        NotificationService $notifications,
    ): void {
        $lead = Lead::query()->with(['city.state', 'campaign'])->find($this->leadId);
        $instance = WhatsappInstance::query()->find($this->instanceId);

        if (! $lead || ! $instance) {
            return;
        }

        if (! in_array($lead->status, [LeadStatus::QueuedOutreach, LeadStatus::WhatsappValid], true)) {
            return;
        }

        $check = $guard->canSendCold($instance, respectDelay: true);
        if (! $check['ok']) {
            $lead->status = LeadStatus::WhatsappValid;
            $lead->whatsapp_instance_id = null;
            $lead->save();
            Log::info('Outreach adiado', ['lead' => $lead->id, 'reason' => $check['reason']]);

            return;
        }

        $reserve = $pool->reserveColdSlot($instance);
        if (! ($reserve['ok'] ?? false)) {
            $lead->status = LeadStatus::WhatsappValid;
            $lead->whatsapp_instance_id = null;
            $lead->save();

            return;
        }

        $instance = $reserve['instance'];
        $text = $copy->generate($lead, $guard->now());
        $delay = random_int(
            (int) config('garimpo.outreach.composing_min_seconds', 3),
            (int) config('garimpo.outreach.composing_max_seconds', 6),
        );

        try {
            $evolution->sendPresence($instance->instance_key, $lead->phone_e164, 'composing', $delay * 1000);
            sleep($delay);
            $sent = $evolution->sendText($instance->instance_key, $lead->phone_e164, $text);
        } catch (\Throwable $e) {
            $pool->rollbackColdSlot($instance);
            $guard->markFailure($instance, $e);
            $lead->status = LeadStatus::WhatsappValid;
            $lead->save();

            if ($instance->fresh()->status->value === 'paused_alert') {
                $notifications->notifyCircuitBreaker($instance, $e->getMessage());
            }

            throw $e;
        }

        $guard->markSuccess($instance);

        $lead->status = LeadStatus::Contacted;
        $lead->whatsapp_instance_id = $instance->id;
        $lead->last_interaction_at = $guard->now();
        $lead->save();

        $lead->messages()->create([
            'whatsapp_instance_id' => $instance->id,
            'direction' => MessageDirection::Outbound,
            'sender_type' => SenderType::SystemOutreach,
            'message_id' => data_get($sent, 'key.id'),
            'content' => $text,
            'metadata' => $sent,
        ]);
    }
}
