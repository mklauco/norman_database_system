<x-app-layout>
  <x-slot name="header">
    <div class="print:hidden">
      @include('ecotox.header')
    </div>
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900" x-data="{ ...ecotoxModal(), ...credList() }" x-init="initList()">

          <a class="print:hidden"
            href="{{ route('ecotox.credevaluation.search.filter', [
                'substances' => $request->input('substances'),
                'query_log_id' => $query_log_id,
            ]) }}">
            <button type="submit" class="btn-submit">Refine Search</button>
          </a>

          <div class="text-gray-600 flex border-l-2 border-white">
            <div class="flex flex-wrap items-center bg-gray-50 p-3 rounded-lg shadow-xs border border-gray-200">
              <div class="flex items-center mr-4">
                <span class="text-gray-700">Number of matched records:</span>
                <span class="font-bold text-lg ml-2 text-lime-700">
                  {{ number_format($resultsObjects->count(), 0, '.', ' ') }}
                </span>
              </div>

              <div class="flex items-center">
                <span class="text-gray-700">of</span>
                <span class="font-medium ml-2 text-gray-800">
                  {{ number_format($resultsObjectsCount, 0, '.', ' ') }}
                </span>

                @if ($resultsObjectsCount > 0)
                  <span class="ml-2 px-2 py-1 bg-green-100 text-green-800 rounded-full text-xs font-medium">
                    @if (($resultsObjects->count() / $resultsObjectsCount) * 100 < 0.01)
                      &le; 0.01% of total
                    @else
                      {{ number_format(($resultsObjects->count() / $resultsObjectsCount) * 100, 2, '.', ' ') }}% of
                      total
                    @endif
                  </span>
                @endif
              </div>
            </div>
          </div>

          <div class="text-gray-600 flex border-l-2 border-white">
            Search parameters:&nbsp;<span class="font-semibold">
              @foreach ($searchParameters as $key => $value)
                @if (is_array($value) || $value instanceof \Illuminate\Support\Collection)
                  @foreach ($value as $item)
                    {{ $item }}@if (!$loop->last)
                      ,
                    @endif
                  @endforeach
                @else
                  {{ $value }}
                @endif
                @if (!$loop->last)
                  ;
                @endif
              @endforeach
            </span>
          </div>

          <div class="mt-4 flex flex-wrap items-center justify-between gap-2 print:hidden">
            <div class="flex gap-2">
              <button type="button" class="btn-submit" x-on:click="copy()" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
              <button type="button" class="btn-submit" x-on:click="csv()">CSV</button>
              <button type="button" class="btn-submit" x-on:click="window.print()">Print</button>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700">
              Search:
              <input type="search" x-model="query" x-on:input="apply()"
                class="rounded-md border-gray-300 text-sm focus:border-lime-500 focus:ring-lime-500">
            </label>
          </div>

          <div class="mt-2 overflow-x-auto">
            <table class="table-standard" x-ref="table">
              <thead>
                <tr class="bg-gray-600 text-white">
                  <th class="print:hidden">Evaluate</th>
                  @foreach (['Biotest ID', 'Compartment', 'Taxonomic group', 'Test endpoint', 'Effect measurement', 'Test type', 'Exposure', 'Op.', 'Effect value [µg/L]', 'Measured or nominal', 'Reliability', 'Reference', 'Cred Screening Score [%]'] as $label)
                    <th class="cursor-pointer select-none" x-on:click="sort({{ $loop->iteration }}, @js(in_array($label, ['Effect value [µg/L]', 'Cred Screening Score [%]'])))">
                      {{ $label }}<span class="print:hidden" x-text="arrow({{ $loop->iteration }})"></span>
                    </th>
                  @endforeach
                </tr>
              </thead>
              <tbody x-ref="body">
                @foreach ($resultsObjects as $e)
                  @php
                    $incomplete =
                        ! in_array($e->acute_or_chronic, ['acute', 'chronic', 'sub-chronic'], true) ||
                        blank($e->matrix_habitat) ||
                        blank($e->test_type);
                    $textColour = match ((int) $e->color_tx) {
                        1 => 'text-green-700',
                        2 => 'text-red-600',
                        default => '',
                    };
                    $reference = $references[$e->ecotox_id] ?? null;
                    $referenceText = $reference
                        ? trim(($reference->authors ?? '') . ($reference->year_publication ? ' (' . $reference->year_publication . ')' : ''))
                        : '';
                    $cred = number_format((float) $e->cred * 100, 2, '.', ' ');
                  @endphp
                  <tr class="{{ $textColour }} {{ $incomplete ? ($loop->odd ? 'bg-orange-100' : 'bg-orange-200') : ($loop->odd ? 'bg-gray-200' : 'bg-gray-100') }}"
                    data-incomplete="{{ $incomplete ? 1 : 0 }}">
                    <td class="p-1 text-center print:hidden">
                      <a href="{{ route('ecotox.credevaluation.form', ['recordId' => $e->ecotox_id, 'returnUrl' => request()->getRequestUri()]) }}"
                        class="btn-create text-sm px-3 py-1" title="Evaluate this record with CRED form">Evaluate</a>
                    </td>
                    <td class="p-1 text-center font-mono">
                      <a href="#" class="link-lime-text" title="Click to view details"
                        x-on:click.prevent="openModal(@js((string) $e->ecotox_id))">{{ $e->ecotox_id }}</a>
                    </td>
                    <td class="p-1 text-center">{{ $e->matrix_habitat }}</td>
                    <td class="p-1 text-center">{{ $e->taxonomic_group }}</td>
                    <td class="p-1">
                      <span class="italic">{{ $e->scientific_name }}</span><br>{{ $e->endpoint }} | {{ $e->duration }}
                    </td>
                    <td class="p-1 text-center">{{ $e->effect_measurement }}</td>
                    <td class="p-1 text-center">{{ $e->test_type }}</td>
                    <td class="p-1 text-center">{{ $e->exposure_regime }} | pH {{ $e->ph }}<br>{{ $e->test_item }} | {{ $e->purity }}</td>
                    <td class="p-1 text-center">{{ $e->concentration_qualifier }}</td>
                    <td class="p-1 text-right" data-sort="{{ $e->concentration_value }}">{{ $e->effect_value_formatted }}</td>
                    <td class="p-1 text-center">{{ $e->measured_or_nominal }}</td>
                    <td class="p-1 text-center">
                      @if (filled($e->reliability_study))
                        <a href="#" class="link-lime-text"
                          x-on:click.prevent="popup = {{ \Illuminate\Support\Js::from([
                              'title' => 'Existing Reliability Scores',
                              'type' => 'reliability',
                              'reliability' => $e->reliability_study,
                              'rationale' => $e->existing_rational_reliability,
                              'system' => $e->reliability_score,
                              'affiliation' => $e->institution_study,
                          ]) }}">{{ $e->reliability_study }}</a>
                      @endif
                    </td>
                    <td class="p-1 text-center">
                      @if (filled($e->reference_id))
                        <a href="#" class="link-lime-text"
                          x-on:click.prevent="popup = {{ \Illuminate\Support\Js::from([
                              'title' => 'Reference',
                              'type' => 'reference',
                              'authors' => $referenceText,
                              'study_title' => $reference->study_title ?? '',
                              'source' => $reference->bibliographic_source ?? '',
                          ]) }}">{{ $e->reference_id }}</a>
                      @endif
                    </td>
                    <td class="p-1 text-right" data-sort="{{ (float) $e->cred * 100 }}">{{ $cred }}</td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot>
                <tr>
                  <td colspan="14" class="p-1 text-sm text-gray-700" x-text="footer()">
                    Showing {{ number_format($resultsObjects->count(), 0, '.', ' ') }} entries
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>

          <div x-show="popup" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4 print:hidden"
            x-on:click.self="popup = null" x-on:keydown.escape.window="popup = null">
            <div class="max-h-[90vh] w-full max-w-3xl overflow-auto rounded-lg bg-white p-6 shadow-xl">
              <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-900" x-text="popup && popup.title"></h2>
                <button type="button" class="text-2xl leading-none text-gray-500 hover:text-gray-800"
                  x-on:click="popup = null">&times;</button>
              </div>
              <template x-if="popup && popup.type === 'reliability'">
                <table class="table-standard">
                  <thead>
                    <tr class="bg-gray-600 text-white">
                      <th>Reliability Score</th>
                      <th>Rationale Reliability Score</th>
                      <th>Score System</th>
                      <th>Affiliation</th>
                      <th>Date</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr class="bg-gray-100">
                      <td class="p-1 text-center" x-text="popup.reliability"></td>
                      <td class="p-1" x-text="popup.rationale"></td>
                      <td class="p-1 text-center" x-text="popup.system"></td>
                      <td class="p-1 text-center" x-text="popup.affiliation"></td>
                      <td class="p-1"></td>
                    </tr>
                  </tbody>
                </table>
              </template>
              <template x-if="popup && popup.type === 'reference'">
                <div class="text-sm text-gray-800">
                  <div x-text="popup.authors"></div>
                  <div x-text="popup.study_title"></div>
                  <div x-text="popup.source"></div>
                </div>
              </template>
            </div>
          </div>

          <x-ecotox-modal :auth-check="auth()->check()" :is-super-admin="auth()->check() && auth()->user()->hasRole('super_admin')" />

        </div>
      </div>
    </div>
  </div>

  @push('scripts')
    <script>
      window.credList = function () {
        return {
          query: '',
          popup: null,
          copied: false,
          sortCol: null,
          sortAsc: true,
          total: 0,
          shown: 0,
          initList() {
            this.total = this.rows().length;
            this.shown = this.total;
          },
          rows() {
            return Array.from(this.$refs.body.querySelectorAll('tr'));
          },
          apply() {
            const q = this.query.trim().toLowerCase();
            let shown = 0;
            this.rows().forEach((row) => {
              const match = q === '' || row.textContent.replace(/\s+/g, ' ').toLowerCase().includes(q);
              row.classList.toggle('hidden', !match);
              if (match) {
                shown++;
                const odd = shown % 2 === 1;
                const incomplete = row.dataset.incomplete === '1';
                row.classList.remove('bg-orange-100', 'bg-orange-200', 'bg-gray-200', 'bg-gray-100');
                row.classList.add(incomplete ? (odd ? 'bg-orange-100' : 'bg-orange-200') : (odd ? 'bg-gray-200' : 'bg-gray-100'));
              }
            });
            this.shown = shown;
          },
          sort(col, numeric) {
            this.sortAsc = this.sortCol === col ? !this.sortAsc : true;
            this.sortCol = col;
            const dir = this.sortAsc ? 1 : -1;
            const value = (row) => {
              const cell = row.cells[col];
              return numeric ? parseFloat(cell.dataset.sort) : cell.textContent.replace(/\s+/g, ' ').trim().toLowerCase();
            };
            const sorted = this.rows().sort((a, b) => {
              let x = value(a);
              let y = value(b);
              if (numeric) {
                x = Number.isNaN(x) ? -Infinity : x;
                y = Number.isNaN(y) ? -Infinity : y;
                return x === y ? 0 : (x < y ? -dir : dir);
              }
              return x.localeCompare(y, undefined, { numeric: true }) * dir;
            });
            sorted.forEach((row) => this.$refs.body.appendChild(row));
            this.apply();
          },
          arrow(col) {
            return this.sortCol === col ? (this.sortAsc ? ' ▲' : ' ▼') : '';
          },
          footer() {
            const fmt = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            return this.shown === this.total
              ? `Showing ${fmt(this.total)} entries`
              : `Showing ${fmt(this.shown)} entries (filtered from ${fmt(this.total)} total entries)`;
          },
          table() {
            const text = (cell) => cell.textContent.replace(/\s+/g, ' ').trim();
            const head = Array.from(this.$refs.table.querySelectorAll('thead th')).slice(1).map((th) => text(th).replace(/[▲▼]$/, '').trim());
            const body = this.rows().filter((row) => !row.classList.contains('hidden'))
              .map((row) => Array.from(row.cells).slice(1).map(text));
            return [head, ...body];
          },
          async copy() {
            const data = this.table().map((r) => r.join('\t')).join('\n');
            try {
              await navigator.clipboard.writeText(data);
              this.copied = true;
              setTimeout(() => (this.copied = false), 1500);
            } catch (e) {
              window.alert('Copy to clipboard failed.');
            }
          },
          csv() {
            const data = this.table().map((r) => r.map((c) => '"' + c.replace(/"/g, '""') + '"').join(',')).join('\r\n');
            const blob = new Blob(['﻿' + data], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'cred_evaluation_' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
          },
        };
      };
    </script>
  @endpush
</x-app-layout>
