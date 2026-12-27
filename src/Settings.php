<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile;

use InvalidArgumentException;

/** @internal */
final class Settings
{
    public static function flag(string $key): bool
    {
        $value = config('turnstile.'.$key);
        if (! is_bool($value)) {
            throw new InvalidArgumentException("turnstile.$key must be a boolean.");
        }

        return $value;
    }

    public static function text(string $key): string
    {
        $value = config('turnstile.'.$key);
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("turnstile.$key must be a non-empty string.");
        }

        return $value;
    }

    public static function seconds(string $key): float
    {
        $value = config('turnstile.'.$key);
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0.001) {
            throw new InvalidArgumentException("turnstile.$key must be at least one millisecond in seconds.");
        }

        return (float) $value;
    }

    /**
     * @param  list<string>|null  $requested
     * @return list<string>|null
     */
    public static function hosts(?array $requested): ?array
    {
        $configured = config('turnstile.expected_hostnames');
        if (is_string($configured)) {
            $configured = array_map('trim', explode(',', $configured));
        }

        if (! is_array($configured) || ! array_is_list($configured) || $requested === []) {
            throw new InvalidArgumentException('Invalid Turnstile hostname list.');
        }

        $allowed = self::validateHosts($configured);
        if ($requested === null) {
            return $allowed ?: null;
        }

        $requested = self::validateHosts($requested);
        if ($allowed && array_diff($requested, $allowed)) {
            throw new InvalidArgumentException('Turnstile hostnames must be a subset of the configured list.');
        }

        return $requested;
    }

    /**
     * @param  list<mixed>  $hosts
     * @return list<string>
     */
    private static function validateHosts(array $hosts): array
    {
        $names = [];
        foreach ($hosts as $host) {
            if (! is_string($host) || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new InvalidArgumentException('Expected a Turnstile hostname without scheme, wildcard or port.');
            }
            $names[] = strtolower($host);
        }

        return $names;
    }
}
