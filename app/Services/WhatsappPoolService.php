<?php

namespace App\Services;

use App\Enums\InstanceStatus;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class WhatsappPoolService
{
    public function __construct(
        private readonly WhatsappGuardService $guard,
    ) {}

    /**
     * Atomically claims an instance that can fire a cold outreach now (quota + delay).
     */
    public function claimAvailableInstance(): ?WhatsappInstance
    {
        $lock = Cache::lock('garimpo:pool:claim', 8);

        return $lock->block(6, function () {
            $instances = WhatsappInstance::query()
                ->whereIn('status', [InstanceStatus::Active, InstanceStatus::WarmingUp])
                ->orderByRaw('last_outreach_at IS NULL DESC')
                ->orderBy('last_outreach_at')
                ->get();

            foreach ($instances as $instance) {
                if (Lead::query()->where('whatsapp_instance_id', $instance->id)->where('status', LeadStatus::QueuedOutreach)->exists()) {
                    continue;
                }

                $check = $this->guard->canSendCold($instance, respectDelay: false);
                if (! $check['ok']) {
                    continue;
                }

                if ($this->guard->secondsUntilNextSlot($instance) > 90 && $instance->last_outreach_at) {
                    continue;
                }

                return $instance;
            }

            return null;
        });
    }

    /**
     * @return array{ok: bool, reason?: string, instance?: WhatsappInstance}
     */
    public function reserveColdSlot(WhatsappInstance $instance): array
    {
        $lockKey = 'garimpo:instance:'.$instance->id.':cold';

        return Cache::lock($lockKey, 12)->block(8, function () use ($instance) {
            return DB::transaction(function () use ($instance) {
                /** @var WhatsappInstance $locked */
                $locked = WhatsappInstance::query()->lockForUpdate()->findOrFail($instance->id);
                $check = $this->guard->canSendCold($locked, respectDelay: true);

                if (! $check['ok']) {
                    return $check;
                }

                $locked->cold_sent_today = (int) $locked->cold_sent_today + 1;
                $locked->total_sent_today = (int) $locked->total_sent_today + 1;
                $locked->last_outreach_at = $this->guard->now();
                $locked->save();

                Redis::setex('garimpo:instance:'.$locked->id.':last_outreach', 86400, now()->timestamp);

                return ['ok' => true, 'instance' => $locked];
            });
        });
    }

    public function rollbackColdSlot(WhatsappInstance $instance): void
    {
        Cache::lock('garimpo:instance:'.$instance->id.':cold', 8)->block(5, function () use ($instance) {
            DB::transaction(function () use ($instance) {
                $locked = WhatsappInstance::query()->lockForUpdate()->find($instance->id);
                if (! $locked) {
                    return;
                }
                $locked->cold_sent_today = max(0, (int) $locked->cold_sent_today - 1);
                $locked->total_sent_today = max(0, (int) $locked->total_sent_today - 1);
                $locked->save();
            });
        });
    }

    public function resetDailyCounters(): int
    {
        $updated = 0;

        WhatsappInstance::query()->chunkById(50, function ($instances) use (&$updated) {
            foreach ($instances as $instance) {
                $instance->cold_sent_today = 0;
                $instance->total_sent_today = 0;
                if ($instance->is_warming_up) {
                    $instance->warmup_day = min(60, (int) $instance->warmup_day + 1);
                    if ($instance->warmup_day >= 15) {
                        $instance->is_warming_up = false;
                        if ($instance->status === InstanceStatus::WarmingUp) {
                            $instance->status = InstanceStatus::Active;
                        }
                    }
                }
                $instance->save();
                $updated++;
            }
        });

        return $updated;
    }
}
