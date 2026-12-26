<?php

declare(strict_types=1);

namespace Database\Seeders\Literature;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Makes list_tissues one list for the Empodat and Literature modules.
 *
 * Empodat records store the numbers of the legacy tissue list, so numbers 1-23
 * become the Empodat tissues and the Literature-only tissues move elsewhere.
 * The Literature references (literature_temp_main, list_tissues_subcategory)
 * are renumbered. Empodat data is not touched.
 *
 * Safe to run twice: when the list is already the new one, nothing is written.
 *
 * Production:
 * docker exec nds-app php artisan db:seed --class='Database\Seeders\Literature\TissueListRenumberSeeder' --force
 */
final class TissueListRenumberSeeder extends Seeder
{
    /** The list before the change (id => name). */
    private const OLD = [
        1 => 'Eggs',
        2 => 'Liver',
        3 => 'Muscle',
        4 => 'Soft body',
        5 => 'Whole body',
        6 => 'Placenta',
        7 => 'NR',
        8 => 'Other',
        9 => 'Blood',
        10 => 'Bones',
        11 => 'Brain',
        12 => 'Embryo',
        13 => 'Fat',
        14 => 'Feather',
        15 => 'Feces',
        16 => 'Feed',
        17 => 'Fur',
        18 => 'Plant',
        19 => 'Hair',
        20 => 'Heart',
        21 => 'Intestines',
        22 => 'Kidney',
        23 => 'Lung',
        24 => 'Milk',
        25 => 'Ovarian tissues',
        26 => 'Semen',
        27 => 'Skin',
        28 => 'Soil',
        29 => 'Spleen',
        30 => 'Stomach',
        31 => 'Tongue',
        32 => 'Urine',
        33 => 'Water',
    ];

    /** The list after the change (id => name). */
    private const NEW = [
        1 => 'Eggs',
        2 => 'Liver',
        3 => 'Muscle',
        4 => 'Soft body',
        5 => 'Whole body',
        6 => 'Not known',
        7 => 'Other',
        8 => 'Placenta',
        9 => 'NR',
        10 => 'Adipose tissue',
        11 => 'Bone',
        12 => 'Excreta',
        13 => 'Feathers',
        14 => 'Heart',
        15 => 'Kidney',
        16 => 'Lung',
        17 => 'Mixed species leaves',
        18 => 'Mixed species whole animals',
        19 => 'Pellets',
        20 => 'Tail feathers',
        21 => 'Muscular foot',
        22 => 'Pooled liver',
        23 => 'Pooled muscle',
        24 => 'Milk',
        25 => 'Ovarian tissues',
        26 => 'Semen',
        27 => 'Skin',
        28 => 'Soil',
        29 => 'Spleen',
        30 => 'Stomach',
        31 => 'Tongue',
        32 => 'Urine',
        33 => 'Water',
        34 => 'Blood',
        35 => 'Brain',
        36 => 'Embryo',
        37 => 'Feces',
        38 => 'Feed',
        39 => 'Fur',
        40 => 'Plant',
        41 => 'Hair',
        42 => 'Intestines',
    ];

    /** Renumbering of references (old id => new id). Other ids stay. */
    private const RENUMBER = [
        6 => 8,
        7 => 9,
        8 => 7,
        9 => 34,
        10 => 11,
        11 => 35,
        12 => 36,
        13 => 10,
        14 => 13,
        15 => 37,
        16 => 38,
        17 => 39,
        18 => 40,
        19 => 41,
        20 => 14,
        21 => 42,
        22 => 15,
        23 => 16,
    ];

    private const REFERENCING_TABLES = [
        'literature_temp_main',
        'list_tissues_subcategory',
    ];

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        DB::disableQueryLog();

        DB::transaction(function (): void {
            DB::statement('LOCK TABLE list_tissues, literature_temp_main, list_tissues_subcategory IN SHARE ROW EXCLUSIVE MODE');

            $current = $this->readList();

            if ($current === self::NEW) {
                $this->command->info('list_tissues is already renumbered. Nothing to do.');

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

            $this->command->info('list_tissues: '.count(self::NEW).' entries');
        });
    }

    /**
     * @return array<int, string> id => name, ordered by id
     */
    private function readList(): array
    {
        return DB::table('list_tissues')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, array<int, int>> table => [tissue_id => row count]
     */
    private function countReferences(): array
    {
        $counts = [];

        foreach (self::REFERENCING_TABLES as $table) {
            $counts[$table] = DB::table($table)
                ->whereNotNull('tissue_id')
                ->groupBy('tissue_id')
                ->orderBy('tissue_id')
                ->selectRaw('tissue_id, COUNT(*) AS total')
                ->pluck('total', 'tissue_id')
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
                DB::table('list_tissues')->insert([
                    'id' => $id,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif (self::OLD[$id] !== $name) {
                DB::table('list_tissues')->where('id', $id)->update([
                    'name' => $name,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * One single UPDATE per table: the old and new ids overlap (8 => 7, 7 => 9),
     * so separate updates per id would move rows twice.
     */
    private function renumberReferences(string $table): int
    {
        $cases = '';

        foreach (self::RENUMBER as $old => $new) {
            $cases .= " WHEN {$old} THEN {$new}";
        }

        $ids = implode(', ', array_keys(self::RENUMBER));

        return DB::update("UPDATE {$table} SET tissue_id = CASE tissue_id{$cases} END WHERE tissue_id IN ({$ids})");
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
                throw new RuntimeException("{$table}: row counts per tissue do not match after renumbering.");
            }

            if (array_sum($after[$table]) !== array_sum($before[$table])) {
                throw new RuntimeException("{$table}: the number of rows with a tissue has changed.");
            }
        }

        if ($this->readList() !== self::NEW) {
            throw new RuntimeException('list_tissues does not match the new list.');
        }
    }

    private function resetSequence(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('list_tissues', 'id'), (SELECT MAX(id) FROM list_tissues))");
    }

    /**
     * @param  array<int, string>  $current
     */
    private function describeDifferences(array $current): string
    {
        $lines = ['list_tissues is not the expected list, nothing was written:'];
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
