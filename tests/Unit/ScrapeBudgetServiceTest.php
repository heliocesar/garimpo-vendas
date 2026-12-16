<?php

namespace Tests\Unit;

use App\Services\ScrapeBudgetService;
use App\Services\SettingService;
use Tests\TestCase;

class ScrapeBudgetServiceTest extends TestCase
{
    public function test_stops_consuming_when_daily_limit_is_reached(): void
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('serperDailySearchLimit')->willReturn(3);
        $settings->method('timezone')->willReturn('America/Cuiaba');

        $budget = new ScrapeBudgetService($settings);
        cache()->forget($budget->counterKey());

        $this->assertSame(3, $budget->remainingSearches());
        $this->assertTrue($budget->consumeSearch());
        $this->assertTrue($budget->consumeSearch());
        $this->assertTrue($budget->consumeSearch());
        $this->assertFalse($budget->consumeSearch());
        $this->assertSame(0, $budget->remainingSearches());
        $this->assertSame(3, $budget->searchesUsedToday());
    }
}
