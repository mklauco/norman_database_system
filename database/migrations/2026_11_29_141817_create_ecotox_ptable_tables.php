<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The five legacy PNEC derivation lookup tables (ecotox.ptable_header, ptable_value, ptable_value_af,
 * ptable_value_pnec_type, ptable_value_region); no data written.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ecotox_ptable_header', function (Blueprint $table): void {
            $table->id();
            $table->integer('ptab_id');
            $table->string('ptab_group', 255)->nullable()->default(null);
            $table->string('ptab_h', 255)->nullable()->default(null);
            $table->smallInteger('ptab_edit');
            $table->string('ptab_type', 255)->nullable()->default(null);
            $table->text('ptab_name')->nullable()->default(null);
            $table->text('ptab_description')->nullable()->default(null);
            $table->string('ptab_mandatory_upload', 255)->nullable()->default(null);
            $table->integer('tab_id');
            $table->string('ptab_mandatory_pnec_derivation', 255)->nullable()->default(null);
            $table->string('ptab_edit_pnec_derivation', 255)->nullable()->default(null);
            $table->text('ptab_pnec_derivation')->nullable()->default(null);
            $table->smallInteger('ptab_order');
            $table->smallInteger('ptab_order_pnec_derivation');
            $table->smallInteger('p_tab_show');
            $table->timestamps();
            $table->softDeletes();

            $table->unique('ptab_id', 'uq_ecotox_ptable_header_ptab_id');
        });

        Schema::create('ecotox_ptable_value', function (Blueprint $table): void {
            $table->id();
            $table->integer('pval_id');
            $table->integer('ptab_id');
            $table->text('pval_value')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique('pval_id', 'uq_ecotox_ptable_value_pval_id');
            $table->index('ptab_id', 'idx_ecotox_ptable_value_ptab_id');
        });

        Schema::create('ecotox_ptable_value_af', function (Blueprint $table): void {
            $table->id();
            $table->string('pnec_type_qualifier', 50)->nullable()->default(null);
            $table->integer('AF');
            $table->timestamps();
            $table->softDeletes();

            $table->index('pnec_type_qualifier', 'idx_ecotox_ptable_value_af_qualifier');
        });

        Schema::create('ecotox_ptable_value_pnec_type', function (Blueprint $table): void {
            $table->id();
            $table->string('pnec_type', 50);
            $table->string('pnec_type_qualifier', 50)->nullable()->default(null);
            $table->string('matrix_habitat', 50)->nullable()->default(null);
            $table->string('institution', 50)->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique('pnec_type', 'uq_ecotox_ptable_value_pnec_type_pnec_type');
        });

        Schema::create('ecotox_ptable_value_region', function (Blueprint $table): void {
            $table->id();
            $table->string('institution', 100);
            $table->text('country_or_region')->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();

            $table->unique('institution', 'uq_ecotox_ptable_value_region_institution');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecotox_ptable_value_region');
        Schema::dropIfExists('ecotox_ptable_value_pnec_type');
        Schema::dropIfExists('ecotox_ptable_value_af');
        Schema::dropIfExists('ecotox_ptable_value');
        Schema::dropIfExists('ecotox_ptable_header');
    }
};
