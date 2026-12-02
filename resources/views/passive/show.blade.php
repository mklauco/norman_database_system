@php
  $m = $passive;
  $am = $passive->analyticalMethod;
  $org = $passive->organisation;
  $substance = $passive->substance;

  $number = function ($value): string {
      if (! is_numeric($value)) {
          return (string) $value;
      }
      $formatted = rtrim(rtrim(number_format((float) $value, 12, '.', ' '), '0'), '.');
      return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
  };

  $samplingDate = null;
  if ($m->date_sampling_start_day && $m->date_sampling_start_month && $m->date_sampling_start_year) {
      $samplingDate = $m->date_sampling_start_day . '.' . $m->date_sampling_start_month . '.' . $m->date_sampling_start_year;
  } elseif ($m->date_sampling_start_month && $m->date_sampling_start_year) {
      $samplingDate = $m->date_sampling_start_month . '/' . $m->date_sampling_start_year;
  } elseif ($m->date_sampling_start_year) {
      $samplingDate = (string) $m->date_sampling_start_year;
  }

  $timeOfAnalysis = $m->time_of_analysis ? $m->time_of_analysis->format('H:i:s') : null;
  $timeOfAnalysis = $timeOfAnalysis === '00:00:00' ? null : $timeOfAnalysis;

  $unit = filled($am?->am_unit) ? ' [' . $am->am_unit . ']' : '';

  // Legacy layout: four headings, one label/value table each. Items: [label, value, kind?]; ['sub', title]; ['map'].
  $sections = [];

  $sections['SAMPLE - BASIC DATA'] = [
      ['Name of country', $m->country?->name],
      ['Name of other country (trans-boundary sites)', $lookups['country_other']],
      ['Station Name', $m->station_name],
      ['Short sample code', $m->short_sample_code],
      ['Sample code', $m->sample_code],
      ['Provider\'s code', $m->provider_code],
      ['Station - national code', $m->national_code],
      ['Station - Relevant EC code WISE', $m->code_ec_wise],
      ['Station - Relevant EC code - other', $m->code_ec_other],
      ['Other station code', $m->code_other],
      ['Specific locations', $m->specific_locations],
      ['Latitude', $m->latitude_decimal],
      ['Longitude', $m->longitude_decimal],
      ['map'],
      ['Precision of coordinates', $lookups['precision']],
      ['Altitude [m]', $m->altitude],
      ['Proxy pressures', $lookups['proxy']],
      ['Other', $m->dpr_other],
      ['Passive sampling stretch', $m->ds_passive_sampling_stretch],
      ['Stretch start and end', $m->ds_stretch_start_and_end],
      ['Longitude Start-point', $m->ds_longitude_start_point_decimal],
      ['Latitude Start-point', $m->ds_latitude_start_point_decimal],
      ['Longitude End-point', $m->ds_longitude_end_point_decimal],
      ['Latitude End-point', $m->ds_latitude_end_point_decimal],
      ['Precision of coordinates', $lookups['ds_precision']],
      ['Altitude [m]', $m->ds_altitude],
      ['Proxy pressures', $lookups['ds_proxy']],
      ['Other', $m->ds_dpr_other],
      ['Sample matrix', $lookups['matrix']],
      ['Other', $m->matrix_other],
      ['Type of sampling', $lookups['type_sampling']],
      ['Other', $m->type_sampling_other],
      ['Passive sampler', $lookups['passive_sampler']],
      ['Other', $m->passive_sampler_other],
      ['Sampler type', $lookups['sampler_type']],
      ['Other', $m->sampler_type_other],
      ['Sampler mass [g]', $m->sampler_mass],
      ['Sampler surface area [cm²]', $m->sampler_surface_area],
      ['Date of sampling start', $samplingDate],
      ['Exposure time - days', $m->exposure_time_days],
      ['Exposure time - hours', $m->exposure_time_hours],
      ['Date of Analysis', $m->date_of_analysis?->format('d.m.Y')],
      ['Time of Analysis', $timeOfAnalysis],
      ['Name of river / estuary / lake / reservoir / sea', $m->name],
      ['River Basin / Sea Region Name', $lookups['basin']],
      ['Other', $m->basin_name_other],
      ['Type of data source', $lookups['data_source_type']],
      ['Other', $m->dts_other],
      ['Type of monitoring', $lookups['monitoring_type']],
      ['Other', $m->dtm_other],
      ['Title of project, reference - website/DOI/etc.', $m->title_of_project],
      ['pH', $m->ph],
      ['Temperature [°C]', $m->temperature],
      ['SPM conc. [mg/l]', $m->spm_conc],
      ['Salinity [psu]', $m->salinity],
      ['DOC [mg/l]', $m->doc],
      ['Hardness', $m->hardness],
      ['O2 [mg/l]', $m->o2_1],
      ['O2 [%]', $m->o2_2],
      ['BOD5 [mg/l]', $m->bod5],
      ['H2S [mg/l]', $m->h2s],
      ['P(PO4) [mg/l]', $m->p_po4],
      ['N(NO2) [mg/l]', $m->n_no2],
      ['TSS [mg/l]', $m->tss],
      ['P total [mg/l]', $m->p_total],
      ['N (NO3) [mg/l]', $m->n_no3],
      ['N total [mg/l]', $m->n_total],
      ['Remark 1', $m->remark_1],
      ['Remark 2', $m->remark_2],
  ];

  $sections['ANALYTICAL RESULTS'] = [
      ['Concentration', $lookups['concentration']],
      ['Individual Value Concentration [' . $m->unit . ']', $m->concentration_value ? $number($m->concentration_value) : null],
      ['sub', 'Compound'],
      ['NORMAN Substance name', $substance?->name, 'substance'],
      ['NORMAN Substance ID', $substance ? 'NS' . $substance->code : null, 'substance-mono'],
      ['StdInChIKey', $substance?->stdinchikey, 'mono'],
      ['CAS No.', $substance?->cas_number],
  ];

  $sections['ANALYTICAL METHODS'] = [
      ['Limit of Detection (LoD)' . $unit, filled($am?->am_detection_limit) ? $number($am->am_detection_limit) : null],
      ['Limit of Quantification (LoQ)' . $unit, filled($am?->am_quantification_limit) ? $number($am->am_quantification_limit) : null],
      ['Analytical method name', filled($am?->dam_other) ? $am->dam_other : null],
      ['Sample preparation method', filled($am?->dpm_other) ? $am->dpm_other : $lookups['preparation']],
      ['Has standardised analytical method been used?', filled($am?->dsm_other) ? $am->dsm_other : $lookups['standardised']],
      ['Number', $am?->dsm_number],
      ['Has the used method been validated according to one of the below protocols?', $lookups['protocol']],
      ['Have the results been corrected for extraction recovery?', $am?->am_extraction_recovery_correction],
      ['Was a field blank checked?', $am?->am_field_blank_check],
      ['Is the laboratory accredited according to ISO 17025?', $am?->am_lab_iso17025],
      ['Is the laboratory accredited for the given analyte?', $am?->am_lab_accredited],
      ['Does the laboratory participate in interlaboratory studies for the given determinand?', $am?->am_interlab_studies],
      ['Summary of performance of the laboratory in interlaboratory studies for the given determinand', $am?->am_interlab_summary],
      ['Are control charts recorded for the given determinand?', $am?->am_control_charts],
      ['Are the data controlled by a competent authority (apart from accreditation bodies)?', $am?->am_authority_control],
      ['Remarks', $am?->am_remark],
  ];

  $sections['DATA SOURCE INFORMATION'] = [
      ['sub', 'Organisation'],
      ['Name', $org?->org_name],
      ['City', $org?->org_city],
      ['Country', $org?->org_country],
      ['sub', 'Laboratory'],
      ['Name', $org?->org_lab1_name],
      ['City', $org?->org_lab1_city],
      ['Country', $org?->org_lab1_country],
      ['sub', 'Contact person'],
      ['Family name', $org?->org_family_name],
      ['First name(s)', $org?->org_first_name],
      ['E-mail', $org?->org_email],
      ['sub', 'Laboratory #2'],
      ['Name', $org?->org_lab2_name],
      ['City', $org?->org_lab2_city],
      ['Country', $org?->org_lab2_country],
  ];

  $isShown = fn ($value): bool => $value !== null && $value !== '' && $value !== '0' && $value !== 0 && $value !== 0.0;

  $hasMap = is_numeric($m->latitude_decimal) && is_numeric($m->longitude_decimal);
@endphp

<x-app-layout>
  <x-slot name="header">
    @include('passive.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          {{-- Notification Banner --}}
          <div class="mb-6 bg-sky-50 border-l-4 border-sky-500 p-4 rounded-r-lg">
            <div class="flex items-center">
              <div class="shrink-0">
                <i class="fas fa-info-circle text-sky-500 text-lg"></i>
              </div>
              <div class="ml-3">
                <p class="text-sm text-sky-700">
                  <strong>Note:</strong> This record is displayed in a new browser tab.
                  To return to your search results, please switch to the previous tab instead of using the "Search" link in the navigation bar. You may use keystroke <span class="font-mono">CTRL+SHIFT+TAB</span>.
                </p>
              </div>
            </div>
          </div>

          @foreach ($sections as $title => $items)
            @php
              $rows = [];
              $pendingSub = null;
              foreach ($items as $item) {
                  if ($item[0] === 'sub') {
                      $pendingSub = $item[1];
                  } elseif ($item[0] === 'map') {
                      if ($hasMap) {
                          $rows[] = ['map'];
                      }
                  } elseif ($isShown($item[1])) {
                      if ($pendingSub !== null) {
                          $rows[] = ['sub', $pendingSub];
                          $pendingSub = null;
                      }
                      $rows[] = $item;
                  }
              }
              $hasData = collect($rows)->contains(fn ($row) => ! in_array($row[0], ['sub', 'map'], true));
            @endphp

            @if ($hasData)
              <h2 class="mt-6 mb-2 inline-block border-b-2 border-lime-500 pb-1 text-base font-semibold uppercase text-gray-800">{{ $title }}</h2>
              <table class="w-full table-fixed text-xs">
                <tbody>
                  @foreach ($rows as $row)
                    @if ($row[0] === 'sub')
                      <tr>
                        <td colspan="2" class="pt-3 pb-1 text-sm text-gray-600">{{ $row[1] }}</td>
                      </tr>
                    @elseif ($row[0] === 'map')
                      <tr>
                        <td colspan="2" class="py-1">
                          <div id="station-map" class="h-64 w-full border border-gray-300"></div>
                        </td>
                      </tr>
                    @else
                      @php [$label, $value] = $row; $kind = $row[2] ?? null; @endphp
                      <tr class="odd:bg-gray-100">
                        <td class="w-[30%] px-1 py-0.5 align-top font-bold break-words">{{ $label }}:</td>
                        <td class="px-1 py-0.5 align-top break-words whitespace-pre-wrap {{ in_array($kind, ['mono', 'substance-mono'], true) ? 'font-mono' : '' }}">@if (in_array($kind, ['substance', 'substance-mono'], true) && $substance)<a class="link-lime-text" href="{{ route('substances.show', $substance) }}">{{ $value }}</a>@else{{ $value }}@endif</td>
                      </tr>
                    @endif
                  @endforeach
                </tbody>
              </table>
            @endif
          @endforeach
        </div>
      </div>
    </div>
  </div>

  @if ($hasMap)
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        const lat = {{ (float) $passive->latitude_decimal }};
        const lng = {{ (float) $passive->longitude_decimal }};
        const stationName = @json($passive->station_name ?? 'Station');

        const map = L.map('station-map').setView([lat, lng], 10);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        const marker = L.marker([lat, lng]).addTo(map);
        const popup = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = stationName;
        const coords = document.createElement('small');
        coords.textContent = lat.toFixed(6) + ', ' + lng.toFixed(6);
        popup.append(title, document.createElement('br'), coords);
        marker.bindPopup(popup).openPopup();

        setTimeout(function() {
          map.invalidateSize();
        }, 100);
      });
    </script>
  @endif

</x-app-layout>
