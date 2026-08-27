<?php

namespace App\Services\Plugin;

/**
 * No-op hook manager — subscribe-service does not load main-app plugins.
 */
class HookManager
{
    public static function call(string $hook, mixed $payload = null): void
    {
    }

    public static function filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        return $value;
    }

    public static function register(string $hook, callable $callback, int $priority = 20): void
    {
    }

    public static function registerFilter(string $hook, callable $callback, int $priority = 20): void
    {
    }

    public static function remove(string $hook, ?callable $callback = null): void
    {
    }

    public static function hasHook(string $hook): bool
    {
        return false;
    }

    public static function reset(): void
    {
    }

    public static function intercept(mixed $response): never
    {
        throw new InterceptResponseException($response);
    }
}
