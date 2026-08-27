<?php

namespace App\Support;

use App\Models\Setting as SettingModel;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\Repository;

/**
 * Read-only settings from v2_settings (same table as main Xboard).
 * Uses file/array cache — never writes to DB.
 */
class Setting
{
    const CACHE_KEY = 'subscribe_service_admin_settings';

    private Repository $cache;
    private ?array $loadedSettings = null;

    public function __construct()
    {
        $this->cache = Cache::store(config('cache.default', 'file'));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->load();
        return Arr::get($this->loadedSettings, strtolower($key), $default);
    }

    public function set(string $key, mixed $value = null): bool
    {
        return false;
    }

    public function save(array $settings): bool
    {
        return false;
    }

    public function remove(string $key): bool
    {
        return false;
    }

    public function update(string $key, $value): bool
    {
        return false;
    }

    public function getBatch(array $keys): array
    {
        $this->load();
        $result = [];

        foreach ($keys as $index => $item) {
            $isNumericIndex = is_numeric($index);
            $key = strtolower($isNumericIndex ? $item : $index);
            $default = $isNumericIndex ? null : $item;
            $result[$item] = Arr::get($this->loadedSettings, $key, $default);
        }

        return $result;
    }

    public function toArray(): array
    {
        $this->load();
        return $this->loadedSettings ?? [];
    }

    private function load(): void
    {
        if ($this->loadedSettings !== null) {
            return;
        }

        try {
            $settings = $this->cache->remember(self::CACHE_KEY, 60, function (): array {
                return array_change_key_case(
                    SettingModel::pluck('value', 'name')->toArray(),
                    CASE_LOWER
                );
            });

            foreach ($settings as $key => $value) {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $settings[$key] = $decoded;
                    }
                }
            }

            $this->loadedSettings = $settings;
        } catch (\Throwable) {
            $this->loadedSettings = [];
        }
    }

    public function flush(): void
    {
        $this->cache->forget(self::CACHE_KEY);
        $this->loadedSettings = null;
    }
}
