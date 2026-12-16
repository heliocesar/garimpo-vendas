<?php

namespace App\Services;

use App\Enums\CampaignCityStatus;
use App\Enums\LeadStatus;
use App\Enums\ScraperFilterMode;
use App\Models\Campaign;
use App\Models\CampaignCity;
use App\Models\City;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LeadScraperService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly BrazilianPhoneNormalizer $phones,
        private readonly BrazilGeoService $geo,
        private readonly EvolutionApiService $evolution,
        private readonly ScrapeBudgetService $budget,
        private readonly LeadTopUpService $topUp,
        private readonly LeadScoringService $scoring,
    ) {}

    /**
     * @return array{found: int, saved: int, discarded: int}
     */
    public function scrapeCity(Campaign $campaign, City $city): array
    {
        $empty = ['found' => 0, 'saved' => 0, 'discarded' => 0];

        if (! $this->topUp->cityIsInScope($campaign, $city)) {
            Log::info('Garimpo ignorou cidade fora do escopo', [
                'campaign' => $campaign->id,
                'city' => $city->id,
            ]);

            return $empty;
        }

        $pivot = CampaignCity::query()->firstOrCreate(
            ['campaign_id' => $campaign->id, 'city_id' => $city->id],
            ['status' => CampaignCityStatus::Pending],
        );

        if ($pivot->status === CampaignCityStatus::Completed) {
            return $empty;
        }

        if ($this->budget->remainingSearches() <= 0) {
            $pivot->status = CampaignCityStatus::Pending;
            $pivot->save();

            return $empty;
        }

        $pivot->status = CampaignCityStatus::Scraping;
        $pivot->save();

        $found = 0;
        $saved = 0;
        $discarded = 0;
        $searches = 0;

        foreach ($this->geo->searchDistricts($city) as $district) {
            if ($this->budget->remainingSearches() <= 0) {
                break;
            }

            $query = trim($campaign->niche.' em '.($district !== '' ? $district.' ' : '').$city->name.' '.$city->state->uf);
            $places = $this->searchPlaces($query);
            $searches++;

            foreach ($places as $place) {
                $found++;
                $result = $this->ingestPlace($campaign, $city, $place, $district);
                if ($result === 'saved') {
                    $saved++;
                } else {
                    $discarded++;
                }
            }

            usleep(250_000);
        }

        if ($searches === 0) {
            $pivot->status = CampaignCityStatus::Pending;
            $pivot->save();

            return compact('found', 'saved', 'discarded');
        }

        $pivot->status = CampaignCityStatus::Completed;
        $pivot->leads_found = $saved;
        $pivot->scraped_at = now();
        $pivot->save();

        return compact('found', 'saved', 'discarded');
    }

    /**
     * @param  array<string, mixed>  $place
     */
    public function ingestPlace(Campaign $campaign, City $city, array $place, string $district = ''): string
    {
        $website = $place['website'] ?? null;
        if (! $this->passesScraperFilter($campaign, $place)) {
            return $campaign->scraperFilterMode() === ScraperFilterMode::NoWebsite
                ? 'has_site'
                : 'filtered';
        }

        $phoneRaw = $place['phone'] ?? null;
        $e164 = $this->phones->normalize($phoneRaw, $city->ddd);
        if (! $e164) {
            return 'invalid_phone';
        }

        $placeId = (string) ($place['place_id'] ?? ('hash-'.sha1(($place['title'] ?? '').$e164)));

        if (Lead::query()->where('place_id', $placeId)->orWhere('phone_e164', $e164)->exists()) {
            return 'duplicate';
        }

        $opportunity = $this->scoring->classifyWebsite(is_string($website) ? $website : null);
        $reviews = (int) ($place['reviews'] ?? 0);
        $rating = isset($place['rating']) ? (float) $place['rating'] : null;

        $lead = Lead::query()->create([
            'campaign_id' => $campaign->id,
            'city_id' => $city->id,
            'place_id' => $placeId,
            'business_name' => Str::limit((string) ($place['title'] ?? 'Empresa sem nome'), 190, ''),
            'phone_raw' => $phoneRaw,
            'phone_e164' => $e164,
            'has_whatsapp' => false,
            'original_website' => is_string($website) ? Str::limit($website, 250, '') : null,
            'address' => $place['address'] ?? null,
            'neighborhood' => ($place['neighborhood'] ?? null) ?: ($district !== '' ? $district : null),
            'rating' => $rating,
            'reviews_count' => $reviews,
            'opportunity_type' => $opportunity,
            'priority_score' => $this->scoring->score($rating, $reviews, $opportunity),
            'status' => LeadStatus::Scraped,
            'raw_data' => $place,
        ]);

        $this->validateWhatsapp($lead);

        return 'saved';
    }

    public function validateWhatsapp(Lead $lead): bool
    {
        $instance = WhatsappInstance::query()
            ->where('instance_key', config('garimpo.evolution.default_instance'))
            ->first()
            ?? WhatsappInstance::query()->orderBy('id')->first();

        if (! $instance) {
            return false;
        }

        try {
            $results = $this->evolution->checkWhatsappNumbers($instance->instance_key, [$lead->phone_e164]);
            $exists = false;
            foreach ($results as $row) {
                $jid = (string) (data_get($row, 'jid') ?? data_get($row, 'number') ?? '');
                $exists = (bool) (data_get($row, 'exists') ?? data_get($row, 'hasWhatsapp') ?? false);
                if ($exists && str_contains($jid, '@')) {
                    $number = explode('@', $jid)[0];
                    if (preg_match('/^55\d{10,11}$/', $number)) {
                        $lead->phone_e164 = $number;
                    }
                }
            }

            $lead->has_whatsapp = $exists;
            $lead->status = $exists ? LeadStatus::WhatsappValid : LeadStatus::InvalidPhone;
            $lead->save();

            return $exists;
        } catch (\Throwable $e) {
            Log::warning('Validação WhatsApp falhou para lead '.$lead->id.': '.$e->getMessage());

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $place
     */
    public function passesScraperFilter(Campaign $campaign, array $place): bool
    {
        $website = isset($place['website']) && is_string($place['website']) ? $place['website'] : null;

        return match ($campaign->scraperFilterMode()) {
            ScraperFilterMode::NoWebsite => $this->isAllowedWithoutOwnSite($website),
            ScraperFilterMode::AllBusinesses => true,
            ScraperFilterMode::LowReviews => $this->isLowReviewsPlace($place),
            ScraperFilterMode::NoBookingLink => $this->hasNoBookingLink($website),
        };
    }

    public function isAllowedWithoutOwnSite(?string $website): bool
    {
        if ($website === null || trim($website) === '') {
            return true;
        }

        $host = strtolower((string) parse_url($this->normalizeUrl($website), PHP_URL_HOST));
        if ($host === '') {
            return true;
        }

        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $allowed = array_map(fn ($h) => preg_replace('/^www\./', '', strtolower($h)), config('garimpo.scraper.social_hosts', []));

        foreach ($allowed as $social) {
            if ($host === $social || str_ends_with($host, '.'.$social)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $place
     */
    public function isLowReviewsPlace(array $place): bool
    {
        $reviews = (int) ($place['reviews'] ?? $place['reviews_count'] ?? 0);
        $rating = isset($place['rating']) && $place['rating'] !== null && $place['rating'] !== ''
            ? (float) $place['rating']
            : null;

        if ($reviews < 15) {
            return true;
        }

        return $rating !== null && $rating < 4.2;
    }

    public function hasNoBookingLink(?string $website): bool
    {
        if ($website === null || trim($website) === '') {
            return true;
        }

        $haystack = strtolower($this->normalizeUrl($website));

        foreach ($this->bookingMarkers() as $marker) {
            if ($marker !== '' && str_contains($haystack, $marker)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function bookingMarkers(): array
    {
        $markers = config('garimpo.scraper.booking_markers', [
            'ifood',
            'trinks',
            'gendo',
            'books',
            'doctoralia',
            'doctoralia.com.br',
            'appanota',
        ]);

        return array_values(array_filter(array_map(
            fn ($marker) => strtolower(trim((string) $marker)),
            is_array($markers) ? $markers : [],
        )));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchPlaces(string $query): array
    {
        $provider = $this->settings->scraperProvider();

        try {
            if ($provider === 'google' && $this->settings->googlePlacesKey()) {
                return $this->searchGooglePlaces($query);
            }

            if ($this->settings->serperKey()) {
                return $this->searchSerper($query);
            }

            if ($this->settings->googlePlacesKey()) {
                return $this->searchGooglePlaces($query);
            }
        } catch (\Throwable $e) {
            Log::error('Scraper falhou', ['query' => $query, 'error' => $e->getMessage()]);

            if ($provider !== 'google' && $this->settings->googlePlacesKey()) {
                try {
                    return $this->searchGooglePlaces($query);
                } catch (\Throwable $fallback) {
                    Log::error('Fallback Google Places falhou: '.$fallback->getMessage());
                }
            }
        }

        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchSerper(string $query): array
    {
        if (! $this->budget->consumeSearch()) {
            Log::info('Teto diário de buscas Serper atingido', ['query' => $query]);

            return [];
        }

        $response = Http::timeout(30)
            ->withHeaders([
                'X-API-KEY' => $this->settings->serperKey(),
                'Content-Type' => 'application/json',
            ])
            ->post('https://google.serper.dev/maps', [
                'q' => $query,
                'gl' => 'br',
                'hl' => 'pt-br',
            ]);

        $response->throw();

        $places = [];
        foreach ($response->json('places') ?? [] as $place) {
            $places[] = [
                'place_id' => $place['placeId'] ?? $place['cid'] ?? null,
                'title' => $place['title'] ?? null,
                'phone' => $place['phoneNumber'] ?? $place['phone'] ?? null,
                'website' => $place['website'] ?? null,
                'address' => $place['address'] ?? null,
                'neighborhood' => $this->extractNeighborhood($place['address'] ?? ''),
                'rating' => $place['rating'] ?? null,
                'reviews' => $place['ratingCount'] ?? $place['reviews'] ?? 0,
                'provider' => 'serper',
            ];
        }

        return $places;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchGooglePlaces(string $query): array
    {
        $response = Http::timeout(30)
            ->withHeaders([
                'X-Goog-Api-Key' => $this->settings->googlePlacesKey(),
                'X-Goog-FieldMask' => 'places.id,places.displayName,places.nationalPhoneNumber,places.internationalPhoneNumber,places.websiteUri,places.formattedAddress,places.rating,places.userRatingCount',
            ])
            ->post('https://places.googleapis.com/v1/places:searchText', [
                'textQuery' => $query,
                'languageCode' => 'pt-BR',
                'regionCode' => 'BR',
                'maxResultCount' => 20,
            ]);

        $response->throw();

        $places = [];
        foreach ($response->json('places') ?? [] as $place) {
            $places[] = [
                'place_id' => $place['id'] ?? null,
                'title' => data_get($place, 'displayName.text'),
                'phone' => $place['nationalPhoneNumber'] ?? $place['internationalPhoneNumber'] ?? null,
                'website' => $place['websiteUri'] ?? null,
                'address' => $place['formattedAddress'] ?? null,
                'neighborhood' => $this->extractNeighborhood($place['formattedAddress'] ?? ''),
                'rating' => $place['rating'] ?? null,
                'reviews' => $place['userRatingCount'] ?? 0,
                'provider' => 'google_places',
            ];
        }

        return $places;
    }

    private function extractNeighborhood(string $address): ?string
    {
        if ($address === '') {
            return null;
        }

        $parts = array_map('trim', explode(',', $address));

        return $parts[1] ?? $parts[0] ?? null;
    }

    private function normalizeUrl(string $url): string
    {
        if (! preg_match('#^https?://#i', $url)) {
            return 'https://'.$url;
        }

        return $url;
    }
}
