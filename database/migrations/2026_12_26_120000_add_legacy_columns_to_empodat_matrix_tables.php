<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LISTS = ['list_sea_regions', 'list_ocean_categories'];

    private const FOREIGN_KEYS = [
        'sea_region_id' => 'list_sea_regions',
        'ocean_category_id' => 'list_ocean_categories',
    ];

    private const COLUMNS = [
        'empodat_matrix_water_surface' => ['salinity', 'tss', 'spm_conc'],
        'empodat_matrix_biota' => ['taxonomic_order'],
        'empodat_matrix_sediments' => [
            'organic_nitrogen_mg_kg',
            'total_phosphorus_mg_kg',
            'total_organic_carbon_mg_kg',
            'dry_matter',
            'moisture_content',
        ],
        'empodat_matrix_suspended_matter' => [],
    ];

    public function up(): void
    {
        foreach (self::LISTS as $list) {
            Schema::create($list, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        // One statement per foreign key column, so that PostgreSQL does not scan the table.
        foreach (array_keys(self::COLUMNS) as $matrix) {
            foreach (self::FOREIGN_KEYS as $column => $list) {
                DB::statement(
                    "ALTER TABLE {$matrix} ADD COLUMN {$column} bigint NULL"
                    ." CONSTRAINT {$matrix}_{$column}_foreign REFERENCES {$list} (id) ON DELETE RESTRICT"
                );
            }
        }

        Schema::table('empodat_matrix_water_surface', function (Blueprint $table): void {
            $table->decimal('salinity', 5, 2)->nullable();
            $table->string('tss', 10)->nullable();
            $table->string('spm_conc')->nullable();
        });

        Schema::table('empodat_matrix_biota', function (Blueprint $table): void {
            $table->string('taxonomic_order', 100)->nullable();
        });

        Schema::table('empodat_matrix_sediments', function (Blueprint $table): void {
            $table->decimal('organic_nitrogen_mg_kg', 25, 10)->nullable();
            $table->decimal('total_phosphorus_mg_kg', 25, 10)->nullable();
            $table->decimal('total_organic_carbon_mg_kg', 25, 10)->nullable();
            $table->decimal('dry_matter', 5, 2)->nullable();
            $table->decimal('moisture_content', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $matrix => $columns) {
            Schema::table($matrix, function (Blueprint $table) use ($columns): void {
                $table->dropColumn([...array_keys(self::FOREIGN_KEYS), ...$columns]);
            });
        }

        foreach (self::LISTS as $list) {
            Schema::dropIfExists($list);
        }
    }
};
