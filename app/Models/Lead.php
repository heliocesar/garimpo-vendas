<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\OpportunityType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Lead extends Model
{
    protected $fillable = [
        'campaign_id',
        'city_id',
        'whatsapp_instance_id',
        'place_id',
        'business_name',
        'phone_raw',
        'phone_e164',
        'contact_email',
        'has_whatsapp',
        'original_website',
        'address',
        'neighborhood',
        'rating',
        'reviews_count',
        'opportunity_type',
        'priority_score',
        'status',
        'ai_paused',
        'handoff_reason',
        'handoff_summary',
        'last_interaction_at',
        'demo_sent_at',
        'followup_sent_at',
        'interested_in_recurring',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'opportunity_type' => OpportunityType::class,
            'has_whatsapp' => 'boolean',
            'ai_paused' => 'boolean',
            'interested_in_recurring' => 'boolean',
            'rating' => 'decimal:2',
            'priority_score' => 'integer',
            'last_interaction_at' => 'datetime',
            'demo_sent_at' => 'datetime',
            'followup_sent_at' => 'datetime',
            'raw_data' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function whatsappInstance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(LeadMessage::class)->orderBy('created_at');
    }

    public function scopeReadyForOutreach(Builder $query): Builder
    {
        return $query->where('status', LeadStatus::WhatsappValid)
            ->where('has_whatsapp', true)
            ->orderByDesc('priority_score')
            ->orderBy('id');
    }

    public function scopeOrderByLastLeadReply(Builder $query): Builder
    {
        return $query
            ->withMax(
                ['messages as last_lead_reply_at' => fn ($messages) => $messages->where('direction', MessageDirection::Inbound)],
                'created_at',
            )
            ->orderByDesc('last_lead_reply_at')
            ->orderByDesc('id');
    }

    public function waMeUrl(): string
    {
        return 'https://wa.me/'.$this->phone_e164;
    }

    public function lastSeenLabel(): string
    {
        $at = $this->lastLeadReplyAt() ?? $this->last_interaction_at;

        if ($at === null) {
            return 'sem contato';
        }

        return $at->locale('pt_BR')->diffForHumans(short: true);
    }

    private function lastLeadReplyAt(): ?Carbon
    {
        $value = $this->getAttribute('last_lead_reply_at');

        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof Carbon ? $value : Carbon::parse($value);
    }
}
