<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Fills the sea region and ocean category lists and the matrix columns of the
 * legacy database from the files in database/seeders/seeds/empodat_matrix/.
 *
 * One line of a file gives the values of all ids from id_from to id_to. An empty
 * field means that the legacy database has no value, the column is left alone.
 *
 * Only empty fields are written (for packing_material an empty string is empty
 * too). A different value already stored stops the run, so the seeder can be
 * run repeatedly. No connection to the legacy database is needed.
 *
 * Needs the migration adding these lists and columns.
 *
 * Production:
 * docker exec nds-app php artisan db:seed --class='Database\Seeders\EmpodatLegacy\EmpodatMatrixValuesSeeder' --force
 */
final class EmpodatMatrixValuesSeeder extends Seeder
{
    /** table => [id => name] */
    private const ENTRIES = [
        'list_sea_regions' => [
            1 => 'Black Sea',
            2 => 'Mediterranean Sea',
            3 => 'North-East Atlantic',
        ],
        'list_ocean_categories' => [
            1 => 'Atlantic Ocean',
        ],
    ];

    /** name column of the files => [id column, list] */
    private const NAME_COLUMNS = [
        'sea_region' => ['sea_region_id', 'list_sea_regions'],
        'ocean_category' => ['ocean_category_id', 'list_ocean_categories'],
    ];

    /** matrix => records covered by the ranges, remaining columns of the file and their type */
    private const MATRICES = [
        'water_surface' => [
            'records' => 83637,
            'columns' => ['salinity' => 'numeric', 'tss' => 'text', 'spm_conc' => 'text'],
        ],
        'biota' => [
            'records' => 34412,
            'columns' => ['taxonomic_order' => 'text', 'packing_material' => 'text'],
        ],
        'sediments' => [
            'records' => 17543,
            'columns' => [
                'organic_nitrogen_mg_kg' => 'numeric',
                'total_phosphorus_mg_kg' => 'numeric',
                'total_organic_carbon_mg_kg' => 'numeric',
                'dry_matter' => 'numeric',
                'moisture_content' => 'numeric',
            ],
        ],
        'suspended_matter' => [
            'records' => 2593,
            'columns' => [],
        ],
    ];

    /** Columns in which an empty string is an empty field, as NULL is. */
    private const EMPTY_STRING_IS_EMPTY = ['packing_material'];

    private const DIRECTORY = 'seeders/seeds/empodat_matrix';

    private const CHUNK_SIZE = 500;

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        DB::disableQueryLog();

        $ranges = [];

        foreach (self::MATRICES as $matrix => $definition) {
            $ranges[$matrix] = $this->readRanges($matrix, $definition);
        }

        DB::transaction(function () use ($ranges): void {
            foreach (self::ENTRIES as $table => $entries) {
                $added = $this->addMissing($table, $entries);
                $this->resetSequence($table);

                $this->command?->info("{$table}: {$added} entries added");
            }

            // The join on id ranges must go through the primary key of the big tables.
            DB::statement('SET LOCAL enable_seqscan = off');

            foreach (self::MATRICES as $matrix => $definition) {
                $table = "empodat_matrix_{$matrix}";
                $updated = $this->fillTable($table, $ranges[$matrix], $definition);

                $this->command?->info("{$table}: {$updated} records updated");
            }
        });
    }

    /**
     * @param  array<int, string>  $entries  id => name
     */
    private function addMissing(string $table, array $entries): int
    {
        $existing = DB::table($table)->whereIn('id', array_keys($entries))->pluck('name', 'id')->all();
        $insert = [];

        foreach ($entries as $id => $name) {
            if (! array_key_exists($id, $existing)) {
                $insert[] = ['id' => $id, 'name' => $name];
            } elseif ($existing[$id] !== $name) {
                throw new RuntimeException("{$table}: id {$id} is \"{$existing[$id]}\", expected \"{$name}\". Nothing was written.");
            }
        }

        if ($insert !== []) {
            DB::table($table)->insert($insert);
        }

        return count($insert);
    }

    private function resetSequence(string $table): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))");
    }

    /**
     * Rows of one file, with the names resolved to list ids and empty fields as
     * null. The name of the sea region is kept for the check of water_surface.
     *
     * @param  array{records: int, columns: array<string, string>}  $definition
     * @return list<array<string, int|string|null>>
     */
    private function readRanges(string $matrix, array $definition): array
    {
        $path = database_path(self::DIRECTORY."/{$matrix}.csv");
        $header = ['id_from', 'id_to', ...array_keys(self::NAME_COLUMNS), ...array_keys($definition['columns'])];
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException("File not found or not readable: {$path}. Nothing was written.");
        }

        $ranges = [];

        try {
            if (fgetcsv($handle, escape: '') !== $header) {
                throw new RuntimeException("Unexpected header in {$path}. Nothing was written.");
            }

            $line = 1;

            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if (count($row) !== count($header)) {
                    throw new RuntimeException("{$path}, row {$line}: expected ".count($header).' columns. Nothing was written.');
                }

                $values = array_map(fn (string $value): ?string => $value === '' ? null : $value, array_combine($header, $row));

                foreach (['id_from', 'id_to'] as $column) {
                    if (! ctype_digit((string) $values[$column]) || (int) $values[$column] < 1) {
                        throw new RuntimeException("{$path}, row {$line}: {$column} must be a positive integer. Nothing was written.");
                    }
                    $values[$column] = (int) $values[$column];
                }

                if ($values['id_from'] > $values['id_to']) {
                    throw new RuntimeException("{$path}, row {$line}: id_from is greater than id_to. Nothing was written.");
                }

                foreach (self::NAME_COLUMNS as $nameColumn => [$idColumn, $list]) {
                    $name = $values[$nameColumn];
                    $id = $name === null ? null : array_search($name, self::ENTRIES[$list], true);

                    if ($id === false) {
                        throw new RuntimeException("{$path}, row {$line}: unknown {$nameColumn} \"{$name}\". Nothing was written.");
                    }
                    $values[$idColumn] = $id;
                }

                unset($values['ocean_category']);
                $ranges[] = $values;
            }
        } finally {
            fclose($handle);
        }

        usort($ranges, fn (array $a, array $b): int => $a['id_from'] <=> $b['id_from']);

        $covered = 0;
        $previousTo = 0;

        foreach ($ranges as $range) {
            if ($range['id_from'] <= $previousTo) {
                throw new RuntimeException("{$path}: overlapping ranges at id {$range['id_from']}. Nothing was written.");
            }
            $previousTo = $range['id_to'];
            $covered += $range['id_to'] - $range['id_from'] + 1;
        }

        if ($covered !== $definition['records']) {
            throw new RuntimeException("{$path}: ranges cover {$covered} ids, expected {$definition['records']}. Nothing was written.");
        }

        return $ranges;
    }

    /**
     * @param  list<array<string, int|string|null>>  $ranges
     * @param  array{records: int, columns: array<string, string>}  $definition
     */
    private function fillTable(string $table, array $ranges, array $definition): int
    {
        $columns = ['sea_region_id' => 'bigint', 'ocean_category_id' => 'bigint', ...$definition['columns']];
        $temporary = "tmp_{$table}";

        $this->loadRanges($temporary, $ranges, $columns);

        $join = "{$table} AS t JOIN {$temporary} AS r ON t.id BETWEEN r.id_from AND r.id_to";

        $found = (int) DB::selectOne("SELECT COUNT(*) AS count FROM {$join}")->count;

        if ($found !== $definition['records']) {
            throw new RuntimeException("{$table}: {$found} of {$definition['records']} records in the ranges exist. Nothing was written.");
        }

        if ($table === 'empodat_matrix_water_surface') {
            $this->assertOldSeaRegionNames($join);
        }

        $assignments = [];
        $fillable = [];

        foreach (array_keys($columns) as $column) {
            $filled = in_array($column, self::EMPTY_STRING_IS_EMPTY, true)
                ? "NULLIF(t.{$column}, '')"
                : "t.{$column}";

            $different = DB::selectOne(
                "SELECT t.id, t.{$column} AS stored, r.{$column} AS expected FROM {$join}"
                ." WHERE r.{$column} IS NOT NULL AND {$filled} IS NOT NULL AND {$filled} <> r.{$column} LIMIT 1"
            );

            if ($different !== null) {
                throw new RuntimeException("{$table}: id {$different->id} has {$column} \"{$different->stored}\", expected \"{$different->expected}\". Nothing was written.");
            }

            $assignments[] = "{$column} = COALESCE(r.{$column}, t.{$column})";
            $fillable[] = "(r.{$column} IS NOT NULL AND {$filled} IS NULL)";
        }

        return DB::affectingStatement(
            "UPDATE {$table} AS t SET ".implode(', ', $assignments)
            ." FROM {$temporary} AS r WHERE t.id BETWEEN r.id_from AND r.id_to"
            .' AND ('.implode(' OR ', $fillable).')'
        );
    }

    /**
     * @param  list<array<string, int|string|null>>  $ranges
     * @param  array<string, string>  $columns  column => type
     */
    private function loadRanges(string $temporary, array $ranges, array $columns): void
    {
        $definitions = ['id_from bigint', 'id_to bigint', 'sea_region text'];

        foreach ($columns as $column => $type) {
            $definitions[] = "{$column} {$type}";
        }

        DB::statement("CREATE TEMP TABLE {$temporary} (".implode(', ', $definitions).') ON COMMIT DROP');

        foreach (array_chunk($ranges, self::CHUNK_SIZE) as $chunk) {
            DB::table($temporary)->insert($chunk);
        }

        DB::statement("ANALYZE {$temporary}");
    }

    /**
     * The old text column, where filled, must name the same sea region.
     */
    private function assertOldSeaRegionNames(string $join): void
    {
        $different = DB::selectOne(
            "SELECT t.id, t.ocean_sea_region_name AS stored, r.sea_region AS expected FROM {$join}"
            ." WHERE t.ocean_sea_region_name <> '' AND LOWER(t.ocean_sea_region_name) IS DISTINCT FROM LOWER(r.sea_region) LIMIT 1"
        );

        if ($different !== null) {
            throw new RuntimeException("empodat_matrix_water_surface: id {$different->id} has ocean_sea_region_name \"{$different->stored}\", expected \"{$different->expected}\". Nothing was written.");
        }
    }
}
