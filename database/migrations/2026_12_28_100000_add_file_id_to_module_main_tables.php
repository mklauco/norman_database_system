<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `file_id` (the uploaded file a record came from) to the module main tables that do not have it.
 * Structure only, the values are written by LinkFilesToModulesSeeder.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'passive_sampling_main',
        'indoor_main',
        'bioassay_field_studies',
        'bioactivities',
        'ecotox_main_3',
        'ecotox_lowest_pnec',
        'ecotox_pnec3',
        'sars_cov_main',
        'suspect_list_exchanges',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->unsignedBigInteger('file_id')->nullable();
                $blueprint->index('file_id', $table.'_file_id_index');
                $blueprint->foreign('file_id', $table.'_file_id_foreign')
                    ->references('id')->on('files')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropForeign($table.'_file_id_foreign');
                $blueprint->dropIndex($table.'_file_id_index');
                $blueprint->dropColumn('file_id');
            });
        }
    }
};
