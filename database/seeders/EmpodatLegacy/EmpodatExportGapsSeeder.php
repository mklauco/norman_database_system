<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Closes three data gaps against the legacy database: missing analytical
 * methods, missing sample preparation methods and missing biota species
 * group (empodat_matrix_biota.dsgr_id). Existing values are never changed,
 * so the seeder can be run repeatedly.
 *
 * Run (production additionally needs --force):
 *   php artisan db:seed --class="Database\\Seeders\\EmpodatLegacy\\EmpodatExportGapsSeeder"
 */
class EmpodatExportGapsSeeder extends Seeder
{
    private const ANALYTICAL_METHODS = [
        29 => 'TD-AAS',
        30 => 'IC-HRMS',
        31 => 'ICP-HRMS',
    ];

    private const SAMPLE_PREPARATION_METHODS = [
        20 => 'Mineralization',
        21 => 'Filtration',
        22 => 'Direct TOP assay',
        23 => 'QuEChERS',
    ];

    private const RANGES_FILE = 'seeders/seeds/empodat_biota_species_group_ranges.csv';

    private const EXPECTED_RECORDS = 52413;

    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $ranges = $this->readRanges(database_path(self::RANGES_FILE));

        DB::transaction(function () use ($ranges): void {
            $missingAnalytical = $this->findMissingRows('list_analytical_methods', self::ANALYTICAL_METHODS);
            $missingPreparation = $this->findMissingRows('list_sample_preparation_methods', self::SAMPLE_PREPARATION_METHODS);

            $addedAnalytical = $this->addRows('list_analytical_methods', $missingAnalytical);
            $addedPreparation = $this->addRows('list_sample_preparation_methods', $missingPreparation);

            $updated = 0;
            $found = 0;
            $remaining = 0;

            foreach (array_chunk($ranges, self::CHUNK_SIZE) as $chunk) {
                $updated += $this->updateSpeciesGroups($chunk);
                [$chunkFound, $chunkRemaining] = $this->countSpeciesGroups($chunk);
                $found += $chunkFound;
                $remaining += $chunkRemaining;
            }

            $this->command?->info("list_analytical_methods: {$addedAnalytical} rows added");
            $this->command?->info("list_sample_preparation_methods: {$addedPreparation} rows added");
            $this->command?->info("empodat_matrix_biota: {$updated} records updated");
            $this->command?->info("Records in the ranges still without species group: {$remaining} (expected 0)");

            if ($found !== self::EXPECTED_RECORDS) {
                $this->command?->warn('Only '.$found.' of '.self::EXPECTED_RECORDS.' records in the ranges exist in empodat_matrix_biota.');
            }
        });
    }

    /**
     * @param  array<int, string>  $rows  id => name
     * @return array<int, string> rows whose id does not exist yet
     */
    private function findMissingRows(string $table, array $rows): array
    {
        $existing = DB::table($table)->whereIn('id', array_keys($rows))->pluck('name', 'id');

        foreach ($existing as $id => $name) {
            if ($name !== $rows[$id]) {
                throw new RuntimeException("{$table}: id {$id} is \"{$name}\", expected \"{$rows[$id]}\". Nothing was written.");
            }
        }

        return array_diff_key($rows, $existing->all());
    }

    /**
     * @param  array<int, string>  $rows  id => name
     */
    private function addRows(string $table, array $rows): int
    {
        $now = now();
        $insert = [];

        foreach ($rows as $id => $name) {
            $insert[] = ['id' => $id, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
        }

        $added = $insert === [] ? 0 : DB::table($table)->insertOrIgnore($insert);

        $this->advanceSequence($table);

        return $added;
    }

    private function advanceSequence(string $table): void
    {
        $sequence = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS name', [$table, 'id'])->name;

        if ($sequence === null) {
            return;
        }

        $state = DB::selectOne("SELECT last_value, is_called FROM {$sequence}");
        $current = $state->is_called ? (int) $state->last_value : (int) $state->last_value - 1;
        $maxId = (int) DB::table($table)->max('id');

        if ($maxId > $current) {
            DB::select('SELECT setval(?, ?, true)', [$sequence, $maxId]);
        }
    }

    /**
     * @return list<array{int, int, int}> id_from, id_to, dsgr_id
     */
    private function readRanges(string $path): array
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException("Ranges file not found or not readable: {$path}");
        }

        $ranges = [];

        try {
            if (fgetcsv($handle, escape: '') !== ['id_from', 'id_to', 'dsgr_id']) {
                throw new RuntimeException("Unexpected header in {$path}");
            }

            $line = 1;

            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if (count($row) !== 3) {
                    throw new RuntimeException("Line {$line}: expected 3 columns.");
                }

                foreach ($row as $value) {
                    if (! is_string($value) || ! ctype_digit($value) || (int) $value < 1) {
                        throw new RuntimeException("Line {$line}: all values must be positive integers.");
                    }
                }

                [$from, $to, $group] = array_map('intval', $row);

                if ($from > $to) {
                    throw new RuntimeException("Line {$line}: id_from is greater than id_to.");
                }

                $ranges[] = [$from, $to, $group];
            }
        } finally {
            fclose($handle);
        }

        usort($ranges, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $covered = 0;
        $previousTo = 0;

        foreach ($ranges as [$from, $to]) {
            if ($from <= $previousTo) {
                throw new RuntimeException("Overlapping ranges at id {$from}.");
            }
            $previousTo = $to;
            $covered += $to - $from + 1;
        }

        if ($covered !== self::EXPECTED_RECORDS) {
            throw new RuntimeException("Ranges cover {$covered} ids, expected ".self::EXPECTED_RECORDS.'.');
        }

        return $ranges;
    }

    /**
     * @param  non-empty-list<array{int, int, int}>  $chunk  sorted, non-overlapping
     */
    private function updateSpeciesGroups(array $chunk): int
    {
        return DB::affectingStatement(
            'UPDATE empodat_matrix_biota AS b SET dsgr_id = v.dsgr_id'
            ." FROM (VALUES {$this->valuesList($chunk)}) AS v(id_from, id_to, dsgr_id)"
            .' WHERE b.id BETWEEN ? AND ?'
            .' AND b.id BETWEEN v.id_from AND v.id_to'
            .' AND (b.dsgr_id IS NULL OR b.dsgr_id = 0)',
            $this->chunkBounds($chunk)
        );
    }

    /**
     * @param  non-empty-list<array{int, int, int}>  $chunk  sorted, non-overlapping
     * @return array{int, int} records existing in the ranges, of those without species group
     */
    private function countSpeciesGroups(array $chunk): array
    {
        $row = DB::selectOne(
            'SELECT COUNT(*) AS found, COUNT(*) FILTER (WHERE b.dsgr_id IS NULL OR b.dsgr_id = 0) AS remaining'
            .' FROM empodat_matrix_biota AS b'
            ." JOIN (VALUES {$this->valuesList($chunk)}) AS v(id_from, id_to, dsgr_id)"
            .' ON b.id BETWEEN v.id_from AND v.id_to'
            .' WHERE b.id BETWEEN ? AND ?',
            $this->chunkBounds($chunk)
        );

        return [(int) $row->found, (int) $row->remaining];
    }

    /**
     * @param  non-empty-list<array{int, int, int}>  $chunk
     */
    private function valuesList(array $chunk): string
    {
        return implode(',', array_map(
            fn (array $range): string => sprintf('(%d,%d,%d)', ...$range),
            $chunk
        ));
    }

    /**
     * @param  non-empty-list<array{int, int, int}>  $chunk  sorted, non-overlapping
     * @return array{int, int}
     */
    private function chunkBounds(array $chunk): array
    {
        return [$chunk[0][0], $chunk[count($chunk) - 1][1]];
    }
}
