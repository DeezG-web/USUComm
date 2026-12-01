<?php

namespace App\Providers;

use App\Models\SystemSetting;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $appName = SystemSetting::getValue('app_name');
        if ($appName) {
            config(['app.name' => $appName]);
        }

        $language = SystemSetting::getValue('language');
        if (in_array($language, ['id', 'en'], true)) {
            app()->setLocale($language);
            config(['app.locale' => $language]);
        }

        $timezone = SystemSetting::getValue('timezone');
        if ($timezone && in_array($timezone, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }

        $sessionLifetime = SystemSetting::getValue('session_lifetime');
        if (is_numeric($sessionLifetime) && (int) $sessionLifetime >= 5) {
            config(['session.lifetime' => (int) $sessionLifetime]);
        }
    }
}
