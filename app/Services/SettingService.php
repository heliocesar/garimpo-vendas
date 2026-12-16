<?php

namespace App\Services;

use App\Models\SystemSetting;

class SettingService
{
    public function get(string $key, mixed $default = null): mixed
    {
        $value = SystemSetting::getValue($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return $value;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        return SystemSetting::boolean($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        SystemSetting::setValue($key, $value);
    }

    public function openaiKey(): ?string
    {
        $value = trim((string) ($this->get('openai_api_key') ?: ''));

        if ($this->isDummySecret($value)) {
            $value = trim((string) config('garimpo.ai.api_key', ''));
        }

        return $this->isDummySecret($value) ? null : $value;
    }

    public function openaiModel(): string
    {
        return (string) ($this->get('openai_model') ?: config('garimpo.ai.model'));
    }

    public function fallbackProvider(): string
    {
        $value = (string) ($this->get('ai_fallback_provider') ?: config('garimpo.ai.fallback.provider', 'groq'));

        return in_array($value, ['groq', 'google', 'openrouter', 'custom'], true) ? $value : 'groq';
    }

    public function fallbackBaseUrl(): string
    {
        return rtrim((string) ($this->get('ai_fallback_base_url') ?: config('garimpo.ai.fallback.base_url', '')), '/');
    }

    public function fallbackApiKey(): ?string
    {
        $value = trim((string) ($this->get('ai_fallback_api_key') ?: config('garimpo.ai.fallback.api_key', '')));

        return $this->isDummySecret($value) ? null : $value;
    }

    public function fallbackModel(): string
    {
        return (string) ($this->get('ai_fallback_model') ?: config('garimpo.ai.fallback.model', 'openai/gpt-oss-20b'));
    }

    public function fallbackConfigured(): bool
    {
        return $this->fallbackApiKey() !== null && $this->fallbackBaseUrl() !== '';
    }

    public function hasChatProvider(): bool
    {
        return $this->openaiKey() !== null || $this->fallbackConfigured();
    }

    public function serperKey(): ?string
    {
        $value = trim((string) ($this->get('serper_api_key') ?: config('garimpo.scraper.serper_key', '')));

        return $this->isDummySecret($value) ? null : $value;
    }

    public function secretConfigured(string $key): bool
    {
        $resolved = match ($key) {
            'openai_api_key' => $this->openaiKey(),
            'ai_fallback_api_key' => $this->fallbackApiKey(),
            'serper_api_key' => $this->serperKey(),
            'google_places_api_key' => $this->googlePlacesKey(),
            'evolution_api_key' => $this->evolutionKey(),
            'evolution_webhook_secret' => $this->webhookSecret(),
            'telegram_bot_token' => $this->telegramToken(),
            default => $this->get($key),
        };

        return ! $this->isDummySecret(is_string($resolved) ? $resolved : '');
    }

    public function googlePlacesKey(): ?string
    {
        return $this->get('google_places_api_key') ?: config('garimpo.scraper.google_places_key');
    }

    public function scraperProvider(): string
    {
        return (string) ($this->get('lead_scraper_provider') ?: config('garimpo.scraper.provider', 'serper'));
    }

    public function serperDailySearchLimit(): int
    {
        $value = (int) ($this->get('serper_daily_search_limit') ?: config('garimpo.scraper.daily_search_limit', 40));

        return max(5, min(200, $value));
    }

    public function leadStockDays(): int
    {
        $value = (int) ($this->get('lead_stock_days') ?: config('garimpo.scraper.stock_days', 5));

        return max(1, min(30, $value));
    }

    public function scraperMaxCitiesPerRun(): int
    {
        return max(1, min(20, (int) config('garimpo.scraper.max_cities_per_run', 6)));
    }

    public function expectedLeadsPerCity(): int
    {
        return max(1, (int) config('garimpo.scraper.expected_leads_per_city', 4));
    }

    public function evolutionUrl(): string
    {
        return rtrim((string) ($this->get('evolution_api_url') ?: config('garimpo.evolution.base_url')), '/');
    }

    public function evolutionKey(): string
    {
        return (string) ($this->get('evolution_api_key') ?: config('garimpo.evolution.api_key'));
    }

    public function webhookSecret(): string
    {
        return (string) ($this->get('evolution_webhook_secret') ?: config('garimpo.evolution.webhook_secret'));
    }

    public function managerWhatsapp(): ?string
    {
        return $this->get('manager_whatsapp') ?: config('garimpo.notifications.manager_whatsapp');
    }

    public function telegramToken(): ?string
    {
        return $this->get('telegram_bot_token') ?: config('garimpo.notifications.telegram_bot_token');
    }

    public function telegramChatId(): ?string
    {
        return $this->get('telegram_chat_id') ?: config('garimpo.notifications.telegram_chat_id');
    }

    public function businessHoursStart(): string
    {
        return (string) $this->get('business_hours_start', config('garimpo.business_hours.start', '08:30'));
    }

    public function businessHoursEnd(): string
    {
        return (string) $this->get('business_hours_end', config('garimpo.business_hours.end', '17:45'));
    }

    public function timezone(): string
    {
        return (string) $this->get('timezone', config('garimpo.timezone', 'America/Cuiaba'));
    }

    public function debounceSeconds(): int
    {
        return (int) $this->get('ai_debounce_seconds', config('garimpo.ai.debounce_seconds', 12));
    }

    public function companyName(): string
    {
        $value = trim((string) ($this->get('company_name') ?: config('garimpo.brand.company_name', '')));

        return $value !== '' ? $value : 'nossa equipe';
    }

    public function companyShortName(): string
    {
        $value = trim((string) ($this->get('company_short_name') ?: config('garimpo.brand.company_short_name', '')));

        return $value !== '' ? $value : 'nossa equipe';
    }

    public function productName(): string
    {
        return (string) ($this->get('product_name') ?: config('garimpo.brand.product_name', 'Garimpo'));
    }

    private function isDummySecret(?string $value): bool
    {
        $value = strtolower(trim((string) $value));

        return $value === '' || in_array($value, ['password', 'null', 'undefined', 'secret'], true);
    }

    public function senderName(): string
    {
        $value = trim((string) ($this->get('sender_name') ?: config('garimpo.brand.sender_name', '')));

        return $value !== '' ? $value : 'Consultor';
    }
}
