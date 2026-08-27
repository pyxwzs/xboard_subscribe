<?php

use App\Support\Setting;

if (!function_exists('admin_setting')) {
    /**
     * Read-only settings accessor (no write to main DB).
     */
    function admin_setting($key = null, $default = null)
    {
        $setting = app(Setting::class);

        if ($key === null) {
            return $setting->toArray();
        }

        if (is_array($key)) {
            // Intentionally no-op: subscribe-service must never write settings.
            return '';
        }

        return $setting->get($key) ?? $default;
    }
}

if (!function_exists('admin_settings_batch')) {
    function admin_settings_batch(array $keys): array
    {
        return app(Setting::class)->getBatch($keys);
    }
}

if (!function_exists('subscribe_service_path')) {
    /**
     * Subscribe disguise path — only from v2_settings.subscribe_path.
     * No env / "s" fallback. Empty string if missing.
     */
    function subscribe_service_path(): string
    {
        $path = admin_setting('subscribe_path');
        if ($path === null || $path === '') {
            return '';
        }

        return trim((string) $path, '/');
    }
}
