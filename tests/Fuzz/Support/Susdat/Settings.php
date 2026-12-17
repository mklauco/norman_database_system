<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Config;

/**
 * Constants and environment knobs that are specific to the SUSDAT search fuzz test.
 *
 * Everything generic (FUZZ_SEED, FUZZ_ONLY, FUZZ_BASE_URL, FUZZ_HOST, FUZZ_TIMEOUT, FUZZ_LOG_FILE, FUZZ_DB_*,
 * FUZZ_REF_TIMEOUT_MS) is read through Tests\Fuzz\Support\Config. Own knobs: FUZZ_EXTRA (number of extra random
 * cases after the fixed 24-case plan, default 40) and FUZZ_PRUNE_FIXED (1 deletes regressions that no longer
 * reproduce).
 */
final class Settings
{
    public const PATH_SEARCH = '/susdat/substances/search/search';

    public const PATH_FILTER = '/susdat/substances/search/filter';

    public const PATH_LIST = '/susdat/substances';

    public const PAGE_SIZE = 100;

    public const MAX_PAGE = 500;

    public const LIVEWIRE_COMPONENT = 'susdat.substance-search';

    public static function extra(): int
    {
        return max(0, Config::int('FUZZ_EXTRA', 40));
    }

    public static function pruneFixed(): bool
    {
        return Config::env('FUZZ_PRUNE_FIXED') === '1';
    }

    public static function corpusDir(): string
    {
        return dirname(__DIR__, 2).'/corpus/susdat/regressions';
    }

    public static function filterUrl(): string
    {
        return Config::baseUrl().self::PATH_FILTER;
    }
}
