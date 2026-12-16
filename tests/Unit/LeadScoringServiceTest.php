<?php

namespace Tests\Unit;

use App\Enums\OpportunityType;
use App\Services\LeadScoringService;
use Tests\TestCase;

class LeadScoringServiceTest extends TestCase
{
    public function test_classifies_website_types(): void
    {
        $scoring = new LeadScoringService;

        $this->assertSame(OpportunityType::NoWebsite, $scoring->classifyWebsite(null));
        $this->assertSame(OpportunityType::NoWebsite, $scoring->classifyWebsite(''));
        $this->assertSame(OpportunityType::SocialOnly, $scoring->classifyWebsite('https://instagram.com/clinica'));
        $this->assertSame(OpportunityType::SocialOnly, $scoring->classifyWebsite('https://linktr.ee/foo'));
        $this->assertSame(OpportunityType::FreeBuilder, $scoring->classifyWebsite('https://loja.canva.site/demo'));
        $this->assertSame(OpportunityType::FreeBuilder, $scoring->classifyWebsite('https://negocio.site/foo'));
        $this->assertSame(OpportunityType::FreeBuilder, $scoring->classifyWebsite('https://nome.wixsite.com/lp'));
        $this->assertSame(OpportunityType::HasWebsite, $scoring->classifyWebsite('https://minhaclinica.com.br'));
        $this->assertSame(OpportunityType::NoWebsite, $scoring->classifyWebsite('https://bit.ly/foo'));
    }

    public function test_priority_score_uses_rating_reviews_and_opportunity_bonus(): void
    {
        $scoring = new LeadScoringService;

        $this->assertSame(96, $scoring->score(4.8, 0, OpportunityType::NoWebsite));
        $this->assertSame(111, $scoring->score(4.8, 5, OpportunityType::NoWebsite));
        $this->assertSame(126, $scoring->score(4.8, 15, OpportunityType::NoWebsite));
        $this->assertSame(146, $scoring->score(4.8, 50, OpportunityType::NoWebsite));
        $this->assertSame(156, $scoring->score(4.8, 50, OpportunityType::SocialOnly));
        $this->assertSame(106, $scoring->score(4.8, 0, OpportunityType::FreeBuilder));
    }
}
