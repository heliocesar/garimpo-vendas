<?php

namespace Tests\Unit;

use App\Enums\ScraperFilterMode;
use App\Models\Campaign;
use App\Services\BrazilGeoService;
use App\Services\BrazilianPhoneNormalizer;
use App\Services\EvolutionApiService;
use App\Services\LeadScoringService;
use App\Services\LeadScraperService;
use App\Services\LeadTopUpService;
use App\Services\ScrapeBudgetService;
use App\Services\SettingService;
use Tests\TestCase;

class WebsiteFilterTest extends TestCase
{
    public function test_allows_empty_and_social_rejects_own_domain(): void
    {
        $scraper = $this->scraper();

        $this->assertTrue($scraper->isAllowedWithoutOwnSite(null));
        $this->assertTrue($scraper->isAllowedWithoutOwnSite('https://instagram.com/studio'));
        $this->assertTrue($scraper->isAllowedWithoutOwnSite('linktr.ee/foo'));
        $this->assertTrue($scraper->isAllowedWithoutOwnSite('https://studio.canva.site/lp'));
        $this->assertTrue($scraper->isAllowedWithoutOwnSite('https://foo.wixsite.com/clinic'));
        $this->assertFalse($scraper->isAllowedWithoutOwnSite('https://minhaclinica.com.br'));
    }

    public function test_no_website_mode_keeps_current_filter(): void
    {
        $scraper = $this->scraper();
        $campaign = $this->campaign(ScraperFilterMode::NoWebsite);

        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => null]));
        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => 'https://instagram.com/x']));
        $this->assertFalse($scraper->passesScraperFilter($campaign, ['website' => 'https://minhaclinica.com.br']));
    }

    public function test_all_businesses_accepts_own_domain(): void
    {
        $scraper = $this->scraper();
        $campaign = $this->campaign(ScraperFilterMode::AllBusinesses);

        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => 'https://minhaclinica.com.br']));
        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => null]));
    }

    public function test_low_reviews_accepts_few_reviews_or_low_rating(): void
    {
        $scraper = $this->scraper();
        $campaign = $this->campaign(ScraperFilterMode::LowReviews);

        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => 'https://foo.com', 'reviews' => 8, 'rating' => 4.9]));
        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => 'https://foo.com', 'reviews' => 80, 'rating' => 3.8]));
        $this->assertFalse($scraper->passesScraperFilter($campaign, ['website' => 'https://foo.com', 'reviews' => 40, 'rating' => 4.5]));
    }

    public function test_no_booking_link_rejects_known_platforms(): void
    {
        $scraper = $this->scraper();
        $campaign = $this->campaign(ScraperFilterMode::NoBookingLink);

        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => null]));
        $this->assertTrue($scraper->passesScraperFilter($campaign, ['website' => 'https://minhaclinica.com.br']));
        $this->assertFalse($scraper->passesScraperFilter($campaign, ['website' => 'https://www.ifood.com.br/delivery/cuiaba/foo']));
        $this->assertFalse($scraper->passesScraperFilter($campaign, ['website' => 'https://www.doctoralia.com.br/medico/x']));
        $this->assertFalse($scraper->passesScraperFilter($campaign, ['website' => 'https://trinks.com/salao']));
    }

    private function scraper(): LeadScraperService
    {
        return new LeadScraperService(
            $this->createMock(SettingService::class),
            new BrazilianPhoneNormalizer,
            $this->createMock(BrazilGeoService::class),
            $this->createMock(EvolutionApiService::class),
            $this->createMock(ScrapeBudgetService::class),
            $this->createMock(LeadTopUpService::class),
            new LeadScoringService,
        );
    }

    private function campaign(ScraperFilterMode $mode): Campaign
    {
        return new Campaign(['scraper_filter_mode' => $mode]);
    }
}
