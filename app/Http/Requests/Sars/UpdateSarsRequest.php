<?php

declare(strict_types=1);

namespace App\Http\Requests\Sars;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateSarsRequest extends FormRequest
{
    /**
     * Unauthorized users are redirected with a flash message by failedAuthorization().
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('sars'));
    }

    protected function failedAuthorization(): never
    {
        session()->flash('error', 'You do not have permission to update SARS records.');

        throw new HttpResponseException(redirect()->route('sars.search.search'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'type_of_data' => ['nullable', 'string', 'max:255'],
            'data_provider' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'address_of_contact' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'string', 'max:255'],
            'laboratory' => ['nullable', 'string', 'max:255'],
            'name_of_country' => ['nullable', 'string', 'max:255'],
            'name_of_city' => ['nullable', 'string', 'max:255'],
            'station_name' => ['nullable', 'string', 'max:255'],
            'national_code' => ['nullable', 'string', 'max:255'],
            'relevant_ec_code_wise' => ['nullable', 'string', 'max:255'],
            'relevant_ec_code_other' => ['nullable', 'string', 'max:255'],
            'other_code' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:255'],
            'longitude' => ['nullable', 'string', 'max:255'],
            'altitude' => ['nullable', 'string', 'max:255'],
            'design_capacity' => ['nullable', 'string', 'max:255'],
            'population_served' => ['nullable', 'string', 'max:255'],
            'catchment_size' => ['nullable', 'string', 'max:255'],
            'gdp' => ['nullable', 'string', 'max:255'],
            'people_positive' => ['nullable', 'string', 'max:255'],
            'people_recovered' => ['nullable', 'string', 'max:255'],
            'people_positive_past' => ['nullable', 'string', 'max:255'],
            'people_recovered_past' => ['nullable', 'string', 'max:255'],
            'sample_matrix' => ['nullable', 'string', 'max:255'],
            'sample_from_year' => ['nullable', 'integer', 'between:1900,2100'],
            'sample_from_month' => ['nullable', 'integer', 'between:1,12'],
            'sample_from_day' => ['nullable', 'integer', 'between:1,31'],
            'sample_from_hour' => ['nullable', 'string', 'max:255'],
            'type_of_sample' => ['nullable', 'string', 'max:255'],
            'type_of_composite_sample' => ['nullable', 'string', 'max:255'],
            'sample_interval' => ['nullable', 'string', 'max:255'],
            'flow_total' => ['nullable', 'string', 'max:255'],
            'flow_minimum' => ['nullable', 'string', 'max:255'],
            'flow_maximum' => ['nullable', 'string', 'max:255'],
            'temperature' => ['nullable', 'string', 'max:255'],
            'cod' => ['nullable', 'string', 'max:255'],
            'total_n_nh4_n' => ['nullable', 'string', 'max:255'],
            'tss' => ['nullable', 'string', 'max:255'],
            'dry_weather_conditions' => ['nullable', 'string', 'max:255'],
            'last_rain_event' => ['nullable', 'string', 'max:255'],
            'associated_phenotype' => ['nullable', 'string', 'max:255'],
            'genetic_marker' => ['nullable', 'string', 'max:255'],
            'date_of_sample_preparation' => ['nullable', 'string', 'max:255'],
            'storage_of_sample' => ['nullable', 'string', 'max:255'],
            'volume_of_sample' => ['nullable', 'string', 'max:255'],
            'internal_standard_used1' => ['nullable', 'string', 'max:255'],
            'method_used_for_sample_preparation' => ['nullable', 'string', 'max:255'],
            'date_of_rna_extraction' => ['nullable', 'string', 'max:255'],
            'method_used_for_rna_extraction' => ['nullable', 'string', 'max:255'],
            'internal_standard_used2' => ['nullable', 'string', 'max:255'],
            'rna1' => ['nullable', 'string', 'max:255'],
            'rna2' => ['nullable', 'string', 'max:255'],
            'replicates1' => ['nullable', 'string', 'max:255'],
            'analytical_method_type' => ['nullable', 'string', 'max:255'],
            'analytical_method_type_other' => ['nullable', 'string', 'max:255'],
            'date_of_analysis' => ['nullable', 'string', 'max:255'],
            'lod1' => ['nullable', 'string', 'max:255'],
            'lod2' => ['nullable', 'string', 'max:255'],
            'loq1' => ['nullable', 'string', 'max:255'],
            'loq2' => ['nullable', 'string', 'max:255'],
            'uncertainty_of_the_quantification' => ['nullable', 'string', 'max:255'],
            'efficiency' => ['nullable', 'string', 'max:255'],
            'rna3' => ['nullable', 'string', 'max:255'],
            'pos_control_used' => ['nullable', 'string', 'max:255'],
            'replicates2' => ['nullable', 'string', 'max:255'],
            'ct' => ['nullable', 'string', 'max:255'],
            'gene1' => ['nullable', 'string', 'max:255'],
            'gene2' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sample_from_year.between' => 'Sample From Year must be between 1900 and 2100.',
            'sample_from_month.between' => 'Sample From Month must be between 1 and 12.',
            'sample_from_day.between' => 'Sample From Day must be between 1 and 31.',
        ];
    }
}
