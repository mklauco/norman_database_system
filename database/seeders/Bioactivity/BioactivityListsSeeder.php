<?php

declare(strict_types=1);

namespace Database\Seeders\Bioactivity;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplFileObject;

class BioactivityListsSeeder extends Seeder
{
    public function run(): void
    {
        $lists = [
            'assay_name' => ['list_bioactivity_assay_names', ['id', 'name', 'assay_effect_class', 'assay_effect_type', 'assay_taxonomic_group', 'assay_endpoint', 'assay_order']],
            'check_for_cytotoxicity' => ['list_bioactivity_check_for_cytotoxicities', ['id', 'name']],
            'chemical_adverse_effect' => ['list_bioactivity_chemical_adverse_effects', ['id', 'substance_id', 'chemical_adverse_effect_endpoint_in_source', 'chemical_adverse_effect_endpoint', 'chemical_adverse_effect_source']],
            'chemical_adverse_effect_unique' => ['list_bioactivity_unique_chemical_adverse_effects', ['substance_id', 'chemical_adverse_effect_endpoint']],
            'data_protection_status' => ['list_bioactivity_data_protection_statuses', ['id', 'name']],
            'effect_concentration_qualifier' => ['list_bioactivity_effect_concentration_qualifiers', ['id', 'name']],
            'effect_concentration_unit' => ['list_bioactivity_effect_concentration_units', ['id', 'name']],
            'endpoint' => ['list_bioactivity_endpoints', ['id', 'name', 'endpoint_order']],
            'hit_call' => ['list_bioactivity_hit_calls', ['id', 'name']],
            'hit_call_quality' => ['list_bioactivity_hit_call_qualities', ['id', 'name']],
            'protocol_used' => ['list_bioactivity_protocols_used', ['id', 'name']],
            'purity' => ['list_bioactivity_purities', ['id', 'name']],
            'status_compound' => ['list_bioactivity_status_compounds', ['id', 'name']],
            'trust_vote' => ['list_bioactivity_trust_votes', ['id', 'name']],
            'unit_of_the_exposure_duration' => ['list_bioactivity_units_of_the_exposure_duration', ['id', 'name']],
            'which_statistical_method_was_used' => ['list_bioactivity_statistical_methods_used', ['id', 'name']],
        ];

        DB::transaction(function () use ($lists): void {
            $now = now();

            foreach ($lists as $file => [$table, $columns]) {
                $path = database_path("seeders/seeds/bioactivity_tables/{$file}.csv");
                $csv = new SplFileObject($path);

                if ($csv->fgetcsv(',', '"', '') !== $columns) {
                    throw new RuntimeException("Invalid CSV header in {$path}.");
                }

                $rows = [];
                $key = $columns[0];
                $updateColumns = [...array_slice($columns, 1), 'updated_at'];

                while (($values = $csv->fgetcsv(',', '"', '')) !== false) {
                    if ($values === [null] && $csv->eof()) {
                        break;
                    }

                    if (count($values) !== count($columns) || ! ctype_digit((string) $values[0])) {
                        throw new RuntimeException("Invalid CSV row in {$path} at line {$csv->key()}.");
                    }

                    $rows[] = array_combine($columns, $values) + ['created_at' => $now, 'updated_at' => $now];

                    if (count($rows) === 250) {
                        DB::table($table)->upsert($rows, [$key], $updateColumns);
                        $rows = [];
                    }
                }

                if ($rows !== []) {
                    DB::table($table)->upsert($rows, [$key], $updateColumns);
                }

                if ($key === 'id' && DB::connection()->getDriverName() === 'pgsql') {
                    $sequence = DB::scalar("SELECT pg_get_serial_sequence(?, 'id')", [$table]);

                    if (! is_string($sequence)) {
                        throw new RuntimeException("No PostgreSQL id sequence found for {$table}.");
                    }

                    $quotedTable = DB::connection()->getQueryGrammar()->wrapTable($table);
                    DB::statement(
                        "SELECT setval(?::regclass, GREATEST((SELECT COALESCE(MAX(id), 1) FROM {$quotedTable}), nextval(?::regclass)), true)",
                        [$sequence, $sequence],
                    );
                }
            }
        });
    }
}
