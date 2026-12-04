<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverts EcotoxCounterSetupSeeder. Deletes exactly the database_entities rows code='ecotox.pnec'
 * and code='ecotox.pnec3' and the statistics rows key='ecotox.totals'. Before deleting it checks
 * that no row of files, display_sections (ON DELETE CASCADE would silently remove sections),
 * data_collection_file_uploads, data_collection_templates, templates, statistics or
 * database_entities (parent_id) points at the two rows, and stops without a change if one does.
 * It does not touch the counts of 'ecotox' and 'ecotox.ecotox'; the nightly recount rewrites
 * them, and writes ecotox.totals again after deploy. Runs in one transaction.
 *
 * Not listed in DatabaseSeeder. Run by hand only:
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCounterSetupRestoreSeeder' --force
 */
class EcotoxCounterSetupRestoreSeeder extends Seeder
{
    private const REFERENCING_TABLES = [
        'files',
        'display_sections',
        'data_collection_file_uploads',
        'data_collection_templates',
        'templates',
        'statistics',
    ];

    public function run(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }

        DB::transaction(function (): void {
            $ids = DB::table('database_entities')
                ->whereIn('code', ['ecotox.pnec', 'ecotox.pnec3'])
                ->pluck('id')
                ->all();
            $hasTotals = DB::table('statistics')->where('key', 'ecotox.totals')->exists();

            if ($ids === [] && ! $hasTotals) {
                $this->command?->info('Nothing to restore. Nothing was changed.');

                return;
            }

            if ($ids !== []) {
                foreach (self::REFERENCING_TABLES as $table) {
                    $count = DB::table($table)->whereIn('database_entity_id', $ids)->count();

                    if ($count > 0) {
                        throw new RuntimeException("Table {$table} has {$count} row(s) pointing at the Ecotox counter rows. Nothing was changed.");
                    }
                }

                $children = DB::table('database_entities')->whereIn('parent_id', $ids)->count();

                if ($children > 0) {
                    throw new RuntimeException("Table database_entities has {$children} row(s) with parent_id pointing at the Ecotox counter rows. Nothing was changed.");
                }
            }

            $entities = DB::table('database_entities')->whereIn('id', $ids)->delete();
            $statistics = DB::table('statistics')->where('key', 'ecotox.totals')->delete();

            $this->command?->info("Deleted {$entities} database_entities row(s) 'ecotox.pnec'/'ecotox.pnec3' and {$statistics} statistics row(s) 'ecotox.totals'.");
        });

        $this->command?->info('Ecotox counter setup restore seeder completed.');
    }
}
