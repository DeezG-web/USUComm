<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    public const CACHE_KEY = 'system_settings.all';

    public const DEFAULT_CATEGORIES = [
        'Harassment',
        'Inappropriate Profile',
        'Spam',
        'Impersonation',
        'Abusive Language',
        'Other',
    ];

    protected $fillable = ['key', 'value'];

    public static function allCached(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 300, function () {
                if (! Schema::hasTable('system_settings')) {
                    return [];
                }

                return self::query()->pluck('value', 'key')->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $settings = self::allCached();

        if (! array_key_exists($key, $settings) || $settings[$key] === null || $settings[$key] === '') {
            return $default;
        }

        return $settings[$key];
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $settings = self::allCached();

        if (! array_key_exists($key, $settings) || $settings[$key] === null || $settings[$key] === '') {
            return $default;
        }

        return in_array((string) $settings[$key], ['1', 'true', 'on', 'yes'], true);
    }

    public static function moderationCategories(): array
    {
        $raw = (string) self::getValue('moderation_categories', '');
        $parsed = array_values(array_filter(array_map('trim', explode(',', $raw))));

        return $parsed ?: self::DEFAULT_CATEGORIES;
    }

    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // Abaikan jika cache store belum siap
        }
    }
}
