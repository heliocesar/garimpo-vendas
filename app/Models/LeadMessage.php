<?php

namespace App\Models;

use App\Enums\MessageDirection;
use App\Enums\SenderType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadMessage extends Model
{
    protected $fillable = [
        'lead_id',
        'whatsapp_instance_id',
        'direction',
        'sender_type',
        'message_id',
        'content',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'sender_type' => SenderType::class,
            'metadata' => 'array',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function whatsappInstance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class);
    }
}
