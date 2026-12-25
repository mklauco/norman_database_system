<?php

declare(strict_types=1);

namespace Database\Seeders\Literature;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Makes list_habitat_types one list for the Empodat and Literature modules.
 *
 * Empodat records (empodat_matrix_biota.dht_id) store the numbers of the legacy
 * habitat list, so numbers 1-26 become the Empodat habitats and the Literature
 * habitats move elsewhere. The Literature references (literature_temp_main)
 * are renumbered. Empodat data is not touched.
 *
 * Safe to run twice: when the list is already the new one, nothing is written.
 *
 * Production:
 * docker exec nds-app php artisan db:seed --class='Database\Seeders\Literature\HabitatTypeListRenumberSeeder' --force
 */
final class HabitatTypeListRenumberSeeder extends Seeder
{
    /** The list before the change (id => name). */
    private const OLD = [
        1 => 'Coastal habitats',
        2 => 'Forest and other wooded land',
        3 => 'Grasslands and lands dominated by forbs, mosses or lichens',
        4 => 'Heathland, scrub and tundra',
        5 => 'Ice-associated marine habitats',
        6 => 'Inland habitats with no or little soil and mostly with sparse vegetation',
        7 => 'Marine benthic habitats',
        8 => 'Pelagic water column',
        9 => 'Vegetated man-made habitats',
        10 => 'Wetlands',
        11 => 'NR',
        12 => 'Other',
    ];

    /** The list after the change (id => name). */
    private const NEW = [
        1 => 'Agricultural and rural area',
        2 => 'Agriculture',
        3 => 'Aquatic habitat',
        4 => 'Arable',
        5 => 'Arable/Scrub',
        6 => 'Arable/Urban',
        7 => 'Cattail wetland',
        8 => 'City',
        9 => 'Crops',
        10 => 'Deserts',
        11 => 'Fjords and boreal forests',
        12 => 'Forest/woodland',
        13 => 'Forest/woodland', // Same name as 12 on purpose: it is so in NDS1.
        14 => 'Forest/woodland/Scrub',
        15 => 'Forest/woodland/Semi-natural grassland',
        16 => 'Grassland',
        17 => 'Hunting territories',
        18 => 'Intensive grassland',
        19 => 'Mountains',
        20 => 'Polar regions',
        21 => 'Scrub',
        22 => 'Semi-natural grassland',
        23 => 'Semi-natural grassland/Arable',
        24 => 'Urban',
        25 => 'NR',
        26 => 'Other',
        27 => 'Coastal habitats',
        28 => 'Forest and other wooded land',
        29 => 'Grasslands and lands dominated by forbs, mosses or lichens',
        30 => 'Heathland, scrub and tundra',
        31 => 'Ice-associated marine habitats',
        32 => 'Inland habitats with no or little soil and mostly with sparse vegetation',
        33 => 'Marine benthic habitats',
        34 => 'Pelagic water column',
        35 => 'Vegetated man-made habitats',
        36 => 'Wetlands',
    ];

    /** Renumbering of references (old id => new id). */
    private const RENUMBER = [
        1 => 27,
        2 => 28,
        3 => 29,
        4 => 30,
        5 => 31,
        6 => 32,
        7 => 33,
        8 => 34,
        9 => 35,
        10 => 36,
        11 => 25,
        12 => 26,
    ];

    private const REFERENCING_TABLES = [
        'literature_temp_main',
    ];

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        DB::disableQueryLog();

        DB::transaction(function (): void {
            DB::statement('LOCK TABLE list_habitat_types, literature_temp_main IN SHARE ROW EXCLUSIVE MODE');

            $current = $this->readList();

            if ($current === self::NEW) {
                $this->command->info('list_habitat_types is already renumbered. Nothing to do.');

                return;
            }

            if ($current !== self::OLD) {
                throw new RuntimeException($this->describeDifferences($current));
            }

            $before = $this->countReferences();

            $this->updateList();

            foreach (self::REFERENCING_TABLES as $table) {
                $rows = $this->renumberReferences($table);
                $this->command->info("{$table}: {$rows} rows renumbered");
            }

            $this->verify($before);
            $this->resetSequence();

            $this->command->info('list_habitat_types: '.count(self::NEW).' entries');
        });
    }

    /**
     * @return array<int, string> id => name, ordered by id
     */
    private function readList(): array
    {
        return DB::table('list_habitat_types')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, array<int, int>> table => [habitat_type_id => row count]
     */
    private function countReferences(): array
    {
        $counts = [];

        foreach (self::REFERENCING_TABLES as $table) {
            $counts[$table] = DB::table($table)
                ->whereNotNull('habitat_type_id')
                ->groupBy('habitat_type_id')
                ->orderBy('habitat_type_id')
                ->selectRaw('habitat_type_id, COUNT(*) AS total')
                ->pluck('total', 'habitat_type_id')
                ->map(fn ($total): int => (int) $total)
                ->all();
        }

        return $counts;
    }

    /**
     * Renames the ids which change their name and inserts the new ids,
     * so that every target id exists before references are moved.
     */
    private function updateList(): void
    {
        $now = now();

        foreach (self::NEW as $id => $name) {
            if (! isset(self::OLD[$id])) {
                DB::table('list_habitat_types')->insert([
                    'id' => $id,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif (self::OLD[$id] !== $name) {
                DB::table('list_habitat_types')->where('id', $id)->update([
                    'name' => $name,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * One single UPDATE per table: the old and new ids overlap, so separate
     * updates per id could move rows twice.
     */
    private function renumberReferences(string $table): int
    {
        $cases = '';

        foreach (self::RENUMBER as $old => $new) {
            $cases .= " WHEN {$old} THEN {$new}";
        }

        $ids = implode(', ', array_keys(self::RENUMBER));

        return DB::update("UPDATE {$table} SET habitat_type_id = CASE habitat_type_id{$cases} END WHERE habitat_type_id IN ({$ids})");
    }

    /**
     * @param  array<string, array<int, int>>  $before
     */
    private function verify(array $before): void
    {
        $after = $this->countReferences();

        foreach (self::REFERENCING_TABLES as $table) {
            $expected = [];

            foreach ($before[$table] as $id => $total) {
                $expected[self::RENUMBER[$id] ?? $id] = $total;
            }
            ksort($expected);

            if ($after[$table] !== $expected) {
                throw new RuntimeException("{$table}: row counts per habitat type do not match after renumbering.");
            }

            if (array_sum($after[$table]) !== array_sum($before[$table])) {
                throw new RuntimeException("{$table}: the number of rows with a habitat type has changed.");
            }
        }

        if ($this->readList() !== self::NEW) {
            throw new RuntimeException('list_habitat_types does not match the new list.');
        }
    }

    private function resetSequence(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('list_habitat_types', 'id'), (SELECT MAX(id) FROM list_habitat_types))");
    }

    /**
     * @param  array<int, string>  $current
     */
    private function describeDifferences(array $current): string
    {
        $lines = ['list_habitat_types is not the expected list, nothing was written:'];
        $ids = array_keys($current + self::OLD);
        sort($ids);

        foreach ($ids as $id) {
            $expected = self::OLD[$id] ?? null;
            $found = $current[$id] ?? null;

            if ($expected !== $found) {
                $lines[] = "id {$id}: expected ".($expected ?? '(no row)').', found '.($found ?? '(no row)');
            }
        }

        return implode(PHP_EOL, $lines);
    }
}
