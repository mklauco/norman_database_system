<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

/**
 * Reverses a run of EcotoxPnec2LegacySyncSeeder from ecotox_legacy_sync_log, exactly like
 * EcotoxPnec3LegacySyncRestoreSeeder does for `ecotox_pnec3`. The run is ECOTOX_SYNC_RUN_ID
 * if set, else the latest run logged for ecotox_pnec2.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxPnec2LegacySyncRestoreSeeder' --force
 */
class EcotoxPnec2LegacySyncRestoreSeeder extends EcotoxPnec3LegacySyncRestoreSeeder
{
    protected const TABLE = 'ecotox_pnec2';

    protected function refreshSubstanceDistinct(): ?string
    {
        return null;
    }
}
