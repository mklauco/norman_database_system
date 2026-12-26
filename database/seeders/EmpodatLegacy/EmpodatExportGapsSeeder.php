<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Brings the data printed by the EMPODAT CSV export in line with the legacy
 * database.
 *
 * Fills gaps: missing analytical methods, missing sample preparation methods,
 * missing biota species group (empodat_matrix_biota.dsgr_id), missing
 * laboratory data (laboratories, their legacy Laboratory ID and data source
 * links) and the legacy laboratory text (empodat_data_sources.legacy_laboratory_name).
 *
 * Changes existing values: data source 13656577 is moved from organisation 391
 * to 82 and two laboratory city typos are corrected. The 43 short organisation
 * names are kept, and restored where an earlier run of this seeder wrote the
 * long legacy names.
 *
 * A value that is neither the expected old one nor the new one stops the run,
 * so the seeder can be run repeatedly.
 *
 * Needs the migrations adding list_data_source_laboratories.code and
 * empodat_data_sources.legacy_laboratory_name.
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

    private const LABORATORIES = 'list_data_source_laboratories';

    /**
     * Laboratories are identified by [name, city, country code].
     */
    private const SOOS_ERNO = ['Soos Erno Research and Development Center', 'Nagykanizsa', 'HU'];

    private const EXPOSURE_SCIENCE = ['Department of Exposure Science', 'Leipzig', 'DE'];

    private const LABERCA = ['Laberca', 'Nantes', 'FR'];

    private const JOINT_RESEARCH_CENTRE = ['Joint Research Centre', 'Ispra', 'IT'];

    private const NEW_LABORATORIES = [self::LABERCA, self::SOOS_ERNO, self::EXPOSURE_SCIENCE];

    /**
     * [name, country code, wrong city, correct city]
     */
    private const CITY_CORRECTIONS = [
        ['Joint Research Centre', 'IT', 'Ipra', 'Ispra'],
        ['Analytica AB', 'SE', 'Lule?', 'Luleå'],
    ];

    /**
     * Legacy Laboratory ID => laboratory.
     */
    private const LABORATORY_CODES = [
        'FI_49' => ['Ramboll Analytics Oy', 'Lahti', 'FI'],
        'FI_17' => ['Ambiotica Laboratory', 'Institute of Environmental Research', 'FI'],
        'FI_73' => ['Laboratory of National Public Health Institute', null, null],
        'LBCO' => ['Laboratory of Biogeochemistry of Organic Contaminants', 'Nantes', 'FR'],
    ];

    /**
     * empodat_data_sources column => data source id => laboratory.
     */
    private const DATA_SOURCE_LINKS = [
        'laboratory1_id' => [
            13656577 => ['LPTC Bordeaux University', 'Bordeaux', 'FR'],
            161578071 => ['TU Wien E226.1', 'Vienna', 'AT'],
            161579212 => self::SOOS_ERNO,
            161585536 => self::EXPOSURE_SCIENCE,
            161831303 => self::JOINT_RESEARCH_CENTRE,
        ],
        'laboratory2_id' => [
            161127942 => self::LABERCA,
            161138965 => self::LABERCA,
            161138440 => ['Department of Human Sciences and Innovation for the Territory (DISUIT), University of Insubria', 'Como', 'IT'],
        ],
    ];

    private const ORGANISATIONS = 'list_data_source_organisations';

    private const ORGANISATION_NAMES_FILE = 'seeders/seeds/empodat_organisation_legacy_names.csv';

    private const EXPECTED_ORGANISATION_NAMES = 43;

    private const LABORATORY_NAMES_FILE = 'seeders/seeds/empodat_data_source_laboratory_names.csv';

    private const EXPECTED_LABORATORY_NAMES = 2700;

    private const RELINKED_SOURCE = 13656577;

    private const OLD_ORGANISATION = 391;

    private const NEW_ORGANISATION = [82, 'Seneur'];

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

        if (! Schema::hasColumn(self::LABORATORIES, 'code')) {
            throw new RuntimeException(self::LABORATORIES.'.code does not exist. Run the migration first. Nothing was written.');
        }

        if (! Schema::hasColumn('empodat_data_sources', 'legacy_laboratory_name')) {
            throw new RuntimeException('empodat_data_sources.legacy_laboratory_name does not exist. Run the migration first. Nothing was written.');
        }

        $ranges = $this->readRanges(database_path(self::RANGES_FILE));
        $organisationNames = $this->readOrganisationNames(database_path(self::ORGANISATION_NAMES_FILE));
        $laboratoryNames = $this->readLaboratoryNames(database_path(self::LABORATORY_NAMES_FILE));

        DB::transaction(function () use ($ranges, $organisationNames, $laboratoryNames): void {
            $missingAnalytical = $this->findMissingRows('list_analytical_methods', self::ANALYTICAL_METHODS);
            $missingPreparation = $this->findMissingRows('list_sample_preparation_methods', self::SAMPLE_PREPARATION_METHODS);

            $addedAnalytical = $this->addRows('list_analytical_methods', $missingAnalytical);
            $addedPreparation = $this->addRows('list_sample_preparation_methods', $missingPreparation);

            $correctedCities = $this->correctLaboratoryCities();
            $addedLaboratories = $this->addLaboratories();
            $filledCodes = $this->fillLaboratoryCodes();
            $linkedSources = $this->linkDataSources();
            $restoredOrganisations = $this->restoreOrganisationNames($organisationNames);
            $relinkedSources = $this->relinkOrganisation();

            $filledNames = 0;
            $missingSources = 0;

            foreach (array_chunk($laboratoryNames, self::CHUNK_SIZE) as $chunk) {
                [$chunkFilled, $chunkMissing] = $this->fillLaboratoryNames($chunk);
                $filledNames += $chunkFilled;
                $missingSources += $chunkMissing;
            }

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
            $this->command?->info(self::LABORATORIES.": {$addedLaboratories} rows added");
            $this->command?->info(self::LABORATORIES.": {$filledCodes} codes filled");
            $this->command?->info(self::LABORATORIES.": {$correctedCities} cities corrected");
            $this->command?->info("empodat_data_sources: {$linkedSources} data sources linked");
            $this->command?->info(self::ORGANISATIONS.": {$restoredOrganisations} names restored");
            $this->command?->info("empodat_data_sources: {$relinkedSources} organisation links changed");
            $this->command?->info("empodat_data_sources: {$filledNames} legacy laboratory names filled");
            $this->command?->info("empodat_matrix_biota: {$updated} records updated");
            $this->command?->info("Records in the ranges still without species group: {$remaining} (expected 0)");

            if ($missingSources > 0) {
                $this->command?->warn("empodat_data_sources: {$missingSources} data sources with a laboratory name do not exist, skipped.");
            }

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

    private function correctLaboratoryCities(): int
    {
        $corrected = 0;

        foreach (self::CITY_CORRECTIONS as [$name, $countryCode, $wrongCity, $city]) {
            $typo = $this->findLaboratoryIds($name, $wrongCity, $countryCode);
            $correct = $this->findLaboratoryIds($name, $city, $countryCode);

            if ($typo === [] && count($correct) === 1) {
                continue;
            }

            if (count($typo) !== 1 || $correct !== []) {
                throw new RuntimeException(sprintf(
                    '%s: expected one "%s" in %s or %s (%s), found %d in %s and %d in %s. Nothing was written.',
                    self::LABORATORIES,
                    $name,
                    $wrongCity,
                    $city,
                    $countryCode,
                    count($typo),
                    $wrongCity,
                    count($correct),
                    $city
                ));
            }

            $corrected += DB::table(self::LABORATORIES)
                ->where('id', $typo[0])
                ->update(['city' => $city, 'updated_at' => now()]);
        }

        return $corrected;
    }

    private function addLaboratories(): int
    {
        $this->advanceSequence(self::LABORATORIES);

        $added = 0;

        foreach (self::NEW_LABORATORIES as [$name, $city, $countryCode]) {
            if ($this->findLaboratoryIds($name, $city, $countryCode) !== []) {
                $this->laboratoryId($name, $city, $countryCode);

                continue;
            }

            $countryIds = DB::table('list_countries')->where('code', $countryCode)->pluck('id');

            if ($countryIds->count() !== 1) {
                throw new RuntimeException("list_countries: expected one country with code {$countryCode}, found {$countryIds->count()}. Nothing was written.");
            }

            $now = now();

            DB::table(self::LABORATORIES)->insert([
                'name' => $name,
                'city' => $city,
                'country_id' => $countryIds->first(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $added++;
        }

        return $added;
    }

    private function fillLaboratoryCodes(): int
    {
        $filled = 0;

        foreach (self::LABORATORY_CODES as $code => $laboratory) {
            $id = $this->laboratoryId(...$laboratory);
            $current = (string) DB::table(self::LABORATORIES)->where('id', $id)->value('code');

            if ($current === $code) {
                continue;
            }

            if ($current !== '') {
                throw new RuntimeException(self::LABORATORIES.": id {$id} has code \"{$current}\", expected \"{$code}\". Nothing was written.");
            }

            $filled += DB::table(self::LABORATORIES)->where('id', $id)->update(['code' => $code, 'updated_at' => now()]);
        }

        return $filled;
    }

    private function linkDataSources(): int
    {
        $linked = 0;

        foreach (self::DATA_SOURCE_LINKS as $column => $links) {
            foreach ($links as $sourceId => $laboratory) {
                $laboratoryId = $this->laboratoryId(...$laboratory);
                $source = DB::table('empodat_data_sources')->where('id', $sourceId)->lockForUpdate()->first([$column]);

                if ($source === null) {
                    $this->command?->warn("empodat_data_sources: id {$sourceId} does not exist, skipped.");

                    continue;
                }

                $current = $source->{$column};

                if ($current === null) {
                    $linked += DB::table('empodat_data_sources')
                        ->where('id', $sourceId)
                        ->update([$column => $laboratoryId, 'updated_at' => now()]);
                } elseif ((int) $current !== $laboratoryId) {
                    throw new RuntimeException("empodat_data_sources: id {$sourceId} has {$column} {$current}, expected {$laboratoryId}. Nothing was written.");
                }
            }
        }

        return $linked;
    }

    /**
     * @param  array<int, array{string, string}>  $names  organisation id => [short name, legacy name]
     */
    private function restoreOrganisationNames(array $names): int
    {
        $current = DB::table(self::ORGANISATIONS)->whereIn('id', array_keys($names))->lockForUpdate()->pluck('name', 'id');
        $restored = 0;

        foreach ($names as $id => [$name, $legacyName]) {
            if (! $current->has($id)) {
                throw new RuntimeException(self::ORGANISATIONS.": id {$id} does not exist. Nothing was written.");
            }

            if ($current[$id] === $name) {
                continue;
            }

            if ($current[$id] !== $legacyName) {
                throw new RuntimeException(self::ORGANISATIONS.": id {$id} is \"{$current[$id]}\", expected \"{$name}\". Nothing was written.");
            }

            $restored += DB::table(self::ORGANISATIONS)->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
        }

        return $restored;
    }

    private function relinkOrganisation(): int
    {
        [$organisationId, $organisationName] = self::NEW_ORGANISATION;
        $source = DB::table('empodat_data_sources')->where('id', self::RELINKED_SOURCE)->lockForUpdate()->first(['organisation_id']);

        if ($source === null) {
            $this->command?->warn('empodat_data_sources: id '.self::RELINKED_SOURCE.' does not exist, skipped.');

            return 0;
        }

        $name = DB::table(self::ORGANISATIONS)->where('id', $organisationId)->value('name');

        if ($name !== $organisationName) {
            throw new RuntimeException(self::ORGANISATIONS.": id {$organisationId} is \"{$name}\", expected \"{$organisationName}\". Nothing was written.");
        }

        $current = (int) $source->organisation_id;

        if ($current === $organisationId) {
            return 0;
        }

        if ($current !== self::OLD_ORGANISATION) {
            throw new RuntimeException('empodat_data_sources: id '.self::RELINKED_SOURCE." has organisation_id {$current}, expected ".self::OLD_ORGANISATION.'. Nothing was written.');
        }

        return DB::table('empodat_data_sources')
            ->where('id', self::RELINKED_SOURCE)
            ->update(['organisation_id' => $organisationId, 'updated_at' => now()]);
    }

    /**
     * @param  non-empty-array<int, array{int, string}>  $chunk  data source id, laboratory name
     * @return array{int, int} names filled, data sources that do not exist
     */
    private function fillLaboratoryNames(array $chunk): array
    {
        $current = DB::table('empodat_data_sources')
            ->whereIn('id', array_column($chunk, 0))
            ->lockForUpdate()
            ->pluck('legacy_laboratory_name', 'id');

        $values = [];
        $bindings = [now()];
        $missing = 0;

        foreach ($chunk as [$id, $name]) {
            if (! $current->has($id)) {
                $missing++;

                continue;
            }

            if ($current[$id] === $name) {
                continue;
            }

            if ($current[$id] !== null) {
                throw new RuntimeException("empodat_data_sources: id {$id} has legacy_laboratory_name \"{$current[$id]}\", expected \"{$name}\". Nothing was written.");
            }

            $values[] = sprintf('(%d, ?::text)', $id);
            $bindings[] = $name;
        }

        if ($values === []) {
            return [0, $missing];
        }

        $filled = DB::affectingStatement(
            'UPDATE empodat_data_sources AS s SET legacy_laboratory_name = v.legacy_laboratory_name, updated_at = ?'
            .' FROM (VALUES '.implode(',', $values).') AS v(id, legacy_laboratory_name)'
            .' WHERE s.id = v.id AND s.legacy_laboratory_name IS NULL',
            $bindings
        );

        return [$filled, $missing];
    }

    /**
     * The id of the only laboratory with this name, city and country.
     */
    private function laboratoryId(string $name, ?string $city, ?string $countryCode): int
    {
        $ids = $this->findLaboratoryIds($name, $city, $countryCode);

        if (count($ids) !== 1) {
            throw new RuntimeException(sprintf(
                '%s: expected one laboratory "%s" (city %s, country %s), found %d. Nothing was written.',
                self::LABORATORIES,
                $name,
                $city ?? 'none',
                $countryCode ?? 'none',
                count($ids)
            ));
        }

        return $ids[0];
    }

    /**
     * A null city matches NULL and ''.
     *
     * @return list<int>
     */
    private function findLaboratoryIds(string $name, ?string $city, ?string $countryCode): array
    {
        return DB::table(self::LABORATORIES.' as l')
            ->leftJoin('list_countries as c', 'c.id', '=', 'l.country_id')
            ->where('l.name', $name)
            ->where(fn ($query) => $city === null
                ? $query->whereNull('l.city')->orWhere('l.city', '')
                : $query->where('l.city', $city))
            ->when(
                $countryCode === null,
                fn ($query) => $query->whereNull('l.country_id'),
                fn ($query) => $query->where('c.code', $countryCode)
            )
            ->pluck('l.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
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

    /**
     * Data rows of a CSV file whose first column is a unique positive id.
     *
     * @param  list<string>  $header
     * @return array<int, list<string>> id => remaining values
     */
    private function readCsvById(string $path, array $header, int $expected): array
    {
        $rows = [];

        foreach ($this->readCsv($path, $header) as $line => $row) {
            $id = array_shift($row);

            if (! ctype_digit($id) || (int) $id < 1 || isset($rows[(int) $id])) {
                throw new RuntimeException("{$path}, row {$line}: the id must be a unique positive integer. Nothing was written.");
            }

            $rows[(int) $id] = $row;
        }

        if (count($rows) !== $expected) {
            throw new RuntimeException("{$path}: ".count($rows)." rows, expected {$expected}. Nothing was written.");
        }

        return $rows;
    }

    /**
     * @return array<int, array{string, string}> organisation id => [short name, legacy name]
     */
    private function readOrganisationNames(string $path): array
    {
        return $this->readCsvById($path, ['id', 'name', 'legacy_name'], self::EXPECTED_ORGANISATION_NAMES);
    }

    /**
     * @return list<array{int, string}> data source id, laboratory name
     */
    private function readLaboratoryNames(string $path): array
    {
        $names = [];

        foreach ($this->readCsvById($path, ['data_source_id', 'laboratory_name'], self::EXPECTED_LABORATORY_NAMES) as $id => [$name]) {
            $names[] = [$id, $name];
        }

        return $names;
    }

    /**
     * @return list<array{int, int, int}> id_from, id_to, dsgr_id
     */
    private function readRanges(string $path): array
    {
        $ranges = [];

        foreach ($this->readCsv($path, ['id_from', 'id_to', 'dsgr_id']) as $line => $row) {
            foreach ($row as $value) {
                if (! ctype_digit($value) || (int) $value < 1) {
                    throw new RuntimeException("Line {$line}: all values must be positive integers. Nothing was written.");
                }
            }

            [$from, $to, $group] = array_map('intval', $row);

            if ($from > $to) {
                throw new RuntimeException("Line {$line}: id_from is greater than id_to. Nothing was written.");
            }

            $ranges[] = [$from, $to, $group];
        }

        usort($ranges, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $covered = 0;
        $previousTo = 0;

        foreach ($ranges as [$from, $to]) {
            if ($from <= $previousTo) {
                throw new RuntimeException("Overlapping ranges at id {$from}. Nothing was written.");
            }
            $previousTo = $to;
            $covered += $to - $from + 1;
        }

        if ($covered !== self::EXPECTED_RECORDS) {
            throw new RuntimeException("Ranges cover {$covered} ids, expected ".self::EXPECTED_RECORDS.'. Nothing was written.');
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
