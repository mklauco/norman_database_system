<x-app-layout>
  <x-slot name="header">
    @include('sars.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          
          @if(session('success'))
            <div class="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-sm">
              {{ session('success') }}
            </div>
          @endif

          @if ($errors->any())
            <div class="mb-4 border border-red-400 bg-red-50 p-4" role="alert">
              <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                  <li>{{ $error }}</li>
                @endforeach
              </ul>
            </div>
          @endif

                      <div class="mb-6 flex justify-between items-center">
              <h3 class="text-lg font-semibold text-gray-800">Edit Record ID: {{ $sars->id }}</h3>
              <div class="flex space-x-2">
                <a href="{{ route('sars.search.show', $sars->id) }}" class="link-lime">
                  <i class="fas fa-eye mr-1"></i> View
                </a>
                <a href="{{ route('sars.search.search') }}" class="link-lime">
                  <i class="fas fa-arrow-left mr-1"></i> Back to Search
                </a>
              </div>
            </div>

          <form method="POST" action="{{ route('sars.search.update', $sars->id) }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="overflow-x-auto">
              <table class="table-standard">
                <tbody>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Type of Data</td>
                    <td class="p-2">
                      <input type="text" name="type_of_data" value="{{ old('type_of_data', $sars->type_of_data) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Data Provider</td>
                    <td class="p-2">
                      <input type="text" name="data_provider" value="{{ old('data_provider', $sars->data_provider) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Contact Person</td>
                    <td class="p-2">
                      <input type="text" name="contact_person" value="{{ old('contact_person', $sars->contact_person) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Address of Contact</td>
                    <td class="p-2">
                      <input type="text" name="address_of_contact" value="{{ old('address_of_contact', $sars->address_of_contact) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Email</td>
                    <td class="p-2">
                      <input type="email" name="email" value="{{ old('email', $sars->email) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Laboratory</td>
                    <td class="p-2">
                      <input type="text" name="laboratory" value="{{ old('laboratory', $sars->laboratory) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Country</td>
                    <td class="p-2">
                      <input type="text" name="name_of_country" value="{{ old('name_of_country', $sars->name_of_country) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">City</td>
                    <td class="p-2">
                      <input type="text" name="name_of_city" value="{{ old('name_of_city', $sars->name_of_city) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Station Name</td>
                    <td class="p-2">
                      <input type="text" name="station_name" value="{{ old('station_name', $sars->station_name) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">National Code</td>
                    <td class="p-2">
                      <input type="text" name="national_code" value="{{ old('national_code', $sars->national_code) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Relevant EC Code (WISE)</td>
                    <td class="p-2">
                      <input type="text" name="relevant_ec_code_wise" value="{{ old('relevant_ec_code_wise', $sars->relevant_ec_code_wise) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Relevant EC Code (Other)</td>
                    <td class="p-2">
                      <input type="text" name="relevant_ec_code_other" value="{{ old('relevant_ec_code_other', $sars->relevant_ec_code_other) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Other Code</td>
                    <td class="p-2">
                      <input type="text" name="other_code" value="{{ old('other_code', $sars->other_code) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Latitude</td>
                    <td class="p-2">
                      <input type="text" name="latitude" value="{{ old('latitude', $sars->latitude) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Longitude</td>
                    <td class="p-2">
                      <input type="text" name="longitude" value="{{ old('longitude', $sars->longitude) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Altitude</td>
                    <td class="p-2">
                      <input type="text" name="altitude" value="{{ old('altitude', $sars->altitude) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Design Capacity</td>
                    <td class="p-2">
                      <input type="text" name="design_capacity" value="{{ old('design_capacity', $sars->design_capacity) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Population Served</td>
                    <td class="p-2">
                      <input type="text" name="population_served" value="{{ old('population_served', $sars->population_served) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Catchment Size</td>
                    <td class="p-2">
                      <input type="text" name="catchment_size" value="{{ old('catchment_size', $sars->catchment_size) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">GDP</td>
                    <td class="p-2">
                      <input type="text" name="gdp" value="{{ old('gdp', $sars->gdp) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">People Positive</td>
                    <td class="p-2">
                      <input type="text" name="people_positive" value="{{ old('people_positive', $sars->people_positive) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">People Recovered</td>
                    <td class="p-2">
                      <input type="text" name="people_recovered" value="{{ old('people_recovered', $sars->people_recovered) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">People Positive Past</td>
                    <td class="p-2">
                      <input type="text" name="people_positive_past" value="{{ old('people_positive_past', $sars->people_positive_past) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">People Recovered Past</td>
                    <td class="p-2">
                      <input type="text" name="people_recovered_past" value="{{ old('people_recovered_past', $sars->people_recovered_past) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Sample Matrix</td>
                    <td class="p-2">
                      <input type="text" name="sample_matrix" value="{{ old('sample_matrix', $sars->sample_matrix) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Sample From Year</td>
                    <td class="p-2">
                      <input type="number" name="sample_from_year" value="{{ old('sample_from_year', $sars->sample_from_year) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Sample From Month</td>
                    <td class="p-2">
                      <input type="number" name="sample_from_month" value="{{ old('sample_from_month', $sars->sample_from_month) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Sample From Day</td>
                    <td class="p-2">
                      <input type="number" name="sample_from_day" value="{{ old('sample_from_day', $sars->sample_from_day) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Sample From Hour</td>
                    <td class="p-2">
                      <input type="text" name="sample_from_hour" value="{{ old('sample_from_hour', $sars->sample_from_hour) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Type of Sample</td>
                    <td class="p-2">
                      <input type="text" name="type_of_sample" value="{{ old('type_of_sample', $sars->type_of_sample) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Type of Composite Sample</td>
                    <td class="p-2">
                      <input type="text" name="type_of_composite_sample" value="{{ old('type_of_composite_sample', $sars->type_of_composite_sample) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Sample Interval</td>
                    <td class="p-2">
                      <input type="text" name="sample_interval" value="{{ old('sample_interval', $sars->sample_interval) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Flow Total</td>
                    <td class="p-2">
                      <input type="text" name="flow_total" value="{{ old('flow_total', $sars->flow_total) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Flow Minimum</td>
                    <td class="p-2">
                      <input type="text" name="flow_minimum" value="{{ old('flow_minimum', $sars->flow_minimum) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Flow Maximum</td>
                    <td class="p-2">
                      <input type="text" name="flow_maximum" value="{{ old('flow_maximum', $sars->flow_maximum) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Temperature</td>
                    <td class="p-2">
                      <input type="text" name="temperature" value="{{ old('temperature', $sars->temperature) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">COD</td>
                    <td class="p-2">
                      <input type="text" name="cod" value="{{ old('cod', $sars->cod) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Total N / NH4-N</td>
                    <td class="p-2">
                      <input type="text" name="total_n_nh4_n" value="{{ old('total_n_nh4_n', $sars->total_n_nh4_n) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">TSS</td>
                    <td class="p-2">
                      <input type="text" name="tss" value="{{ old('tss', $sars->tss) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Dry Weather Conditions</td>
                    <td class="p-2">
                      <input type="text" name="dry_weather_conditions" value="{{ old('dry_weather_conditions', $sars->dry_weather_conditions) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Last Rain Event</td>
                    <td class="p-2">
                      <input type="text" name="last_rain_event" value="{{ old('last_rain_event', $sars->last_rain_event) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Associated Phenotype</td>
                    <td class="p-2">
                      <input type="text" name="associated_phenotype" value="{{ old('associated_phenotype', $sars->associated_phenotype) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Genetic Marker</td>
                    <td class="p-2">
                      <input type="text" name="genetic_marker" value="{{ old('genetic_marker', $sars->genetic_marker) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Date of Sample Preparation</td>
                    <td class="p-2">
                      <input type="text" name="date_of_sample_preparation" value="{{ old('date_of_sample_preparation', $sars->date_of_sample_preparation) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Storage of Sample</td>
                    <td class="p-2">
                      <input type="text" name="storage_of_sample" value="{{ old('storage_of_sample', $sars->storage_of_sample) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Volume of Sample</td>
                    <td class="p-2">
                      <input type="text" name="volume_of_sample" value="{{ old('volume_of_sample', $sars->volume_of_sample) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Internal Standard Used 1</td>
                    <td class="p-2">
                      <input type="text" name="internal_standard_used1" value="{{ old('internal_standard_used1', $sars->internal_standard_used1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Method Used for Sample Preparation</td>
                    <td class="p-2">
                      <input type="text" name="method_used_for_sample_preparation" value="{{ old('method_used_for_sample_preparation', $sars->method_used_for_sample_preparation) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Date of RNA Extraction</td>
                    <td class="p-2">
                      <input type="text" name="date_of_rna_extraction" value="{{ old('date_of_rna_extraction', $sars->date_of_rna_extraction) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Method Used for RNA Extraction</td>
                    <td class="p-2">
                      <input type="text" name="method_used_for_rna_extraction" value="{{ old('method_used_for_rna_extraction', $sars->method_used_for_rna_extraction) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Internal Standard Used 2</td>
                    <td class="p-2">
                      <input type="text" name="internal_standard_used2" value="{{ old('internal_standard_used2', $sars->internal_standard_used2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">RNA 1</td>
                    <td class="p-2">
                      <input type="text" name="rna1" value="{{ old('rna1', $sars->rna1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">RNA 2</td>
                    <td class="p-2">
                      <input type="text" name="rna2" value="{{ old('rna2', $sars->rna2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Replicates 1</td>
                    <td class="p-2">
                      <input type="text" name="replicates1" value="{{ old('replicates1', $sars->replicates1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Analytical Method Type</td>
                    <td class="p-2">
                      <input type="text" name="analytical_method_type" value="{{ old('analytical_method_type', $sars->analytical_method_type) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Analytical Method Type Other</td>
                    <td class="p-2">
                      <input type="text" name="analytical_method_type_other" value="{{ old('analytical_method_type_other', $sars->analytical_method_type_other) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Date of Analysis</td>
                    <td class="p-2">
                      <input type="text" name="date_of_analysis" value="{{ old('date_of_analysis', $sars->date_of_analysis) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">LoD 1</td>
                    <td class="p-2">
                      <input type="text" name="lod1" value="{{ old('lod1', $sars->lod1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">LoD 2</td>
                    <td class="p-2">
                      <input type="text" name="lod2" value="{{ old('lod2', $sars->lod2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">LoQ 1</td>
                    <td class="p-2">
                      <input type="text" name="loq1" value="{{ old('loq1', $sars->loq1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">LoQ 2</td>
                    <td class="p-2">
                      <input type="text" name="loq2" value="{{ old('loq2', $sars->loq2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Uncertainty of the Quantification</td>
                    <td class="p-2">
                      <input type="text" name="uncertainty_of_the_quantification" value="{{ old('uncertainty_of_the_quantification', $sars->uncertainty_of_the_quantification) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Efficiency</td>
                    <td class="p-2">
                      <input type="text" name="efficiency" value="{{ old('efficiency', $sars->efficiency) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">RNA 3</td>
                    <td class="p-2">
                      <input type="text" name="rna3" value="{{ old('rna3', $sars->rna3) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Pos Control Used</td>
                    <td class="p-2">
                      <input type="text" name="pos_control_used" value="{{ old('pos_control_used', $sars->pos_control_used) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Replicates 2</td>
                    <td class="p-2">
                      <input type="text" name="replicates2" value="{{ old('replicates2', $sars->replicates2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Ct #</td>
                    <td class="p-2">
                      <input type="text" name="ct" value="{{ old('ct', $sars->ct) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Gene 1</td>
                    <td class="p-2">
                      <input type="text" name="gene1" value="{{ old('gene1', $sars->gene1) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-100">
                    <td class="p-2 font-semibold">Gene 2</td>
                    <td class="p-2">
                      <input type="text" name="gene2" value="{{ old('gene2', $sars->gene2) }}" class="form-text">
                    </td>
                  </tr>
                  <tr class="bg-slate-200">
                    <td class="p-2 font-semibold">Comment</td>
                    <td class="p-2">
                      <textarea name="comment" rows="3" class="form-text">{{ old('comment', $sars->comment) }}</textarea>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="flex justify-end space-x-3 pt-6 border-t border-gray-200">
              <a href="{{ route('sars.search.show', $sars->id) }}" class="btn-clear">
                <i class="fas fa-times mr-1"></i> Cancel
              </a>
              <button type="submit" class="btn-submit">
                <i class="fas fa-save mr-1"></i> Update Record
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
