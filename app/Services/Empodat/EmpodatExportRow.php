<?php

declare(strict_types=1);

namespace App\Services\Empodat;

use App\Models\List\DataSourceLaboratory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One row of the EMPODAT CSV export: builds the SELECT that fetches the raw
 * values and turns a fetched row into the ordered values of its matrix
 * group's layout, with codelist ids replaced by their names. Used by both
 * the cursor and the batched export path, so the columns are defined once.
 */
final class EmpodatExportRow
{
    /**
     * Matrix columns exported as stored, apart from MATRIX_DECIMAL_COLUMNS:
     * the layout key is the column name.
     */
    private const MATRIX_PLAIN_COLUMNS = [
        'name', 'basin_name', 'km', 'depth_m', 'surface', 'salinity_min', 'salinity_mean', 'salinity_max', 'spm', 'ph',
        'temperature', 'carbon', 'hardness', 'type_industry', 'capacity', 'flow', 'dry_matter', 'srt', 'reactor',
        'distance', 'description_sampling', 'wider_area', 'soil_type', 'soil_texture', 'dry_wet', 'species_name',
        'species_alive', 'biota_size', 'biota_weight', 'number_organisms', 'fat_content', 'height_level', 'sea_level',
        'barometric_pressure', 'humidity', 'wind_speed', 'wind_direction', 'flow_rate', 'ground_level',
        'end_longitude_decimal', 'end_latitude_decimal', 'salinity', 'tss', 'spm_conc', 'organic_nitrogen_mg_kg',
        'total_phosphorus_mg_kg', 'total_organic_carbon_mg_kg', 'moisture_content', 'packing_material',
        'taxonomic_order',
    ];

    /**
     * Numeric matrix columns, printed without trailing zeros: table => columns.
     * `dry_matter` of waste water is a text column and stays as stored.
     */
    private const MATRIX_DECIMAL_COLUMNS = [
        'empodat_matrix_water_surface' => ['salinity'],
        'empodat_matrix_sediments' => [
            'organic_nitrogen_mg_kg', 'total_phosphorus_mg_kg', 'total_organic_carbon_mg_kg', 'dry_matter',
            'moisture_content',
        ],
    ];

    /**
     * Matrix codelists: layout key => [id column, `list_*` table].
     */
    private const MATRIX_CODELISTS = [
        'df_name' => ['df_id', 'list_fractions'],
        'dpr_name' => ['dpr_id', 'list_proxy_pressures'],
        'de_name' => ['de_id', 'list_depths'],
        'dtp_name' => ['dtp_id', 'list_treatment_plants'],
        'dtt_name' => ['dtt_id', 'list_advanced_treatment_steps'],
        'dss_name' => ['dss_id', 'list_sewage_sludges'],
        'dps_name' => ['dps_id', 'list_particle_sizes'],
        'dgra_name' => ['dgra_id', 'list_grain_size_distributions'],
        'dsgr_name' => ['dsgr_id', 'list_species_groups'],
        'dmeas_name' => ['dmeas_id', 'list_measurements'],
        'dcto_name' => ['dcto_id', 'list_air_concentration_types'],
        'dloc_name' => ['dloca_id', 'list_air_locations'],
        'dproxy_name' => ['dproxy_id', 'list_air_proxy_pressures'],
        'dtiel_name' => ['dtiel_id', 'list_tissues'],
        'sea_region_name' => ['sea_region_id', 'list_sea_regions'],
        'ocean_category' => ['ocean_category_id', 'list_ocean_categories'],
    ];

    /**
     * Matrix free texts: layout key => the id column they accompany.
     */
    private const MATRIX_OTHER_COLUMNS = [
        'df_other' => 'df_id',
        'dss_other' => 'dss_id',
        'dtp_other' => 'dtp_id',
        'dtt_other' => 'dtt_id',
        'dgra_other' => 'dgra_id',
        'dsgr_other' => 'dsgr_id',
        'dmeas_other' => 'dmeas_id',
        'dtiel_other' => 'dtiel_id',
    ];

    /**
     * Method columns answered from `list_yes_no_questions`: layout key => id column.
     */
    private const YES_NO_COLUMNS = [
        'corrected_recovery' => 'corrected_recovery_id',
        'field_blank' => 'field_blank_id',
        'iso' => 'iso_id',
        'given_analyte' => 'given_analyte_id',
        'laboratory_participate' => 'laboratory_participate_id',
        'control_charts' => 'control_charts_id',
        'authority' => 'authority_id',
    ];

    /**
     * Columns selected from the joined tables, apart from the matrix tables.
     * Every double precision column is cast to text so that PHP float
     * formatting never touches it.
     */
    private const SELECT_COLUMNS = [
        'filtered.id AS id',
        'filtered.sampling_date_year AS year',
        'filtered.concentration_indicator_id',
        'filtered.concentration_value::text AS concentration_value',
        'list_countries.name AS country_name',
        'list_matrices.name AS matrice_title',
        'list_matrices.dct_name',
        'list_matrices.unit AS matrix_unit',
        'st.name AS station_name',
        'st.short_sample_code',
        'st.sample_code',
        'st.national_name',
        'st.code_ec_wise',
        'st.code_ec_other',
        'st.code_other',
        'st.longitude::text AS longitude_decimal',
        'st.latitude::text AS latitude_decimal',
        'su.name AS sus_name',
        'su.code AS sus_code',
        'su.cas_number',
        'su.stdinchikey',
        'minor.dpc_id',
        'minor.altitude',
        'minor.matrix_other',
        'minor.dcod_id',
        'minor.unit_extra',
        'minor.remark',
        'minor.sampling_date',
        'minor.sampling_date_m',
        'minor.sampling_date_d',
        'minor.sampling_date_t',
        'src.type_data_source_id',
        'src.type_monitoring_id',
        'src.type_monitoring_other',
        'src.project_title',
        'src.organisation_id',
        'src.email',
        'src.laboratory1_id',
        'src.legacy_laboratory_name',
        'src.reference1',
        'src.reference2',
        'src.author',
        'met.id AS met_id',
        'met.lod::text AS am_lod',
        'met.loq::text AS am_loq',
        'met.uncertainty_loq::text AS am_uncertainty_loq',
        'met.coverage_factor_id',
        'met.sample_preparation_method_id',
        'met.sample_preparation_method_other',
        'met.analytical_method_id',
        'met.analytical_method_other',
        'met.standardised_method_id',
        'met.standardised_method_other',
        'met.standardised_method_number',
        'met.validated_method_id',
        'met.corrected_recovery_id',
        'met.field_blank_id',
        'met.iso_id',
        'met.given_analyte_id',
        'met.laboratory_participate_id',
        'met.control_charts_id',
        'met.authority_id',
        'met.summary_performance_id',
        'met.remark AS am_remark',
    ];

    /**
     * Latitude and longitude keys that are blanked together when both are
     * zero: such a pair means "no coordinates".
     */
    private const COORDINATE_PAIRS = [
        ['latitude_decimal', 'longitude_decimal'],
        ['end_latitude_decimal', 'end_longitude_decimal'],
    ];

    /**
     * `concentration_indicator_id` of "Less than LoD" and "Less than LoQ".
     */
    private const BELOW_LIMIT_INDICATORS = [2, 3];

    /**
     * Analytical methods (`empodat_analytical_methods.id`) whose LoD is empty
     * in NDS1 too, so it is printed as ''. Every other empty LoD of an existing
     * method was 0 in legacy (the import stored it as NULL).
     */
    private const METHODS_WITH_EMPTY_LOD = [
        161141649 => true, 161141653 => true, 161141654 => true, 161141655 => true, 161141656 => true,
        161141677 => true, 161141679 => true, 161141682 => true, 161141683 => true, 161141684 => true,
        161141697 => true, 161141698 => true, 161141699 => true, 161141700 => true, 161141701 => true,
        161141702 => true, 161141703 => true, 161141709 => true, 161141710 => true, 161141711 => true,
        161141718 => true, 161141719 => true, 161141812 => true, 161141894 => true, 179921990 => true,
        179921991 => true, 179924558 => true,
    ];

    /**
     * The same as METHODS_WITH_EMPTY_LOD, for the LoQ.
     */
    private const METHODS_WITH_EMPTY_LOQ = [
        161141649 => true, 161141656 => true, 161141677 => true, 161141679 => true, 161141838 => true,
        177068192 => true, 177597396 => true,
    ];

    /**
     * Last record id for which NDS1 holds 0 as the empty value below the LoD
     * or LoQ; from the next id on the value is empty in NDS1.
     */
    private const LAST_ID_WITH_ZERO_BELOW_LIMIT = 179856621;

    /**
     * @var array<string, list<string>> group => layout keys
     */
    private array $keys = [];

    /**
     * @var array<string, array<int, string>> `list_*` table => id => name
     */
    private array $lists = [];

    /**
     * @var Collection<int, DataSourceLaboratory>|null keyed by id
     */
    private ?Collection $laboratories = null;

    /**
     * @param  string  $sourceSql  a SELECT of `empodat_main` rows
     */
    public function sql(string $sourceSql): string
    {
        $columns = self::SELECT_COLUMNS;
        $joins = [
            'LEFT JOIN empodat_minor AS minor ON filtered.id = minor.id',
            'LEFT JOIN empodat_stations AS st ON filtered.station_id = st.id',
            'LEFT JOIN list_countries ON filtered.country_id = list_countries.id',
            'LEFT JOIN list_matrices ON filtered.matrix_id = list_matrices.id',
            'LEFT JOIN susdat_substances AS su ON filtered.substance_id = su.id',
            'LEFT JOIN empodat_data_sources AS src ON filtered.data_source_id = src.id',
            'LEFT JOIN empodat_analytical_methods AS met ON filtered.method_id = met.id',
        ];

        foreach ($this->matrixColumns() as $table => $tableColumns) {
            foreach ($tableColumns as $column) {
                $columns[] = "{$table}.{$column} AS ".$this->matrixAlias($table, $column);
            }

            $joins[] = "LEFT JOIN {$table} ON filtered.id = {$table}.id";
        }

        return 'SELECT '.implode(', ', $columns)
            ." FROM ({$sourceSql}) AS filtered "
            .implode(' ', $joins)
            .' ORDER BY filtered.id';
    }

    /**
     * @param  array<string, mixed>  $row  one row of sql()
     */
    public function group(array $row): string
    {
        return EmpodatExportLayouts::groupFor($row['dct_name'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $row  one row of sql()
     * @return list<string> in the column order of the row's group
     */
    public function values(array $row): array
    {
        $group = $this->group($row);
        $table = EmpodatExportLayouts::table($group);
        $date = EmpodatLegacyFormat::samplingDateParts(
            $row['year'] ?? null,
            $row['sampling_date'] ?? null,
            $row['sampling_date_m'] ?? null,
            $row['sampling_date_d'] ?? null,
            $row['sampling_date_t'] ?? null,
        );

        $keys = $this->keys[$group] ??= EmpodatExportLayouts::keys($group);
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->value($key, $row, $table, $date);
        }

        return array_values($this->blankZeroCoordinates($values));
    }

    /**
     * @param  array<string, string>  $values  layout key => value
     * @return array<string, string>
     */
    private function blankZeroCoordinates(array $values): array
    {
        $isZero = static fn (string $value): bool => is_numeric($value) && (float) $value === 0.0;

        foreach (self::COORDINATE_PAIRS as [$latitude, $longitude]) {
            if (isset($values[$latitude], $values[$longitude])
                && $isZero($values[$latitude])
                && $isZero($values[$longitude])) {
                $values[$latitude] = '';
                $values[$longitude] = '';
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{day: int, month: int, year: int, hour: ?int, minute: ?int}  $date
     */
    private function value(string $key, array $row, ?string $table, array $date): string
    {
        if ($table !== null) {
            $matrixValue = $this->matrixValue($key, $row, $table);

            if ($matrixValue !== null) {
                return $matrixValue;
            }
        }

        if (isset(self::YES_NO_COLUMNS[$key])) {
            return $this->name('list_yes_no_questions', $row[self::YES_NO_COLUMNS[$key]] ?? null);
        }

        return match ($key) {
            'concentration_value' => $this->concentrationValue($row),
            'am_lod' => $this->limit($row, $key, self::METHODS_WITH_EMPTY_LOD),
            'am_loq' => $this->limit($row, $key, self::METHODS_WITH_EMPTY_LOQ),
            'am_uncertainty_loq', 'longitude_decimal', 'latitude_decimal' => $this->plainNumber((string) ($row[$key] ?? '')),
            'sus_id' => $this->susId($row['sus_code'] ?? null),
            'sus_cas' => $this->casNumber($row['cas_number'] ?? null),
            'StdInChIKey' => (string) ($row['stdinchikey'] ?? ''),
            'dpc_name' => $this->name('list_coordinate_precisions', $row['dpc_id'] ?? null),
            'dcod_name' => $this->name('list_concentration_data', $row['dcod_id'] ?? null),
            'dic_name' => $this->name('list_concentration_indicators', $row['concentration_indicator_id'] ?? null),
            'matrice_unit' => EmpodatLegacyFormat::unit(
                $row['unit_extra'] ?? null,
                EmpodatRecordDisplay::plainUnit($row['matrix_unit'] ?? null),
            ) ?? '',
            'sampling_date_d' => sprintf('%02d', $date['day']),
            'sampling_date_m' => sprintf('%02d', $date['month']),
            'sampling_date_y' => (string) $date['year'],
            'sampling_hour' => (string) $date['hour'],
            'sampling_minute' => (string) $date['minute'],
            'dts_name' => $this->name('list_type_data_sources', $row['type_data_source_id'] ?? null),
            'dtm_name' => $this->name('list_type_monitorings', $row['type_monitoring_id'] ?? null),
            'dtm_other' => $this->otherText($row['type_monitoring_other'] ?? null, $row['type_monitoring_id'] ?? null),
            'title_project' => (string) ($row['project_title'] ?? ''),
            'organisation_name_en' => $this->name('list_data_source_organisations', $row['organisation_id'] ?? null),
            'laboratory_name' => $this->laboratoryName($row),
            'laboratory_id' => (string) $this->laboratory($row['laboratory1_id'] ?? null)?->code,
            'literature1' => (string) ($row['reference1'] ?? ''),
            'literature2' => (string) ($row['reference2'] ?? ''),
            'dcf_name' => $this->name('list_coverage_factors', $row['coverage_factor_id'] ?? null),
            'dpm_name' => $this->name('list_sample_preparation_methods', $row['sample_preparation_method_id'] ?? null),
            'dpm_other' => $this->otherText($row['sample_preparation_method_other'] ?? null, $row['sample_preparation_method_id'] ?? null),
            'dam_name' => $this->name('list_analytical_methods', $row['analytical_method_id'] ?? null),
            'dam_other' => $this->otherText($row['analytical_method_other'] ?? null, $row['analytical_method_id'] ?? null),
            'dsm_name' => $this->name('list_standardised_methods', $row['standardised_method_id'] ?? null),
            'dsm_other' => $this->otherText($row['standardised_method_other'] ?? null, $row['standardised_method_id'] ?? null),
            'am_number' => (string) ($row['standardised_method_number'] ?? ''),
            'dp_name' => $this->name('list_validated_methods', $row['validated_method_id'] ?? null),
            'dsp_name' => $this->name('list_summary_performances', $row['summary_performance_id'] ?? null),
            default => (string) ($row[$key] ?? ''),
        };
    }

    /**
     * The value of a key that comes from the group's matrix table, or null
     * when the key is not a matrix key.
     *
     * @param  array<string, mixed>  $row
     */
    private function matrixValue(string $key, array $row, string $table): ?string
    {
        $column = fn (string $name): mixed => $row[$this->matrixAlias($table, $name)] ?? null;

        if (in_array($key, self::MATRIX_PLAIN_COLUMNS, true)) {
            $value = (string) $column($key);

            if (in_array($key, self::MATRIX_DECIMAL_COLUMNS[$table] ?? [], true)) {
                return $this->trimmedDecimal($value);
            }

            return $key === 'end_longitude_decimal' || $key === 'end_latitude_decimal'
                ? $this->plainNumber($value)
                : $value;
        }

        if (isset(self::MATRIX_CODELISTS[$key])) {
            [$idColumn, $list] = self::MATRIX_CODELISTS[$key];

            return $this->name($list, $column($idColumn));
        }

        if (isset(self::MATRIX_OTHER_COLUMNS[$key])) {
            return $this->otherText($column($key), $column(self::MATRIX_OTHER_COLUMNS[$key]));
        }

        return null;
    }

    /**
     * The columns to select from each matrix table: only those a layout uses.
     *
     * @return array<string, list<string>> table => columns
     */
    private function matrixColumns(): array
    {
        $tables = [];

        foreach (EmpodatExportLayouts::groups() as $group) {
            $table = EmpodatExportLayouts::table($group);

            if ($table === null) {
                continue;
            }

            foreach (EmpodatExportLayouts::keys($group) as $key) {
                $columns = match (true) {
                    in_array($key, self::MATRIX_PLAIN_COLUMNS, true) => [$key],
                    isset(self::MATRIX_CODELISTS[$key]) => [self::MATRIX_CODELISTS[$key][0]],
                    isset(self::MATRIX_OTHER_COLUMNS[$key]) => [$key, self::MATRIX_OTHER_COLUMNS[$key]],
                    default => [],
                };

                foreach ($columns as $column) {
                    $tables[$table][$column] = $column;
                }
            }
        }

        return array_map('array_values', $tables);
    }

    private function matrixAlias(string $table, string $column): string
    {
        return str_replace('empodat_matrix_', '', $table).'__'.$column;
    }

    private function name(string $list, mixed $id): string
    {
        $id = (int) $id;

        if ($id < 1) {
            return '';
        }

        $this->lists[$list] ??= DB::table($list)->pluck('name', 'id')->all();

        return (string) ($this->lists[$list][$id] ?? '');
    }

    private function laboratory(mixed $id): ?DataSourceLaboratory
    {
        if ((int) $id < 1) {
            return null;
        }

        $this->laboratories ??= DataSourceLaboratory::query()->with('country')->get()->keyBy('id');

        return $this->laboratories->get((int) $id);
    }

    /**
     * The data source's own laboratory text, unchanged, else the name of its
     * first laboratory.
     *
     * @param  array<string, mixed>  $row
     */
    private function laboratoryName(array $row): string
    {
        $name = (string) ($row['legacy_laboratory_name'] ?? '');

        return $name !== '' ? $name : (string) $this->laboratory($row['laboratory1_id'] ?? null)?->full_name;
    }

    /**
     * The LoD or LoQ. NDS1 prints 0 for an empty limit of an existing method,
     * except for the methods listed as empty.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, true>  $emptyMethods  keyed by method id
     */
    private function limit(array $row, string $key, array $emptyMethods): string
    {
        if (isset($row[$key])) {
            return $this->plainNumber((string) $row[$key]);
        }

        $method = $row['met_id'] ?? null;

        return $method === null || isset($emptyMethods[(int) $method]) ? '' : '0';
    }

    /**
     * A number in the form NDS1 (MariaDB) prints it. PostgreSQL uses an
     * exponent below 1e-4 and from 1e15, MariaDB only below 1e-15 and from
     * 1e15 and writes it without "+" and leading zeros. The digits are moved
     * as text, so none is lost.
     */
    private function plainNumber(string $number): string
    {
        if (! str_contains($number, 'e') || preg_match('/^(-?)(\d)(?:\.(\d+))?e([+-])0*(\d+)$/', $number, $parts) !== 1) {
            return $number;
        }

        [, $sign, $integer, $fraction, $exponentSign, $exponentDigits] = $parts;
        $exponent = (int) ($exponentSign.$exponentDigits);

        if ($exponent < 0 && $exponent >= -15) {
            return $sign.'0.'.str_repeat('0', -$exponent - 1).$integer.$fraction;
        }

        return $sign.$integer.($fraction === '' ? '' : '.'.$fraction).'e'.$exponent;
    }

    /**
     * A `numeric` value without the trailing zeros of its column scale. It has
     * no exponent, and the digits are cut as text, so none is lost.
     */
    private function trimmedDecimal(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    /**
     * A `*_other` free text, empty when it is only a copy of its own list id.
     */
    private function otherText(mixed $text, mixed $id): string
    {
        $text = (string) $text;

        return $id !== null && trim($text) === (string) (int) $id ? '' : $text;
    }

    /**
     * NDS1 prints 0 for an empty value that is below the LoD or LoQ, on records
     * up to LAST_ID_WITH_ZERO_BELOW_LIMIT.
     *
     * @param  array<string, mixed>  $row
     */
    private function concentrationValue(array $row): string
    {
        if (isset($row['concentration_value'])) {
            return $this->plainNumber((string) $row['concentration_value']);
        }

        $isZero = (int) ($row['id'] ?? 0) <= self::LAST_ID_WITH_ZERO_BELOW_LIMIT
            && in_array((int) ($row['concentration_indicator_id'] ?? 0), self::BELOW_LIMIT_INDICATORS, true);

        return $isZero ? '0' : '';
    }

    private function susId(mixed $code): string
    {
        $code = trim((string) $code);

        return $code === '' ? '' : 'NS'.$code;
    }

    private function casNumber(mixed $cas): string
    {
        $cas = trim((string) $cas);

        return $cas === '' || str_starts_with($cas, 'CAS_RN') ? $cas : 'CAS_RN: '.$cas;
    }
}
