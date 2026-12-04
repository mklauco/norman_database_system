<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('list_bioactivity_assay_names', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('assay_effect_class');
            $table->string('assay_effect_type')->index();
            $table->string('assay_taxonomic_group');
            $table->string('assay_endpoint');
            $table->smallInteger('assay_order');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_check_for_cytotoxicities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_chemical_adverse_effects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('substance_id')->constrained('susdat_substances');
            $table->string('chemical_adverse_effect_endpoint_in_source');
            $table->string('chemical_adverse_effect_endpoint');
            $table->string('chemical_adverse_effect_source');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_unique_chemical_adverse_effects', function (Blueprint $table) {
            $table->foreignId('substance_id')
                ->primary()
                ->constrained('susdat_substances');
            $table->string('chemical_adverse_effect_endpoint');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_data_protection_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_effect_concentration_qualifiers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_effect_concentration_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->smallInteger('endpoint_order');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_hit_calls', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_hit_call_qualities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_protocols_used', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_purities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_status_compounds', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_trust_votes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_units_of_the_exposure_duration', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('list_bioactivity_statistical_methods_used', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('list_bioactivity_statistical_methods_used');
        Schema::dropIfExists('list_bioactivity_units_of_the_exposure_duration');
        Schema::dropIfExists('list_bioactivity_trust_votes');
        Schema::dropIfExists('list_bioactivity_status_compounds');
        Schema::dropIfExists('list_bioactivity_purities');
        Schema::dropIfExists('list_bioactivity_protocols_used');
        Schema::dropIfExists('list_bioactivity_hit_call_qualities');
        Schema::dropIfExists('list_bioactivity_hit_calls');
        Schema::dropIfExists('list_bioactivity_endpoints');
        Schema::dropIfExists('list_bioactivity_effect_concentration_units');
        Schema::dropIfExists('list_bioactivity_effect_concentration_qualifiers');
        Schema::dropIfExists('list_bioactivity_data_protection_statuses');
        Schema::dropIfExists('list_bioactivity_unique_chemical_adverse_effects');
        Schema::dropIfExists('list_bioactivity_chemical_adverse_effects');
        Schema::dropIfExists('list_bioactivity_check_for_cytotoxicities');
        Schema::dropIfExists('list_bioactivity_assay_names');
    }
};
