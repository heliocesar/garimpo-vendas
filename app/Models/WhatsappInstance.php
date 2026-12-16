<?php

namespace App\Models;

use App\Enums\InstanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappInstance extends Model
{
    protected $fillable = [
        'name',
        'instance_key',
        'phone_number',
        'status',
        'daily_cold_limit',
        'daily_total_limit',
        'cold_sent_today',
        'total_sent_today',
        'warmup_day',
        'is_warming_up',
        'min_delay_seconds',
        'max_delay_seconds',
        'last_outreach_at',
        'consecutive_failures',
    ];

    protected function casts(): array
    {
        return [
            'status' => InstanceStatus::class,
            'is_warming_up' => 'boolean',
            'last_outreach_at' => 'datetime',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(LeadMessage::class);
    }

    public function effectiveColdLimit(): int
    {
        if (! $this->is_warming_up) {
            return (int) $this->daily_cold_limit;
        }

        $day = max(1, (int) $this->warmup_day);

        return match (true) {
            $day <= 3 => 5,
            $day <= 7 => 10,
            $day <= 14 => 15,
            default => (int) $this->daily_cold_limit,
        };
    }

    public function remainingColdQuota(): int
    {
        return max(0, $this->effectiveColdLimit() - (int) $this->cold_sent_today);
    }

    public function isOperable(): bool
    {
        return in_array($this->status, [InstanceStatus::Active, InstanceStatus::WarmingUp], true);
    }
}
