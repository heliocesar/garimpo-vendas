<?php

namespace App\Services;

use App\Enums\OpportunityType;
use App\Models\Lead;

class LeadScoringService
{
    /**
     * @var list<string>
     */
    private const SOCIAL_MARKERS = [
        'instagram.com',
        'facebook.com',
        'fb.com',
        'linktr.ee',
        'lnk.bio',
        'wa.me',
        'api.whatsapp.com',
        'bio.site',
        'tiktok.com',
        'beacons.ai',
        'link.me',
    ];

    /**
     * @var list<string>
     */
    private const FREE_BUILDER_MARKERS = [
        'negocio.site',
        'wixsite.com',
        'wix.com',
        'blogspot.com',
        'wordpress.com',
        'canva.site',
        'business.site',
        'sites.google.com',
    ];

    public function classifyWebsite(?string $website): OpportunityType
    {
        $url = strtolower(trim((string) $website));

        if ($url === '') {
            return OpportunityType::NoWebsite;
        }

        foreach (self::SOCIAL_MARKERS as $marker) {
            if (str_contains($url, $marker)) {
                return OpportunityType::SocialOnly;
            }
        }

        foreach (self::FREE_BUILDER_MARKERS as $marker) {
            if (str_contains($url, $marker)) {
                return OpportunityType::FreeBuilder;
            }
        }

        if ($this->looksLikeOwnDomain($url)) {
            return OpportunityType::HasWebsite;
        }

        return OpportunityType::NoWebsite;
    }

    private function looksLikeOwnDomain(string $url): bool
    {
        $normalized = preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
        $host = strtolower((string) parse_url($normalized, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        if ($host === '') {
            return false;
        }

        $allowed = array_map(
            fn ($h) => preg_replace('/^www\./', '', strtolower((string) $h)),
            config('garimpo.scraper.social_hosts', []),
        );

        foreach ($allowed as $social) {
            if ($social === '') {
                continue;
            }

            if ($host === $social || str_ends_with($host, '.'.$social)) {
                return false;
            }
        }

        return true;
    }

    public function score(?float $rating, int $reviewsCount, OpportunityType $type): int
    {
        $points = (int) round(($rating ?? 0) * 20);

        if ($reviewsCount >= 50) {
            $points += 50;
        } elseif ($reviewsCount >= 15) {
            $points += 30;
        } elseif ($reviewsCount >= 5) {
            $points += 15;
        }

        if (in_array($type, [OpportunityType::SocialOnly, OpportunityType::FreeBuilder], true)) {
            $points += 10;
        }

        return max(0, $points);
    }

    public function refresh(Lead $lead): Lead
    {
        $type = $this->classifyWebsite($lead->original_website);
        $lead->opportunity_type = $type;
        $lead->priority_score = $this->score(
            $lead->rating !== null ? (float) $lead->rating : null,
            (int) $lead->reviews_count,
            $type,
        );

        return $lead;
    }
}
