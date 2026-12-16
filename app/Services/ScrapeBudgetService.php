<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class ScrapeBudgetService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function dailySearchLimit(): int
    {
        return $this->settings->serperDailySearchLimit();
    }

    public function searchesUsedToday(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    public function remainingSearches(): int
    {
        return max(0, $this->dailySearchLimit() - $this->searchesUsedToday());
    }

    public function consumeSearch(): bool
    {
        if ($this->remainingSearches() <= 0) {
            return false;
        }

        Cache::add($this->counterKey(), 0, $this->ttlUntilEndOfDay());
        $used = (int) Cache::increment($this->counterKey());

        return $used <= $this->dailySearchLimit();
    }

    public function counterKey(): string
    {
        $day = Carbon::now($this->settings->timezone())->toDateString();

        return 'garimpo:serper:searches:'.$day;
    }

    private function ttlUntilEndOfDay(): Carbon
    {
        return Carbon::now($this->settings->timezone())->endOfDay();
    }
}
