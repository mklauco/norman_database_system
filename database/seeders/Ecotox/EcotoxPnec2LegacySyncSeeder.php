<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

/**
 * Copies legacy MariaDB `ecotox.ecotox_pnec2` into PostgreSQL `ecotox_pnec2`, exactly like
 * EcotoxPnec3LegacySyncSeeder does for `ecotox_pnec3` (same columns, same rules, same log).
 * `ecotox_pnec2` has no substance distinct table, so nothing is refreshed afterwards.
 * EcotoxPnec2LegacySyncRestoreSeeder reverses a run.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxPnec2LegacySyncSeeder' --force
 */
class EcotoxPnec2LegacySyncSeeder extends EcotoxPnec3LegacySyncSeeder
{
    protected const TABLE = 'ecotox_pnec2';

    protected const LEGACY_TABLE = 'ecotox.ecotox_pnec2';

    protected function refreshSubstanceDistinct(): ?string
    {
        return null;
    }
}
