<?php

namespace App\Models;

use App\Enums\CampaignCityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignCity extends Model
{
    protected $fillable = [
        'campaign_id',
        'city_id',
        'status',
        'leads_found',
        'scraped_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignCityStatus::class,
            'scraped_at' => 'datetime',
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
}
