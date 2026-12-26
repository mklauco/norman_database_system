<?php

declare(strict_types=1);

namespace App\Services\Empodat;

/**
 * Column layouts of the EMPODAT CSV export, one per matrix group
 * (`list_matrices.dct_name`). Each column is [header row 1, header row 2,
 * header row 3, field key]. The layouts are those of the legacy "NDS1" export,
 * with its header texts byte for byte, including double and trailing spaces,
 * except for ADDITIONAL_COLUMNS: these are not in NDS1 and follow the NDS1
 * columns at the end of the file.
 */
final class EmpodatExportLayouts
{
    /** Group of records whose matrix group is missing or unknown. */
    public const FALLBACK_GROUP = 'Other';

    /** Record id, country and station. */
    private const STATION_COLUMNS = [
        ['', 'ID', '', 'id'],
        ['COUNTRY', 'Name of country', '', 'country_name'],
        ['SAMPLING SITE / STATION', 'Station name and codes', 'Name', 'station_name'],
        ['', '', 'Short sample code', 'short_sample_code'],
        ['', '', 'Sample code', 'sample_code'],
        ['', '', 'National code', 'national_name'],
        ['', '', 'Relevant EC code - WISE', 'code_ec_wise'],
        ['', '', 'Relevant EC code - Other', 'code_ec_other'],
        ['', '', 'Other code', 'code_other'],
    ];

    /** Coordinates of every group except suspended matter. */
    private const COORDINATE_COLUMNS = [
        ['', 'Longitude', 'Decimal', 'longitude_decimal'],
        ['', 'Latitude', 'Decimal', 'latitude_decimal'],
    ];

    /** Start and end coordinates of suspended matter. */
    private const START_END_COORDINATE_COLUMNS = [
        ['STARTING COORDINATES', 'Longitude', 'Decimal', 'longitude_decimal'],
        ['', 'Latitude', 'Decimal', 'latitude_decimal'],
        ['END COORDINATES', 'Longitude', 'Decimal', 'end_longitude_decimal'],
        ['', 'Latitude', 'Decimal', 'end_latitude_decimal'],
    ];

    /** Follow the coordinates. */
    private const PRECISION_COLUMNS = [
        ['', 'Precision of coordinates', '', 'dpc_name'],
        ['', 'Altitude', '[m]', 'altitude'],
    ];

    /** Determinand, concentration and sampling date. */
    private const DETERMINAND_COLUMNS = [
        ['DETERMINAND / MEASURAND', 'Individual compound', '', 'sus_name'],
        ['', 'NORMAN SusDat ID', '', 'sus_id'],
        ['', 'CAS No.', '', 'sus_cas'],
        ['', 'StdInChIKey', '', 'StdInChIKey'],
        ['', 'CONCENTRATION DATA', '', 'dcod_name'],
        ['INDIVIDUAL CONCENTRATION', 'Concentration', '', 'dic_name'],
        ['', 'Value', '', 'concentration_value'],
        ['', 'Unit', '', 'matrice_unit'],
        ['', 'Sampling date', 'Day', 'sampling_date_d'],
        ['', '', 'Month', 'sampling_date_m'],
        ['', '', 'Year', 'sampling_date_y'],
        ['', '', 'Hour', 'sampling_hour'],
        ['', '', 'Minute', 'sampling_minute'],
    ];

    /** Data source and QA / QC information. */
    private const SOURCE_COLUMNS = [
        ['DATA SOURCE', 'Type of data source', '', 'dts_name'],
        ['', 'Type of monitoring', '', 'dtm_name'],
        ['', '', 'Other', 'dtm_other'],
        ['', '', 'Title of project', 'title_project'],
        ['', 'Organisation', '', 'organisation_name_en'],
        ['', 'E-mail', '', 'email'],
        ['', 'Laboratory', '', 'laboratory_name'],
        ['', 'Laboratory ID', '', 'laboratory_id'],
        ['', 'References / literature 1', '', 'literature1'],
        ['', 'References / literature 2', '', 'literature2'],
        ['', 'Author', '', 'author'],
        ['QA / QC INFORMATION ABOUT CHEMICAL DATA', 'Limit of Detection (LoD)', '[µg/l]', 'am_lod'],
        ['', 'Limit of Quantification (LoQ)', '[µg/l]', 'am_loq'],
        ['', 'Uncertainty at LoQ', '[%]', 'am_uncertainty_loq'],
        ['', '', 'Coverage factor', 'dcf_name'],
        ['', 'Sample preparation method', '', 'dpm_name'],
        ['', '', 'Other', 'dpm_other'],
        ['', 'Analytical method', '', 'dam_name'],
        ['', '', 'Other', 'dam_other'],
        ['', 'Has standardised analytical method been used?', 'Code', 'dsm_name'],
        ['', '', 'Other', 'dsm_other'],
        ['', '', 'Number', 'am_number'],
        ['', 'Has the used method been validated according to one of the below protocols?', '', 'dp_name'],
        ['', 'Have the results been corrected for extraction recovery?', '', 'corrected_recovery'],
        ['', 'Was a field blank checked?', '', 'field_blank'],
        ['', 'Is the laboratory accredited according to ISO 17025?', '', 'iso'],
        ['', 'Is the laboratory accredited for the given analyte?', '', 'given_analyte'],
        ['', 'Does the laboratory participate in interlaboratory studies for the  given determinand?', '', 'laboratory_participate'],
        ['', 'Summary of performance of the laboratory in interlaboratory study for the given determinand', '', 'dsp_name'],
        ['', 'Are control charts recorded for the given determinand?', '', 'control_charts'],
        ['', 'Are the data controlled by competent authority (apart from accreditation body)?', '', 'authority'],
        ['', 'REMARK', '', 'am_remark'],
    ];

    /**
     * Columns that end the layout of some groups, after SOURCE_COLUMNS, so
     * that no NDS1 column moves: group => columns.
     */
    private const ADDITIONAL_COLUMNS = [
        'Surface water' => [
            ['ADDITIONAL MATRIX INFORMATION', 'Sea region name', '', 'sea_region_name'],
            ['', 'Ocean category', '', 'ocean_category'],
            ['', 'Salinity', '[‰]', 'salinity'],
            ['', 'Total suspended solids (TSS)', '[mg/l]', 'tss'],
            ['', 'Suspended particulate matter concentration', '[mg/l]', 'spm_conc'],
        ],
        'Sediments' => [
            ['ADDITIONAL MATRIX INFORMATION', 'Sea region name', '', 'sea_region_name'],
            ['', 'Ocean category', '', 'ocean_category'],
            ['', 'Organic nitrogen', '[mg/kg]', 'organic_nitrogen_mg_kg'],
            ['', 'Total phosphorus', '[mg/kg]', 'total_phosphorus_mg_kg'],
            ['', 'Total organic carbon', '[mg/kg]', 'total_organic_carbon_mg_kg'],
            ['', 'Dry matter', '[%]', 'dry_matter'],
            ['', 'Moisture content', '[%]', 'moisture_content'],
        ],
        'Suspended matter' => [
            ['ADDITIONAL MATRIX INFORMATION', 'Sea region name', '', 'sea_region_name'],
            ['', 'Ocean category', '', 'ocean_category'],
        ],
        'Biota' => [
            ['ADDITIONAL MATRIX INFORMATION', 'Sea region name', '', 'sea_region_name'],
            ['', 'Ocean category', '', 'ocean_category'],
            ['', 'Packing material', '', 'packing_material'],
            ['', 'Taxonomic order', '', 'taxonomic_order'],
        ],
    ];

    /** Columns only the "Surface water" layout has in this place. */
    private const SURFACE_WATER_COLUMNS = [
        ['SURFACE WATER:  River / Transitional water - Lake / Reservoir -  Coastal / Territorial (marine) waters', 'Fraction', '', 'df_name'],
        ['', 'Name of river / estuary / lake / reservoir / sea', '', 'name'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'River-km', '', 'km'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Surface of the area', '[km2]', 'surface'],
        ['', 'Additional information', 'Salinity - min. [psu]', 'salinity_min'],
        ['', '', 'Salinity - mean [psu]', 'salinity_mean'],
        ['', '', 'Salinity - max. [psu]', 'salinity_max'],
        ['', '', 'SPM conc. [mg/l]', 'spm'],
        ['', '', 'pH', 'ph'],
        ['', '', 'Temperature [DegC]', 'temperature'],
        ['', '', 'Dissolved organic carbon [mg/l]', 'carbon'],
        ['', '', 'Hardness [mg/l] CaCO3', 'hardness'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Ground water" layout has in this place. */
    private const GROUND_WATER_COLUMNS = [
        ['GROUND WATER', 'Fraction', '', 'df_name'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Additional information', 'pH', 'ph'],
        ['', '', 'Temperature [DegC]', 'temperature'],
        ['', '', 'Dissolved organic carbon [mg/l]', 'carbon'],
        ['', '', 'Hardness [mg/l] CaCO3', 'hardness'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Waste water" layout has in this place. */
    private const WASTE_WATER_COLUMNS = [
        ['WASTE WATER:  Industrial - Municipal - Other', 'Fraction', '', 'df_name'],
        ['', 'Type of industry', '', 'type_industry'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Additional information', 'pH', 'ph'],
        ['', '', 'Temperature [DegC]', 'temperature'],
        ['', '', 'Dissolved organic carbon [mg/l]', 'carbon'],
        ['', '', 'Hardness [mg/l] CaCO3', 'hardness'],
        ['', '', 'Capacity (population equivalent)', 'capacity'],
        ['', '', 'Daily flow [m3/day]', 'flow'],
        ['', '', 'Type of treatment plant', 'dtp_name'],
        ['', '', 'Type of tertiary treatment', 'dtt_name'],
        ['', '', 'MES:Dry matter content [mg/l]', 'dry_matter'],
        ['', '', 'SRT [day]', 'srt'],
        ['', '', 'Volume of the reactor [m3]', 'reactor'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Sediments" layout has in this place. */
    private const SEDIMENTS_COLUMNS = [
        ['SEDIMENTS:  River / Transitional water - Lake / Reservoir -  Coastal / Territorial (marine) waters', 'Fraction', '', 'df_name'],
        ['', '', 'Other', 'df_other'],
        ['', 'Name of river / estuary / lake / reservoir / sea', '', 'name'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'River-km', '', 'km'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Total organic carbon', '[% of total dry weight]', 'carbon'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Suspended matter" layout has in this place. */
    private const SUSPENDED_MATTER_COLUMNS = [
        ['SPM:  River / Transitional water - Lake / Reservoir -  Coastal / Territorial (marine) waters', 'SPM concentration', '[mg/l]', 'spm'],
        ['', 'Name of river / estuary / lake / reservoir / sea', '', 'name'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'River-km', '', 'km'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Collection distance', '[km]', 'distance'],
        ['', 'Total organic carbon', '[% of total dry weight]', 'carbon'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Sewage sludge" layout has in this place. */
    private const SEWAGE_SLUDGE_COLUMNS = [
        ['SEWAGE SLUDGE: Industrial - Municipal - Other', 'Description of Sampling site', '', 'description_sampling'],
        ['', 'Fraction', '', 'df_name'],
        ['', '', 'Other', 'df_other'],
        ['', 'Type of sewage sludge', '', 'dss_name'],
        ['', '', 'Other', 'dss_other'],
        ['', 'Type of industry', '', 'type_industry'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Additional information', 'Capacity (population equivalent)', 'capacity'],
        ['', '', 'Type of treatment plant', 'dtp_name'],
        ['', '', 'Other', 'dtp_other'],
        ['', '', 'Type of tertiary treatment', 'dtt_name'],
        ['', '', 'Other', 'dtt_other'],
        ['', '', 'SRT [day]', 'srt'],
        ['', '', 'Volume of the reactor [m3]', 'reactor'],
        ['', '', 'pH', 'ph'],
        ['', '', 'Temperature [DegC]', 'temperature'],
        ['', 'Total organic carbon', '[% of total dry weight]', 'carbon'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Soil" layout has in this place. */
    private const SOIL_COLUMNS = [
        ['SOIL: Provincial - Municipal - Other', 'Name of the wider area of sampling', '(e.g. town/city, region etc.)', 'wider_area'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'Sampling depth', 'Type of depth sampling', 'de_name'],
        ['', '', 'Depth [m]', 'depth_m'],
        ['', 'Soil type', 'Soil type', 'soil_type'],
        ['', '', 'Soil texture', 'soil_texture'],
        ['', '', 'Concentration normalised for the particle size', 'dps_name'],
        ['', '', 'Grain size distribution', 'dgra_name'],
        ['', '', 'Other', 'dgra_other'],
        ['', 'Additional information', 'Dry Wet Ratio [weight %]', 'dry_wet'],
        ['', '', 'pH', 'ph'],
        ['', 'Total organic carbon', '[% of total dry weight]', 'carbon'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Biota" layout has in this place. */
    private const BIOTA_COLUMNS = [
        ['BIOTA:  River / Transitional water - Lake / Reservoir -  Coastal / Territorial (marine) waters - Terrestrial', 'Species group', '', 'dsgr_name'],
        ['', '', 'Other', 'dsgr_other'],
        ['', 'Species name (in Latin)', '', 'species_name'],
        ['', 'Name of river / estuary / lake / reservoir / sea', '', 'name'],
        ['', 'River basin name', '', 'basin_name'],
        ['', 'River-km', '', 'km'],
        ['', 'Proxy pressures', '', 'dpr_name'],
        ['', 'Was species alive?', '(Terrestrial species)', 'species_alive'],
        ['', 'Additional information', 'Basis of measurement', 'dmeas_name'],
        ['', '', 'Other', 'dmeas_other'],
        ['', '', 'Tissue element of species monitored', 'dtiel_name'],
        ['', '', 'Other', 'dtiel_other'],
        ['', '', 'Biota size [mm]', 'biota_size'],
        ['', '', 'Biota weight [kg]', 'biota_weight'],
        ['', '', 'Number of organisms used', 'number_organisms'],
        ['', '', 'Dry Wet Ratio [weight %]', 'dry_wet'],
        ['', '', 'Fat content   [% of total wet matter]', 'fat_content'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Air" layout has in this place. */
    private const AIR_COLUMNS = [
        ['AMBIENT AIR: Urban - Periurban - Rural/agricultural area - Industrial area - Background - Other', 'Name of the wider area of sampling', '', 'wider_area'],
        ['', 'Sampling height above ground level', '[m]', 'height_level'],
        ['', 'Sampling height above sea level', '[m]', 'sea_level'],
        ['', 'Temperature', '[°C]', 'temperature'],
        ['', 'Barometric pressure', '[kPA]', 'barometric_pressure'],
        ['', 'Relative humidity', '[%]', 'humidity'],
        ['', 'Wind speed ', '[km/h]', 'wind_speed'],
        ['', 'Wind direction', '', 'wind_direction'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Outdoor air" layout has in this place. */
    private const OUTDOOR_AIR_COLUMNS = [
        ['AMBIENT AIR: Urban - Periurban - Rural/agricultural area - Industrial area - Background - Other', 'Flow rate', '', 'flow_rate'],
        ['', 'Concentration type', '', 'dcto_name'],
        ['', 'Location', '', 'dloc_name'],
        ['', 'Name of the wider area of sampling', '', 'wider_area'],
        ['', 'Sampling height above ground level', '[m]', 'ground_level'],
        ['', 'Sampling height above sea level', '[m]', 'sea_level'],
        ['', 'Proxy pressure', '', 'dproxy_name'],
        ['', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Drinking water" layout has in this place. */
    private const DRINKING_WATER_COLUMNS = [
        ['DRINKING WATER', 'REMARK', '', 'remark'],
    ];

    /** Columns only the "Other" layout has in this place. */
    private const OTHER_COLUMNS = [
        ['', 'REMARK', '', 'remark'],
    ];

    /**
     * @var array<string, array{table: ?string, title: string, columns: list<array{string, string, string, string}>}>
     */
    private const GROUPS = [
        'Surface water' => [
            'table' => 'empodat_matrix_water_surface',
            'title' => 'ECOSYSTEM / MATRIX: WATER - SURFACE WATER',
            'columns' => self::SURFACE_WATER_COLUMNS,
        ],
        'Ground water' => [
            'table' => 'empodat_matrix_water_ground',
            'title' => 'ECOSYSTEM / MATRIX: WATER - GROUND WATER',
            'columns' => self::GROUND_WATER_COLUMNS,
        ],
        'Waste water' => [
            'table' => 'empodat_matrix_water_waste',
            'title' => 'ECOSYSTEM / MATRIX: WATER - WASTE WATER',
            'columns' => self::WASTE_WATER_COLUMNS,
        ],
        'Sediments' => [
            'table' => 'empodat_matrix_sediments',
            'title' => 'ECOSYSTEM / MATRIX: SEDIMENTS',
            'columns' => self::SEDIMENTS_COLUMNS,
        ],
        'Suspended matter' => [
            'table' => 'empodat_matrix_suspended_matter',
            'title' => 'ECOSYSTEM / MATRIX: SPM',
            'columns' => self::SUSPENDED_MATTER_COLUMNS,
        ],
        'Sewage sludge' => [
            'table' => 'empodat_matrix_sewage_sludge',
            'title' => 'ECOSYSTEM / MATRIX: SEWAGE SLUDGE',
            'columns' => self::SEWAGE_SLUDGE_COLUMNS,
        ],
        'Soil' => [
            'table' => 'empodat_matrix_soil',
            'title' => 'ECOSYSTEM / MATRIX: SOIL',
            'columns' => self::SOIL_COLUMNS,
        ],
        'Biota' => [
            'table' => 'empodat_matrix_biota',
            'title' => 'ECOSYSTEM / MATRIX: BIOTA',
            'columns' => self::BIOTA_COLUMNS,
        ],
        'Air' => [
            'table' => 'empodat_matrix_air',
            'title' => 'ECOSYSTEM / MATRIX: AMBIENT AIR',
            'columns' => self::AIR_COLUMNS,
        ],
        'Outdoor air' => [
            'table' => 'empodat_matrix_air',
            'title' => 'ECOSYSTEM / MATRIX: OUTDOOR AIR',
            'columns' => self::OUTDOOR_AIR_COLUMNS,
        ],
        'Drinking water' => [
            'table' => null,
            'title' => 'ECOSYSTEM / MATRIX: WATER - DRINKING WATER',
            'columns' => self::DRINKING_WATER_COLUMNS,
        ],
        'Other' => [
            'table' => null,
            'title' => 'ECOSYSTEM / MATRIX',
            'columns' => self::OTHER_COLUMNS,
        ],
    ];

    /**
     * @return list<string>
     */
    public static function groups(): array
    {
        return array_keys(self::GROUPS);
    }

    public static function groupFor(?string $dctName): string
    {
        $dctName = trim((string) $dctName);

        return isset(self::GROUPS[$dctName]) ? $dctName : self::FALLBACK_GROUP;
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    public static function columns(string $group): array
    {
        $layout = self::GROUPS[$group];

        return array_merge(
            self::STATION_COLUMNS,
            $group === 'Suspended matter' ? self::START_END_COORDINATE_COLUMNS : self::COORDINATE_COLUMNS,
            self::PRECISION_COLUMNS,
            [
                [$layout['title'], 'Sample matrix', '', 'matrice_title'],
                ['', '', 'Other', 'matrix_other'],
            ],
            self::DETERMINAND_COLUMNS,
            $layout['columns'],
            self::SOURCE_COLUMNS,
            self::ADDITIONAL_COLUMNS[$group] ?? [],
        );
    }

    /**
     * @return array{list<string>, list<string>, list<string>}
     */
    public static function headerRows(string $group): array
    {
        $columns = self::columns($group);

        return [array_column($columns, 0), array_column($columns, 1), array_column($columns, 2)];
    }

    /**
     * @return list<string>
     */
    public static function keys(string $group): array
    {
        return array_column(self::columns($group), 3);
    }

    /**
     * The `empodat_matrix_*` table of the group, when it has one.
     */
    public static function table(string $group): ?string
    {
        return self::GROUPS[$group]['table'];
    }

    public static function fileLabel(string $group): string
    {
        return str_replace(' ', '_', $group);
    }
}
