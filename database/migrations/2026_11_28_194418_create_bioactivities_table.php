<?php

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
        Schema::create('bioactivities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('substance_id')
                ->index()
                ->comment('NORMAN SusDat substance ID')
                ->constrained('susdat_substances');

            $table->text('data_source')
                ->nullable()
                ->comment('1 - Data source');

            $table->foreignId('data_protection_status_id')
                ->nullable()
                ->index()
                ->comment('2 - Data protection status')
                ->constrained('list_bioactivity_data_protection_statuses');

            $table->text('data_source_link')
                ->nullable()
                ->comment('3 - Data source link');

            $table->text('editor')
                ->nullable()
                ->comment('4 - Editor');

            $table->date('date')
                ->nullable()
                ->comment('5 - Date');

            $table->foreignId('trust_vote_id')
                ->nullable()
                ->index()
                ->comment('6 - Trust vote')
                ->constrained('list_bioactivity_trust_votes');

            $table->text('substance_name')
                ->nullable()
                ->comment('7 - Substance name');

            $table->text('cas_number')
                ->nullable()
                ->comment('8 - CAS Number');

            $table->foreignId('purity_id')
                ->nullable()
                ->index()
                ->comment('9 - Purity')
                ->constrained('list_bioactivity_purities');

            $table->foreignId('status_compound_id')
                ->nullable()
                ->index()
                ->comment('10 - Status compound')
                ->constrained('list_bioactivity_status_compounds');

            $table->foreignId('assay_name_id')
                ->nullable()
                ->index()
                ->comment('11 - Assay name')
                ->constrained('list_bioactivity_assay_names');

            $table->text('assay_name_other')
                ->nullable()
                ->comment('12 - Assay name (optional)');

            $table->text('assay_protocol_description')
                ->nullable()
                ->comment('13 - Assay protocol description (optional)');

            $table->text('cell_line_strain')
                ->nullable()
                ->comment('14 - Cell line/strain');

            $table->integer('exposure_duration')
                ->nullable()
                ->comment('15 - Exposure duration');

            $table->foreignId('unit_of_the_exposure_duration_id')
                ->nullable()
                ->index()
                ->comment('16 - Unit of the exposure duration')
                ->constrained(
                    'list_bioactivity_units_of_the_exposure_duration'
                );

            $table->foreignId('endpoint_id')
                ->nullable()
                ->index()
                ->comment('17 - Endpoint')
                ->constrained('list_bioactivity_endpoints');

            $table->text('endpoint_other')
                ->nullable()
                ->comment('18 - Endpoint (optional)');

            $table->foreignId('effect_concentration_qualifier_id')
                ->nullable()
                ->index()
                ->comment('19 - Effect concentration qualifier')
                ->constrained(
                    'list_bioactivity_effect_concentration_qualifiers'
                );

            $table->double('effect_concentration')
                ->nullable()
                ->comment('20 - Effect concentration');

            $table->foreignId('effect_concentration_unit_id')
                ->nullable()
                ->index()
                ->comment('21 - Effect concentration unit')
                ->constrained('list_bioactivity_effect_concentration_units');

            $table->foreignId('check_for_cytotoxicity_id')
                ->nullable()
                ->index()
                ->comment('22 - Check for cytotoxicity')
                ->constrained('list_bioactivity_check_for_cytotoxicities');

            $table->foreignId('which_statistical_method_was_used_id')
                ->nullable()
                ->index()
                ->comment('23 - Which statistical method was used?')
                ->constrained('list_bioactivity_statistical_methods_used');

            $table->foreignId('hit_call_id')
                ->nullable()
                ->index()
                ->comment('24 - Hit-call')
                ->constrained('list_bioactivity_hit_calls');

            $table->foreignId('protocol_used_id')
                ->nullable()
                ->index()
                ->comment('25 - Protocol used')
                ->constrained('list_bioactivity_protocols_used');

            $table->text('other_issues')
                ->nullable()
                ->comment('26 - Other issues (optional)');

            $table->text('title_of_publication')
                ->nullable()
                ->comment('27 - Title of Publication');

            $table->text('authors')
                ->nullable()
                ->comment('28 - Author(s)');

            $table->smallInteger('publication_year')
                ->nullable()
                ->comment('29 - Publication Year');

            $table->text('bibliographic_source')
                ->nullable()
                ->comment('30 - Bibliographic source');

            $table->text('solvent')
                ->nullable()
                ->comment('31 - Solvent');

            $table->text('solvent_concentration')
                ->nullable()
                ->comment('32 - Solvent concentration');

            $table->text('solvent_testing')
                ->nullable()
                ->comment('33 - Solvent testing');

            $table->text('test_medium')
                ->nullable()
                ->comment('34 - Test medium');

            $table->text('stock_solution')
                ->nullable()
                ->comment('35 - Stock solution');

            $table->text('nominal_concentrations_tested')
                ->nullable()
                ->comment('36 - Nominal concentrations tested');

            $table->text('unit')
                ->nullable()
                ->comment('37 - Unit');

            $table->text('number_of_test_concentrations')
                ->nullable()
                ->comment('38 - Number of test concentrations');

            $table->text('number_of_replicates_per_concentration')
                ->nullable()
                ->comment('39 - Number of replicates per concentration');

            $table->text('estimate_of_variability')
                ->nullable()
                ->comment('40 - Estimate of variability');

            $table->decimal('test_ph', 6, 4)
                ->nullable()
                ->comment('41 - Test pH');

            $table->decimal('test_temperature', 5, 2)
                ->nullable()
                ->comment('42 - Test temperature');

            $table->text('method_to_check_for_cytotoxicity')
                ->nullable()
                ->comment('43 - Method to check for cytotoxicity');

            $table->foreignId('hit_call_quality_id')
                ->nullable()
                ->index()
                ->comment('44 - Hit Call quality')
                ->constrained('list_bioactivity_hit_call_qualities');

            $table->text('type_of_test_vessel')
                ->nullable()
                ->comment('45 - Type of test vessel');

            $table->integer('cell_density')
                ->nullable()
                ->comment('46 - Cell Density');

            $table->text('cell_density_unit')
                ->nullable()
                ->comment('47 - Cell Density Unit');

            $table->double('slope_of_the_dose_response_curve')
                ->nullable()
                ->comment('48 - Slope of the dose response curve');

            $table->double('sd_of_the_slope_in_the_dose_response_curve')
                ->nullable()
                ->comment('49 - SD of the slope in the dose response curve');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bioactivities');
    }
};
