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

class FollowUpOutreachJob implements ShouldQueue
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

        if ($lead->status !== LeadStatus::Contacted || $lead->ai_paused || $lead->followup_sent_at) {
            return;
        }

        $check = $guard->canSendCold($instance, respectDelay: true);
        if (! $check['ok']) {
            Log::info('Follow-up adiado', ['lead' => $lead->id, 'reason' => $check['reason']]);

            return;
        }

        $reserve = $pool->reserveColdSlot($instance);
        if (! ($reserve['ok'] ?? false)) {
            return;
        }

        $instance = $reserve['instance'];
        $text = $copy->generateFollowUp($lead, $guard->now());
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

            if ($instance->fresh()->status->value === 'paused_alert') {
                $notifications->notifyCircuitBreaker($instance, $e->getMessage());
            }

            throw $e;
        }

        $guard->markSuccess($instance);

        $lead->followup_sent_at = $guard->now();
        $lead->last_interaction_at = $guard->now();
        $lead->whatsapp_instance_id = $instance->id;
        $lead->save();

        $lead->messages()->create([
            'whatsapp_instance_id' => $instance->id,
            'direction' => MessageDirection::Outbound,
            'sender_type' => SenderType::SystemFollowup,
            'message_id' => data_get($sent, 'key.id'),
            'content' => $text,
            'metadata' => $sent,
        ]);
    }
}
