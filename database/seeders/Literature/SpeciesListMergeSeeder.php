<?php

declare(strict_types=1);

namespace Database\Seeders\Literature;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Makes list_species one list for the Empodat and Literature modules.
 *
 * Empodat records (empodat_matrix_biota.dspc_id) store the numbers of the legacy
 * species list, so numbers 1-145 become the Empodat species. A species known to
 * both modules takes its texts from the Literature entry. Literature-only species
 * which held one of these numbers move to 401-529. The Literature references
 * (literature_temp_main) are renumbered.
 *
 * In Empodat data only the value 0 ("nothing selected" in NDS1) of
 * empodat_matrix_biota.dspc_id and dht_id is emptied, so that foreign keys can
 * be added.
 *
 * The merge leaves nine old entries with an old number above 145 as exact copies
 * of entries which now have a number 1-145. These copies are deleted, if no
 * Literature or Empodat row uses them; the final list has 520 entries. Safe to
 * run twice: when the list is already merged, the merge is skipped and the
 * Literature references are not written, and when the copies are gone too,
 * nothing is deleted.
 *
 * Production:
 * docker exec nds-app php artisan db:seed --class='Database\Seeders\Literature\SpeciesListMergeSeeder' --force
 */
final class SpeciesListMergeSeeder extends Seeder
{
    private const RENUMBER_FILE = 'seeders/seeds/literature/species_list_renumber.csv';

    private const EMPODAT_FILE = 'seeders/seeds/empodat_species_names.csv';

    /** Number of entries of the list before the change. */
    private const OLD_COUNT = 400;

    /** Numbers 1 to EMPODAT_COUNT are the Empodat species. */
    private const EMPODAT_COUNT = 145;

    /** Species known to both modules. */
    private const SHARED_COUNT = 25;

    /** Old entries above EMPODAT_COUNT which the merge leaves as copies. */
    private const COPY_COUNT = 9;

    private const TEXT_COLUMNS = ['name', 'name_latin', 'kingdom', 'phylum', 'order', 'class', 'genus'];

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        DB::disableQueryLog();

        $rows = $this->readRenumbering(database_path(self::RENUMBER_FILE));
        $empodatNames = $this->readEmpodatNames(database_path(self::EMPODAT_FILE));

        $copies = $this->copiedIds($rows);

        DB::transaction(function () use ($rows, $empodatNames, $copies): void {
            DB::statement('LOCK TABLE list_species, literature_temp_main IN SHARE ROW EXCLUSIVE MODE');

            $old = $this->oldList($rows);
            $new = $this->newList($rows, $empodatNames);
            $final = array_diff_key($new, $copies);
            $current = $this->readList();
            $renumbered = 0;
            $deleted = 0;

            if ($current === $final) {
                $this->command->info('list_species is already merged.');
            } elseif ($current === $new) {
                $deleted = $this->deleteCopies($copies, $final);
            } elseif ($current === $old) {
                $renumbered = $this->merge($rows, $empodatNames, $new);
                $deleted = $this->deleteCopies($copies, $final);
            } else {
                throw new RuntimeException($this->describeDifferences($current, $old));
            }

            $emptied = $this->emptyZeroReferences();
            $this->verifyEmpodatReferences();

            $this->command->info("literature_temp_main: {$renumbered} rows renumbered");
            $this->command->info("list_species: {$deleted} copies deleted");
            $this->command->info('list_species: '.DB::table('list_species')->count().' entries');
            $this->command->info("empodat_matrix_biota: {$emptied} rows with 0 emptied");
        });
    }

    /**
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows  old id => row
     * @param  array<int, ?string>  $empodatNames  id => name
     * @param  array<int, array{?string, ?string}>  $new
     * @return int Literature rows renumbered
     */
    private function merge(array $rows, array $empodatNames, array $new): int
    {
        // All rows are read before the first write: numbers 1-145 are both source and target.
        $oldSpecies = $this->readSpecies();
        $countsById = $this->countReferences();
        $countsBySpecies = $this->countReferencesBySpecies();

        $this->insertMovedSpecies($rows, $oldSpecies);
        $this->updateEmpodatSpecies($rows, $empodatNames, $oldSpecies);
        $renumbered = $this->renumberReferences($rows);

        $this->verify($rows, $new, $countsById, $countsBySpecies);
        $this->resetSequence();

        return $renumbered;
    }

    /**
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @return array<int, array{?string, ?string}> id => [name, name_latin], ordered by id
     */
    private function oldList(array $rows): array
    {
        $list = [];

        foreach ($rows as $oldId => $row) {
            $list[$oldId] = [$row['name'], $row['name_latin']];
        }
        ksort($list);

        return $list;
    }

    /**
     * The merged list. Numbers 146-400 stay as they are. This includes nine old
     * entries with an old number above 145 which are shared with an Empodat
     * species (new number up to 145): the merge leaves them unchanged, only
     * without Literature records, and deleteCopies() removes them afterwards.
     *
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @param  array<int, ?string>  $empodatNames
     * @return array<int, array{?string, ?string}> id => [name, name_latin], ordered by id
     */
    private function newList(array $rows, array $empodatNames): array
    {
        $list = [];

        foreach ($empodatNames as $id => $name) {
            $list[$id] = [$name, null];
        }

        foreach ($rows as $oldId => $row) {
            if ($oldId > self::EMPODAT_COUNT) {
                $list[$oldId] = [$row['name'], $row['name_latin']];
            }

            if ($row['new_id'] !== $oldId) {
                $list[$row['new_id']] = [$row['name'], $row['name_latin']];
            }
        }
        ksort($list);

        return $list;
    }

    /**
     * Old entries above EMPODAT_COUNT which are shared with an Empodat species.
     *
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @return array<int, int> old id => new id
     */
    private function copiedIds(array $rows): array
    {
        $copies = [];

        foreach ($rows as $oldId => $row) {
            if ($oldId > self::EMPODAT_COUNT && $row['new_id'] <= self::EMPODAT_COUNT) {
                $copies[$oldId] = $row['new_id'];
            }
        }

        if (count($copies) !== self::COPY_COUNT) {
            throw new RuntimeException(count($copies).' copied entries in the renumbering, expected '.self::COPY_COUNT.'. Nothing was written.');
        }

        return $copies;
    }

    /**
     * @param  array<int, int>  $copies  old id => new id
     * @param  array<int, array{?string, ?string}>  $final
     * @return int Entries deleted
     */
    private function deleteCopies(array $copies, array $final): int
    {
        $species = $this->readSpecies();

        foreach ($copies as $copyId => $newId) {
            if ($species[$copyId] !== $species[$newId]) {
                throw new RuntimeException("list_species: id {$copyId} is not an exact copy of id {$newId}. Nothing was written.");
            }
        }

        $ids = array_keys($copies);

        if (DB::table('literature_temp_main')->whereIn('species_id', $ids)->exists()) {
            throw new RuntimeException('literature_temp_main: rows use entries which would be deleted. Nothing was written.');
        }

        if (DB::table('empodat_matrix_biota')->whereIn('dspc_id', $ids)->exists()) {
            throw new RuntimeException('empodat_matrix_biota: rows use entries which would be deleted. Nothing was written.');
        }

        $deleted = DB::table('list_species')->whereIn('id', $ids)->delete();

        if ($deleted !== self::COPY_COUNT) {
            throw new RuntimeException("list_species: {$deleted} rows deleted, expected ".self::COPY_COUNT.'. Nothing was written.');
        }

        if ($this->readList() !== $final) {
            throw new RuntimeException('list_species does not match the final list. Nothing was written.');
        }

        return $deleted;
    }

    /**
     * @return array<int, array{?string, ?string}> id => [name, name_latin], ordered by id
     */
    private function readList(): array
    {
        $list = [];

        foreach (DB::table('list_species')->orderBy('id')->get(['id', 'name', 'name_latin']) as $species) {
            $list[(int) $species->id] = [$species->name, $species->name_latin];
        }

        return $list;
    }

    /**
     * @return array<int, array<string, ?string>> id => all text columns
     */
    private function readSpecies(): array
    {
        $species = [];

        foreach (DB::table('list_species')->orderBy('id')->get(['id', ...self::TEXT_COLUMNS]) as $row) {
            $values = (array) $row;
            $id = (int) $values['id'];
            unset($values['id']);
            $species[$id] = $values;
        }

        return $species;
    }

    /**
     * @return array<int, int> species_id => row count, ordered by species_id
     */
    private function countReferences(): array
    {
        return DB::table('literature_temp_main')
            ->whereNotNull('species_id')
            ->groupBy('species_id')
            ->orderBy('species_id')
            ->selectRaw('species_id, COUNT(*) AS total')
            ->pluck('total', 'species_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Row counts per content of the referenced species, independent of its number.
     *
     * @return array<string, int> JSON of the text columns => row count
     */
    private function countReferencesBySpecies(): array
    {
        $columns = array_map(fn (string $column): string => "s.{$column}", self::TEXT_COLUMNS);

        $groups = DB::table('literature_temp_main as m')
            ->join('list_species as s', 's.id', '=', 'm.species_id')
            ->groupBy($columns)
            ->select($columns)
            ->selectRaw('COUNT(*) AS total')
            ->get();

        $counts = [];

        foreach ($groups as $group) {
            $values = (array) $group;
            $total = (int) $values['total'];
            unset($values['total']);
            $counts[json_encode($values, JSON_THROW_ON_ERROR)] = $total;
        }
        ksort($counts, SORT_STRING);

        return $counts;
    }

    /**
     * Inserts numbers 401-529, so that every target exists before references are moved.
     *
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @param  array<int, array<string, ?string>>  $oldSpecies
     */
    private function insertMovedSpecies(array $rows, array $oldSpecies): void
    {
        $now = now();
        $insert = [];

        foreach ($rows as $oldId => $row) {
            if ($row['new_id'] > self::OLD_COUNT) {
                $insert[] = ['id' => $row['new_id'], ...$oldSpecies[$oldId], 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::table('list_species')->insert($insert);
    }

    /**
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @param  array<int, ?string>  $empodatNames
     * @param  array<int, array<string, ?string>>  $oldSpecies
     */
    private function updateEmpodatSpecies(array $rows, array $empodatNames, array $oldSpecies): void
    {
        $oldIds = [];

        foreach ($rows as $oldId => $row) {
            $oldIds[$row['new_id']] = $oldId;
        }

        $now = now();

        foreach ($empodatNames as $id => $name) {
            $values = isset($oldIds[$id])
                ? $oldSpecies[$oldIds[$id]]
                : [...array_fill_keys(self::TEXT_COLUMNS, null), 'name' => $name];

            DB::table('list_species')->where('id', $id)->update([...$values, 'updated_at' => $now]);
        }
    }

    /**
     * One single UPDATE: the old and new ids overlap, so separate updates would
     * move rows twice.
     *
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     */
    private function renumberReferences(array $rows): int
    {
        $values = [];

        foreach ($rows as $oldId => $row) {
            if ($row['new_id'] !== $oldId) {
                $values[] = sprintf('(%d, %d)', $oldId, $row['new_id']);
            }
        }

        return DB::update(
            'UPDATE literature_temp_main AS m SET species_id = v.new_id'
            .' FROM (VALUES '.implode(', ', $values).') AS v(old_id, new_id)'
            .' WHERE m.species_id = v.old_id'
        );
    }

    /**
     * @param  array<int, array{new_id: int, name: ?string, name_latin: ?string}>  $rows
     * @param  array<int, array{?string, ?string}>  $new
     * @param  array<int, int>  $countsById
     * @param  array<string, int>  $countsBySpecies
     */
    private function verify(array $rows, array $new, array $countsById, array $countsBySpecies): void
    {
        $expected = [];

        foreach ($countsById as $id => $total) {
            $expected[$rows[$id]['new_id'] ?? $id] = $total;
        }
        ksort($expected);

        $after = $this->countReferences();

        if ($after !== $expected) {
            throw new RuntimeException('literature_temp_main: row counts per species do not match after renumbering.');
        }

        if (array_sum($after) !== array_sum($countsById)) {
            throw new RuntimeException('literature_temp_main: the number of rows with a species has changed.');
        }

        if ($this->readList() !== $new) {
            throw new RuntimeException('list_species does not match the new list.');
        }

        if ($this->countReferencesBySpecies() !== $countsBySpecies) {
            throw new RuntimeException('literature_temp_main: the species of the rows have changed after renumbering.');
        }
    }

    private function resetSequence(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('list_species', 'id'), (SELECT MAX(id) FROM list_species))");
    }

    /**
     * 0 meant "nothing selected" in NDS1 and would block a foreign key.
     */
    private function emptyZeroReferences(): int
    {
        return DB::update(
            'UPDATE empodat_matrix_biota SET dspc_id = NULLIF(dspc_id, 0), dht_id = NULLIF(dht_id, 0)'
            .' WHERE dspc_id = 0 OR dht_id = 0'
        );
    }

    private function verifyEmpodatReferences(): void
    {
        $zeros = DB::table('empodat_matrix_biota')
            ->where(fn ($query) => $query->where('dspc_id', 0)->orWhere('dht_id', 0))
            ->exists();

        if ($zeros) {
            throw new RuntimeException('empodat_matrix_biota: rows with 0 in dspc_id or dht_id are left.');
        }

        $unknown = DB::table('empodat_matrix_biota as b')
            ->leftJoin('list_species as s', 's.id', '=', 'b.dspc_id')
            ->whereNotNull('b.dspc_id')
            ->whereNull('s.id')
            ->distinct()
            ->orderBy('b.dspc_id')
            ->limit(20)
            ->pluck('b.dspc_id');

        if ($unknown->isNotEmpty()) {
            throw new RuntimeException('empodat_matrix_biota: dspc_id values missing in list_species: '.$unknown->implode(', ').'. Nothing was written.');
        }
    }

    /**
     * @param  array<int, array{?string, ?string}>  $current
     * @param  array<int, array{?string, ?string}>  $old
     */
    private function describeDifferences(array $current, array $old): string
    {
        $lines = ['list_species is neither the old nor the merged list, nothing was written. Differences to the old list (at most 20):'];
        $ids = array_keys($current + $old);
        sort($ids);

        $describe = fn (?array $entry): string => $entry === null
            ? '(no row)'
            : ($entry[0] ?? 'NULL').' / '.($entry[1] ?? 'NULL');

        foreach ($ids as $id) {
            $expected = $old[$id] ?? null;
            $found = $current[$id] ?? null;

            if ($expected !== $found) {
                $lines[] = "id {$id}: expected ".$describe($expected).', found '.$describe($found);
            }

            if (count($lines) > 20) {
                break;
            }
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * @return array<int, array{new_id: int, name: ?string, name_latin: ?string}> old id => row
     */
    private function readRenumbering(string $path): array
    {
        $rows = [];
        $newIds = [];
        $shared = 0;

        foreach ($this->readCsv($path, ['old_id', 'new_id', 'name', 'name_latin']) as $line => [$oldValue, $newValue, $name, $nameLatin]) {
            $oldId = $this->parseId($oldValue, $path, $line);
            $newId = $this->parseId($newValue, $path, $line);

            if (isset($rows[$oldId]) || isset($newIds[$newId])) {
                throw new RuntimeException("{$path}, row {$line}: old_id and new_id must be unique. Nothing was written.");
            }

            if ($newId !== $oldId && $newId <= self::EMPODAT_COUNT) {
                $shared++;
            } elseif ($newId !== $oldId && $newId <= self::OLD_COUNT) {
                throw new RuntimeException("{$path}, row {$line}: a changed number must be 1-145 or above 400. Nothing was written.");
            }

            $newIds[$newId] = true;
            $rows[$oldId] = [
                'new_id' => $newId,
                'name' => $name === '' ? null : $name,
                'name_latin' => $nameLatin === '' ? null : $nameLatin,
            ];
        }

        if (count($rows) !== self::OLD_COUNT) {
            throw new RuntimeException("{$path}: ".count($rows).' rows, expected '.self::OLD_COUNT.'. Nothing was written.');
        }

        if ($shared !== self::SHARED_COUNT) {
            throw new RuntimeException("{$path}: {$shared} changed rows with a new_id up to 145, expected ".self::SHARED_COUNT.'. Nothing was written.');
        }

        return $rows;
    }

    /**
     * @return array<int, ?string> id => name, ids 1-145
     */
    private function readEmpodatNames(string $path): array
    {
        $names = [];

        foreach ($this->readCsv($path, ['id', 'name']) as $line => [$value, $name]) {
            $id = $this->parseId($value, $path, $line);

            if ($id > self::EMPODAT_COUNT || array_key_exists($id, $names)) {
                throw new RuntimeException("{$path}, row {$line}: the id must be unique and at most ".self::EMPODAT_COUNT.'. Nothing was written.');
            }

            $names[$id] = $name === '' ? null : $name;
        }

        if (count($names) !== self::EMPODAT_COUNT) {
            throw new RuntimeException("{$path}: ".count($names).' rows, expected '.self::EMPODAT_COUNT.'. Nothing was written.');
        }

        ksort($names);

        return $names;
    }

    private function parseId(string $value, string $path, int $line): int
    {
        if (! ctype_digit($value) || (int) $value < 1) {
            throw new RuntimeException("{$path}, row {$line}: the id must be a positive integer. Nothing was written.");
        }

        return (int) $value;
    }

    /**
     * Data rows of a CSV file with the given header. Values are not trimmed.
     *
     * @param  list<string>  $header
     * @return array<int, list<string>> row number in the file => values
     */
    private function readCsv(string $path, array $header): array
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException("File not found or not readable: {$path}. Nothing was written.");
        }

        $rows = [];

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

                $rows[$line] = $row;
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }
}
