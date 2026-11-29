<?php

declare(strict_types=1);

namespace App\Services\Bioactivity;

use App\Models\Bioactivity\Bioactivity;

class BioactivityRecordFormatter
{
    /**
     * @return list<string>
     */
    public function relations(): array
    {
        return [
            'substance', 'dataProtectionStatus', 'trustVote', 'purity', 'statusCompound',
            'assayName', 'exposureDurationUnit', 'endpoint', 'effectConcentrationQualifier',
            'effectConcentrationUnit', 'checkForCytotoxicity', 'statisticalMethodUsed',
            'hitCall', 'protocolUsed', 'hitCallQuality',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function sections(Bioactivity $bioactivity): array
    {
        $listValue = static function (string $relation, string $foreignKey) use ($bioactivity): ?string {
            return $bioactivity->{$relation}?->name
                ?? ($bioactivity->{$foreignKey} === null ? null : 'Unknown (ID '.$bioactivity->{$foreignKey}.')');
        };

        return [
            'Record and data source' => [
                'Record ID' => $bioactivity->id,
                'Data source' => $bioactivity->data_source,
                'Data protection status' => $listValue('dataProtectionStatus', 'data_protection_status_id'),
                'Data source link' => $bioactivity->data_source_link,
                'Editor' => $bioactivity->editor,
                'Date' => $bioactivity->date,
                'Trust vote' => $listValue('trustVote', 'trust_vote_id'),
            ],
            'Substance' => [
                'Substance ID' => $bioactivity->substance?->prefixed_code
                    ?? ($bioactivity->substance_id === null ? null : 'Unknown (ID '.$bioactivity->substance_id.')'),
                'Substance name' => $bioactivity->substance_name,
                'CAS number' => $bioactivity->cas_number,
                'Purity' => $listValue('purity', 'purity_id'),
                'Status compound' => $listValue('statusCompound', 'status_compound_id'),
            ],
            'Assay and exposure' => [
                'Assay name' => $listValue('assayName', 'assay_name_id'),
                'Assay name (other)' => $bioactivity->assay_name_other,
                'Assay protocol description' => $bioactivity->assay_protocol_description,
                'Cell line / strain' => $bioactivity->cell_line_strain,
                'Exposure duration' => $bioactivity->exposure_duration,
                'Exposure duration unit' => $listValue('exposureDurationUnit', 'unit_of_the_exposure_duration_id'),
                'Protocol used' => $listValue('protocolUsed', 'protocol_used_id'),
            ],
            'Effects and results' => [
                'Endpoint' => $listValue('endpoint', 'endpoint_id'),
                'Endpoint (other)' => $bioactivity->endpoint_other,
                'Effect concentration qualifier' => $listValue('effectConcentrationQualifier', 'effect_concentration_qualifier_id'),
                'Effect concentration' => $bioactivity->effect_concentration,
                'Effect concentration unit' => $listValue('effectConcentrationUnit', 'effect_concentration_unit_id'),
                'Check for cytotoxicity' => $listValue('checkForCytotoxicity', 'check_for_cytotoxicity_id'),
                'Method to check for cytotoxicity' => $bioactivity->method_to_check_for_cytotoxicity,
                'Statistical method used' => $listValue('statisticalMethodUsed', 'which_statistical_method_was_used_id'),
                'Hit call' => $listValue('hitCall', 'hit_call_id'),
                'Hit call quality' => $listValue('hitCallQuality', 'hit_call_quality_id'),
                'Estimate of variability' => $bioactivity->estimate_of_variability,
                'Slope of the dose response curve' => $bioactivity->slope_of_the_dose_response_curve,
                'SD of the slope in the dose response curve' => $bioactivity->sd_of_the_slope_in_the_dose_response_curve,
                'Other issues' => $bioactivity->other_issues,
            ],
            'Test conditions' => [
                'Solvent' => $bioactivity->solvent,
                'Solvent concentration' => $bioactivity->solvent_concentration,
                'Solvent testing' => $bioactivity->solvent_testing,
                'Test medium' => $bioactivity->test_medium,
                'Stock solution' => $bioactivity->stock_solution,
                'Nominal concentrations tested' => $bioactivity->nominal_concentrations_tested,
                'Unit' => $bioactivity->unit,
                'Number of test concentrations' => $bioactivity->number_of_test_concentrations,
                'Number of replicates per concentration' => $bioactivity->number_of_replicates_per_concentration,
                'Test pH' => $bioactivity->test_ph,
                'Test temperature' => $bioactivity->test_temperature,
                'Type of test vessel' => $bioactivity->type_of_test_vessel,
                'Cell density' => $bioactivity->cell_density,
                'Cell density unit' => $bioactivity->cell_density_unit,
            ],
            'Publication' => [
                'Title of publication' => $bioactivity->title_of_publication,
                'Authors' => $bioactivity->authors,
                'Publication year' => $bioactivity->publication_year,
                'Bibliographic source' => $bioactivity->bibliographic_source,
            ],
            'Record timestamps' => [
                'Created at' => $bioactivity->created_at?->format('Y-m-d H:i:s'),
                'Updated at' => $bioactivity->updated_at?->format('Y-m-d H:i:s'),
            ],
        ];
    }
}
