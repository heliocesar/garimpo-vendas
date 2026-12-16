<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'global_outreach_paused' => 'false',
            'business_hours_start' => '08:30',
            'business_hours_end' => '17:45',
            'timezone' => 'America/Cuiaba',
            'openai_api_key' => env('OPENAI_API_KEY', ''),
            'openai_model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'ai_fallback_provider' => env('AI_FALLBACK_PROVIDER', 'groq'),
            'ai_fallback_base_url' => env('AI_FALLBACK_BASE_URL', 'https://api.groq.com/openai/v1'),
            'ai_fallback_api_key' => env('AI_FALLBACK_API_KEY', ''),
            'ai_fallback_model' => env('AI_FALLBACK_MODEL', 'openai/gpt-oss-20b'),
            'serper_api_key' => env('SERPER_API_KEY', ''),
            'google_places_api_key' => env('GOOGLE_PLACES_API_KEY', ''),
            'lead_scraper_provider' => env('LEAD_SCRAPER_PROVIDER', 'serper'),
            'evolution_api_url' => env('EVOLUTION_API_URL', 'http://evolution:8080'),
            'evolution_api_key' => env('EVOLUTION_API_KEY', ''),
            'evolution_webhook_secret' => env('EVOLUTION_WEBHOOK_SECRET', ''),
            'manager_whatsapp' => env('MANAGER_WHATSAPP', ''),
            'telegram_bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
            'telegram_chat_id' => env('TELEGRAM_CHAT_ID', ''),
            'ai_debounce_seconds' => '12',
            'company_name' => env('COMPANY_NAME', 'HC Tecnologia'),
            'company_short_name' => env('COMPANY_SHORT_NAME', 'HC'),
            'product_name' => env('PRODUCT_NAME', 'Garimpo'),
            'sender_name' => env('SENDER_NAME', 'Consultor'),
            'serper_daily_search_limit' => (string) env('SERPER_DAILY_SEARCH_LIMIT', 40),
            'lead_stock_days' => (string) env('LEAD_STOCK_DAYS', 5),
        ];

        foreach ($settings as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }
    }
}
