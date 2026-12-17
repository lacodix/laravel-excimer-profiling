<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Support;

use Illuminate\Support\Facades\Cache;

final class ExcimerWindow
{
    private const CACHE_KEY = 'lacodix:laravel-excimer-profiling:windows';

    public static function normalizeAddress(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($address);

        return $packed === false ? null : bin2hex($packed);
    }

    public static function validPath(string $pattern): bool
    {
        return $pattern !== '/*' && preg_match('~\A/[^*?#\x00-\x20\x7f]*\*?\z~', $pattern) === 1;
    }

    public static function update(?string $address, ?string $pattern, ?string $run, int $minutes): bool
    {
        // Serialize read-modify-write updates so concurrent commands preserve other scopes.
        return Cache::lock(self::CACHE_KEY . ':lock', 10)->block(3, static function () use ($address, $pattern, $run, $minutes): bool {
            $windows = self::active();
            $scope = $address . '|' . $pattern;
            unset($windows[$scope]);

            if ($run !== null) {
                $windows[$scope] = [
                    'address' => $address,
                    'pattern' => $pattern,
                    'run' => $run,
                    'expires' => now()->addMinutes($minutes)->getTimestamp(),
                ];
            }

            if ($windows === []) {
                return Cache::forget(self::CACHE_KEY) || ! Cache::has(self::CACHE_KEY);
            }

            return Cache::put(self::CACHE_KEY, $windows, now()->setTimestamp(max(array_column($windows, 'expires'))));
        });
    }

    public static function matchingRun(string $address, string $path): ?string
    {
        $windows = self::active();
        if ($windows === []) {
            return null;
        }

        $address = self::normalizeAddress($address);
        foreach (array_reverse($windows) as $window) {
            if ($window['address'] !== null && $window['address'] !== $address) {
                continue;
            }

            $pattern = $window['pattern'];
            if ($pattern === null || self::matchesPath($pattern, $path)) {
                return $window['run'];
            }
        }

        return null;
    }

    private static function matchesPath(string $pattern, string $path): bool
    {
        return str_ends_with($pattern, '*') ? str_starts_with($path, substr($pattern, 0, -1)) : $path === $pattern;
    }

    /** @return array<string, array{address: ?string, pattern: ?string, run: string, expires: int}> */
    private static function active(): array
    {
        /** @var array<string, array{address: ?string, pattern: ?string, run: string, expires: int}> $windows */
        $windows = Cache::get(self::CACHE_KEY, []);
        if ($windows === []) {
            return [];
        }

        $timestamp = now()->getTimestamp();

        return array_filter($windows, static fn (array $window): bool => $window['expires'] > $timestamp);
    }
}
