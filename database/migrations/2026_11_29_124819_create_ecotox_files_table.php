<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The table holds the Ecotox-only information of the legacy uploads (legacy ecotox.upload_file).
 * The general information of each file is in `files`, in the Ecotox block 8000-8999
 * (`files.id` = 8000 + legacy `file_id`). This migration writes no data and never touches
 * `files` or `files_id_seq`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ecotox_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')
                ->constrained('files')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->integer('legacy_file_id');
            $table->smallInteger('file_source');
            $table->integer('sus_id')->nullable()->default(null);
            $table->foreignId('substance_id')
                ->nullable()
                ->constrained('susdat_substances')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('legacy_file_id', 'uq_ecotox_files_legacy_file_id');
            $table->unique('file_id', 'uq_ecotox_files_file_id');
            $table->index('sus_id', 'idx_ecotox_files_sus_id');
            $table->index('substance_id', 'idx_ecotox_files_substance_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecotox_files');
    }
};
