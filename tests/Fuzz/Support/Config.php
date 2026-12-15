<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Dotenv\Dotenv;

/**
 * All environment knobs of the fuzz run in one place.
 *
 * FUZZ_SEED, FUZZ_ITERATIONS (random iterations after the fixed sweep and pairwise schedule), FUZZ_ONLY (replay one
 * iteration number), FUZZ_BASE_URL, FUZZ_HOST, FUZZ_TIMEOUT (seconds), FUZZ_REF_TIMEOUT_MS, FUZZ_LOG_FILE,
 * FUZZ_BROAD (1 enables unanchored searches over the whole table), FUZZ_YEAR_MIN, FUZZ_META_RATE (percent),
 * FUZZ_AUTH_ITERATIONS, FUZZ_USER_EMAIL / FUZZ_USER_PASSWORD, FUZZ_ADMIN_EMAIL / FUZZ_ADMIN_PASSWORD,
 * FUZZ_PRUNE_FIXED (1 deletes regressions that no longer reproduce), FUZZ_DB_HOST / _PORT / _NAME / _USER / _PASSWORD.
 */
final class Config
{
    public const SLOW_SECONDS = 30.0;

    public const MAX_PAGE = 500;

    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function env(string $key, string $default = ''): string
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : $value;
    }

    public static function int(string $key, int $default): int
    {
        return (int) self::env($key, (string) $default);
    }

    public static function seed(): int
    {
        return self::int('FUZZ_SEED', 20261215);
    }

    public static function iterations(): int
    {
        return max(0, self::int('FUZZ_ITERATIONS', 300));
    }

    public static function authIterations(): int
    {
        return max(0, self::int('FUZZ_AUTH_ITERATIONS', 60));
    }

    public static function only(): ?int
    {
        $only = self::env('FUZZ_ONLY');

        return $only === '' ? null : (int) $only;
    }

    public static function baseUrl(): string
    {
        return rtrim(self::env('FUZZ_BASE_URL', 'http://127.0.0.1:8001'), '/');
    }

    public static function host(): string
    {
        return self::env('FUZZ_HOST', 'nds.mkassets.sk');
    }

    public static function timeout(): int
    {
        return max(35, self::int('FUZZ_TIMEOUT', 120));
    }

    public static function refTimeoutMs(): int
    {
        return self::int('FUZZ_REF_TIMEOUT_MS', 60000);
    }

    public static function logFile(): string
    {
        return self::env('FUZZ_LOG_FILE', self::root().'/storage/logs/laravel.log');
    }

    public static function broad(): bool
    {
        return self::env('FUZZ_BROAD') === '1';
    }

    public static function metaRate(): int
    {
        return min(100, max(0, self::int('FUZZ_META_RATE', 12)));
    }

    public static function pruneFixed(): bool
    {
        return self::env('FUZZ_PRUNE_FIXED') === '1';
    }

    public static function corpusDir(): string
    {
        return dirname(__DIR__).'/corpus/regressions';
    }

    /**
     * @return array<string, string>
     */
    public static function dotenv(): array
    {
        $file = self::root().'/.env';

        return is_file($file) ? Dotenv::parse((string) file_get_contents($file)) : [];
    }
}
