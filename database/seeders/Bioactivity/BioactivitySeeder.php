<?php

declare(strict_types=1);

namespace Database\Seeders\Bioactivity;

use App\Actions\RefreshDatabaseEntityCountsAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplFileObject;

class BioactivitySeeder extends Seeder
{
    public function run(): void
    {
        $columns = [
            'bioactivity_id', 'substance_id', 'data_source', 'data_protection_status_id',
            'data_source_link', 'editor', 'date', 'trust_vote_id', 'substance_name', 'cas_number',
            'purity_id', 'status_compound_id', 'assay_name_id', 'assay_name_other',
            'assay_protocol_description', 'cell_line_strain', 'exposure_duration',
            'unit_of_the_exposure_duration_id', 'endpoint_id', 'endpoint_other',
            'effect_concentration_qualifier_id', 'effect_concentration', 'effect_concentration_unit_id',
            'check_for_cytotoxicity_id', 'which_statistical_method_was_used_id', 'hit_call_id',
            'protocol_used_id', 'other_issues', 'title_of_publication', 'authors', 'publication_year',
            'bibliographic_source', 'solvent', 'solvent_concentration', 'solvent_testing', 'test_medium',
            'stock_solution', 'nominal_concentrations_tested', 'unit', 'number_of_test_concentrations',
            'number_of_replicates_per_concentration', 'estimate_of_variability', 'test_ph',
            'test_temperature', 'method_to_check_for_cytotoxicity', 'hit_call_quality_id',
            'type_of_test_vessel', 'cell_density', 'cell_density_unit', 'slope_of_the_dose_response_curve',
            'sd_of_the_slope_in_the_dose_response_curve',
        ];

        $path = database_path('seeders/seeds/bioactivity_tables/bioactivity.csv');
        $csv = new SplFileObject($path);

        if ($csv->fgetcsv(',', '"', '') !== $columns) {
            throw new RuntimeException("Invalid CSV header in {$path}.");
        }

        DB::transaction(function () use ($csv, $columns, $path): void {
            $now = now();
            $rows = [];
            $updateColumns = [...array_slice($columns, 1), 'updated_at'];

            while (($values = $csv->fgetcsv(',', '"', '')) !== false) {
                if ($values === [null] && $csv->eof()) {
                    break;
                }

                if (count($values) !== count($columns) || ! ctype_digit((string) $values[0]) || ! ctype_digit((string) $values[1])) {
                    throw new RuntimeException("Invalid CSV row in {$path} at line {$csv->key()}.");
                }

                $row = array_combine($columns, $values);
                $row['id'] = $row['bioactivity_id'];
                unset($row['bioactivity_id']);

                foreach ($row as $column => $value) {
                    if ($value === '') {
                        $row[$column] = null;
                    }
                }

                $rows[] = $row + ['created_at' => $now, 'updated_at' => $now];

                if (count($rows) === 250) {
                    DB::table('bioactivities')->upsert($rows, ['id'], $updateColumns);
                    $rows = [];
                }
            }

            if ($rows !== []) {
                DB::table('bioactivities')->upsert($rows, ['id'], $updateColumns);
            }

            if (DB::connection()->getDriverName() === 'pgsql') {
                $sequence = DB::scalar("SELECT pg_get_serial_sequence(?, 'id')", ['bioactivities']);

                if (! is_string($sequence)) {
                    throw new RuntimeException('No PostgreSQL id sequence found for bioactivities.');
                }

                DB::statement(
                    'SELECT setval(?::regclass, GREATEST((SELECT COALESCE(MAX(id), 1) FROM bioactivities), nextval(?::regclass)), true)',
                    [$sequence, $sequence],
                );
            }
        });

        app(RefreshDatabaseEntityCountsAction::class)->handle(['bioactivity']);
    }
}
