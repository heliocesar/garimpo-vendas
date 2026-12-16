<?php

namespace App\Providers;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Horizon::auth(function ($request) {
            return $request->user() !== null;
        });

        try {
            $tz = SystemSetting::getValue('timezone');
            if (is_string($tz) && $tz !== '') {
                config(['app.timezone' => $tz]);
                date_default_timezone_set($tz);
            }

            View::share('companyName', SystemSetting::getValue('company_name') ?: config('garimpo.brand.company_name', 'HC Tecnologia'));
            View::share('companyShortName', SystemSetting::getValue('company_short_name') ?: config('garimpo.brand.company_short_name', 'HC'));
            View::share('productName', SystemSetting::getValue('product_name') ?: config('garimpo.brand.product_name', 'Garimpo'));
        } catch (\Throwable) {
            View::share('companyName', config('garimpo.brand.company_name', 'HC Tecnologia'));
            View::share('companyShortName', config('garimpo.brand.company_short_name', 'HC'));
            View::share('productName', config('garimpo.brand.product_name', 'Garimpo'));
        }
    }
}
