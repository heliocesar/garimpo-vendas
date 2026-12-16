<?php

namespace App\Services;

use App\Enums\InstanceStatus;
use App\Models\WhatsappInstance;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class WhatsappGuardService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function isGlobalPaused(): bool
    {
        return $this->settings->boolean('global_outreach_paused', false);
    }

    public function pauseGlobal(bool $paused = true): void
    {
        $this->settings->set('global_outreach_paused', $paused ? 'true' : 'false');
    }

    public function now(): Carbon
    {
        return Carbon::now($this->settings->timezone());
    }

    public function isWithinBusinessHours(?Carbon $at = null): bool
    {
        $now = $at?->copy()->timezone($this->settings->timezone()) ?? $this->now();

        if ($now->isWeekend()) {
            return false;
        }

        $start = Carbon::createFromFormat('H:i', $this->settings->businessHoursStart(), $this->settings->timezone())
            ->setDateFrom($now);
        $end = Carbon::createFromFormat('H:i', $this->settings->businessHoursEnd(), $this->settings->timezone())
            ->setDateFrom($now);

        return $now->betweenIncluded($start, $end);
    }

    /**
     * @return array{ok: bool, reason: string|null}
     */
    public function canSendCold(WhatsappInstance $instance, bool $respectDelay = true): array
    {
        if ($this->isGlobalPaused()) {
            return ['ok' => false, 'reason' => 'Prospecção global pausada.'];
        }

        if (! $this->isWithinBusinessHours()) {
            return ['ok' => false, 'reason' => 'Fora da janela comercial (seg–sex '.$this->settings->businessHoursStart().'–'.$this->settings->businessHoursEnd().').'];
        }

        if (! $instance->isOperable()) {
            return ['ok' => false, 'reason' => 'Instância '.$instance->name.' não está operável ('.$instance->status->label().').'];
        }

        if ($instance->remainingColdQuota() <= 0) {
            return ['ok' => false, 'reason' => 'Cota diária de disparos frios esgotada ('.$instance->cold_sent_today.'/'.$instance->effectiveColdLimit().').'];
        }

        if ((int) $instance->total_sent_today >= (int) $instance->daily_total_limit) {
            return ['ok' => false, 'reason' => 'Cota total diária da instância esgotada.'];
        }

        if ($respectDelay && $instance->last_outreach_at) {
            $elapsed = $instance->last_outreach_at->diffInSeconds($this->now());
            $minDelay = (int) $instance->min_delay_seconds;
            if ($elapsed < $minDelay) {
                return ['ok' => false, 'reason' => 'Aguardando intervalo humano (faltam '.($minDelay - $elapsed).'s).'];
            }
        }

        return ['ok' => true, 'reason' => null];
    }

    public function secondsUntilNextSlot(WhatsappInstance $instance): int
    {
        if (! $instance->last_outreach_at) {
            return 0;
        }

        $min = (int) $instance->min_delay_seconds;
        $elapsed = $instance->last_outreach_at->diffInSeconds($this->now());

        return max(0, $min - $elapsed);
    }

    public function jitterDelay(WhatsappInstance $instance): int
    {
        $min = max(1, (int) $instance->min_delay_seconds);
        $max = max($min, (int) $instance->max_delay_seconds);

        return random_int($min, $max);
    }

    public function markFailure(WhatsappInstance $instance, ?\Throwable $e = null): void
    {
        $instance->increment('consecutive_failures');
        $instance->refresh();

        $threshold = (int) config('garimpo.outreach.circuit_breaker_failures', 3);

        if ($e instanceof EvolutionAuthException || $instance->consecutive_failures >= $threshold) {
            $instance->status = InstanceStatus::PausedAlert;
            $instance->save();

            Log::error('Circuit breaker: instância pausada', [
                'instance' => $instance->instance_key,
                'failures' => $instance->consecutive_failures,
                'error' => $e?->getMessage(),
            ]);
        }
    }

    public function markSuccess(WhatsappInstance $instance): void
    {
        $instance->consecutive_failures = 0;
        $instance->save();
    }
}
