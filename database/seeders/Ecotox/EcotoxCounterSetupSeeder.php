<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use App\Actions\Ecotox\GenerateEcotoxStatisticsAction;
use App\Actions\RefreshDatabaseEntityCountsAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Additive setup of the Ecotox counters. Touches only:
 * - database_entities: inserts the rows code='ecotox.pnec' (Lowest PNEC counter) and
 *   code='ecotox.pnec3' (PNEC records counter) if no row with that code exists, copying the
 *   display fields from the template row 'ecotox.ecotox' under the parent 'ecotox';
 * - the counts of the four Ecotox codes (ecotox, ecotox.ecotox, ecotox.pnec, ecotox.pnec3),
 *   written through RefreshDatabaseEntityCountsAction;
 * - the statistics row key='ecotox.totals', written through GenerateEcotoxStatisticsAction.
 * Existing database_entities rows are never updated by this seeder itself. Safe to run repeatedly.
 *
 * Not listed in DatabaseSeeder. Run by hand only:
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCounterSetupSeeder' --force
 *
 * Undo: php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCounterSetupRestoreSeeder' --force
 */
class EcotoxCounterSetupSeeder extends Seeder
{
    private const COUNTER_CODES = ['ecotox.pnec', 'ecotox.pnec3'];

    public function run(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }

        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        DB::transaction(function (): void {
            $parents = DB::table('database_entities')->where('code', 'ecotox')->get();
            $templates = DB::table('database_entities')->where('code', 'ecotox.ecotox')->get();

            if ($parents->count() !== 1 || $templates->count() !== 1) {
                throw new RuntimeException(
                    "Expected exactly one database_entities row 'ecotox' (found {$parents->count()}) and exactly one row 'ecotox.ecotox' (found {$templates->count()}). Nothing was written."
                );
            }

            $parent = $parents->first();
            $template = $templates->first();
            $sequenceMoved = false;

            foreach (self::COUNTER_CODES as $code) {
                if (DB::table('database_entities')->where('code', $code)->exists()) {
                    $this->command?->info("database_entities row '{$code}' already exists, left as it is.");

                    continue;
                }

                if (! $sequenceMoved) {
                    DB::statement("SELECT setval(pg_get_serial_sequence('database_entities', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM database_entities), false)");
                    $sequenceMoved = true;
                }

                $now = now();
                DB::table('database_entities')->insert([
                    'name' => $template->name,
                    'description' => $template->description,
                    'image_path' => $template->image_path,
                    'code' => $code,
                    'dashboard_route_name' => $template->dashboard_route_name,
                    'last_update' => null,
                    'number_of_records' => 0,
                    'records_counted_at' => null,
                    'parent_id' => $parent->id,
                    'show_in_dashboard' => false,
                    'has_templates' => false,
                    'is_public' => $template->is_public,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->command?->info("database_entities row '{$code}' inserted.");
            }
        });

        $counts = app(RefreshDatabaseEntityCountsAction::class)
            ->handle(['ecotox', 'ecotox.ecotox', 'ecotox.pnec', 'ecotox.pnec3']);

        foreach ($counts as $code => $count) {
            $this->command?->info("{$code} => {$count}");
        }

        $statistics = app(GenerateEcotoxStatisticsAction::class)->handle();

        foreach ($statistics as $key => $value) {
            $this->command?->info("statistics ecotox.totals {$key} => {$value}");
        }

        $this->command?->info('Ecotox counter setup seeder completed.');
    }
}
