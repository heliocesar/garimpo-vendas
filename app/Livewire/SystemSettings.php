<?php

namespace App\Livewire;

use App\Models\SystemSetting as Setting;
use App\Services\SettingService;
use App\Services\WhatsappGuardService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Configurações')]
class SystemSettings extends Component
{
    public string $openai_api_key = '';

    public string $openai_model = 'gpt-4o-mini';

    public string $ai_fallback_provider = 'groq';

    public string $ai_fallback_base_url = 'https://api.groq.com/openai/v1';

    public string $ai_fallback_api_key = '';

    public string $ai_fallback_model = 'openai/gpt-oss-20b';

    public string $serper_api_key = '';

    public string $google_places_api_key = '';

    public string $lead_scraper_provider = 'serper';

    public string $evolution_api_url = '';

    public string $evolution_api_key = '';

    public string $evolution_webhook_secret = '';

    public string $manager_whatsapp = '';

    public string $telegram_bot_token = '';

    public string $telegram_chat_id = '';

    public string $business_hours_start = '08:30';

    public string $business_hours_end = '17:45';

    public string $timezone = 'America/Cuiaba';

    public string $company_name = 'HC Tecnologia';

    public string $company_short_name = 'HC';

    public string $product_name = 'Garimpo';

    public string $sender_name = 'Consultor';

    public string $serper_daily_search_limit = '40';

    public string $lead_stock_days = '5';

    /** @var list<string> */
    private array $secretKeys = [
        'openai_api_key', 'ai_fallback_api_key', 'serper_api_key', 'google_places_api_key',
        'evolution_api_key', 'evolution_webhook_secret', 'telegram_bot_token',
    ];

    public function mount(): void
    {
        $keys = [
            'openai_model', 'ai_fallback_provider', 'ai_fallback_base_url', 'ai_fallback_model',
            'lead_scraper_provider', 'evolution_api_url',
            'manager_whatsapp', 'telegram_chat_id', 'business_hours_start', 'business_hours_end', 'timezone',
            'company_name', 'company_short_name', 'product_name', 'sender_name',
            'serper_daily_search_limit', 'lead_stock_days',
        ];

        foreach ($keys as $key) {
            $this->{$key} = (string) (Setting::getValue($key) ?? $this->{$key});
        }

        if ($this->ai_fallback_base_url === '' || $this->ai_fallback_model === '') {
            $this->applyFallbackPreset($this->ai_fallback_provider);
        }
    }

    public function updatedAiFallbackProvider(string $value): void
    {
        $this->applyFallbackPreset($value);
    }

    private function applyFallbackPreset(string $provider): void
    {
        $preset = config('garimpo.ai.fallback.presets.'.$provider);
        if (! is_array($preset) || $provider === 'custom') {
            return;
        }

        $this->ai_fallback_base_url = (string) ($preset['base_url'] ?? $this->ai_fallback_base_url);
        $this->ai_fallback_model = (string) ($preset['model'] ?? $this->ai_fallback_model);
    }

    public function save(WhatsappGuardService $guard): void
    {
        $this->validate([
            'business_hours_start' => 'required|date_format:H:i',
            'business_hours_end' => 'required|date_format:H:i',
            'openai_model' => 'required|string|max:80',
            'ai_fallback_provider' => 'required|in:groq,google,openrouter,custom',
            'ai_fallback_base_url' => 'nullable|string|max:255',
            'ai_fallback_model' => 'nullable|string|max:120',
            'timezone' => 'required|timezone',
            'company_name' => 'required|string|max:120',
            'company_short_name' => 'required|string|max:40',
            'product_name' => 'required|string|max:40',
            'sender_name' => 'required|string|max:60',
            'serper_daily_search_limit' => 'required|integer|min:5|max:200',
            'lead_stock_days' => 'required|integer|min:1|max:30',
        ]);

        foreach ([
            'openai_api_key', 'openai_model', 'ai_fallback_provider', 'ai_fallback_base_url',
            'ai_fallback_api_key', 'ai_fallback_model', 'serper_api_key', 'google_places_api_key',
            'lead_scraper_provider', 'evolution_api_url', 'evolution_api_key',
            'evolution_webhook_secret', 'manager_whatsapp', 'telegram_bot_token',
            'telegram_chat_id', 'business_hours_start', 'business_hours_end', 'timezone',
            'company_name', 'company_short_name', 'product_name', 'sender_name',
            'serper_daily_search_limit', 'lead_stock_days',
        ] as $key) {
            $value = $this->{$key};
            if (in_array($key, $this->secretKeys, true)
                && (trim((string) $value) === '' || strcasecmp((string) $value, 'password') === 0)) {
                continue;
            }

            Setting::setValue($key, $value);
        }

        session()->flash('status', 'Configurações salvas. Identidade e janela comercial atualizadas ('.$guard->now()->format('H:i').').');

        $this->redirect(route('settings'));
    }

    public function render()
    {
        $settings = app(SettingService::class);
        $secretStatus = [];

        foreach ($this->secretKeys as $key) {
            $secretStatus[$key] = $settings->secretConfigured($key);
        }

        return view('livewire.settings', [
            'openaiConfigured' => (bool) $settings->openaiKey(),
            'fallbackConfigured' => $settings->fallbackConfigured(),
            'hasChatProvider' => $settings->hasChatProvider(),
            'secretStatus' => $secretStatus,
            'fallbackPresets' => config('garimpo.ai.fallback.presets', []),
        ]);
    }
}
