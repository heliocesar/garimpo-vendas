<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class City extends Model
{
    protected $fillable = [
        'state_id',
        'ibge_code',
        'name',
        'population',
        'ddd',
        'is_capital',
    ];

    protected function casts(): array
    {
        return [
            'population' => 'integer',
            'is_capital' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function campaignCities(): HasMany
    {
        return $this->hasMany(CampaignCity::class);
    }

    public function scopeLarge(Builder $query, int $minPopulation = 250000): Builder
    {
        return $query->where(function (Builder $builder) use ($minPopulation) {
            $builder->where('is_capital', true)
                ->orWhere('population', '>=', $minPopulation);
        });
    }

    public function needsDistrictSplit(int $threshold = 250000): bool
    {
        return $this->is_capital || (int) $this->population >= $threshold;
    }

    public function label(): string
    {
        return $this->name.' / '.($this->state?->uf ?? '');
    }
}
