<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <!-- Initialize Alpine component with clean x-data -->
        <div class="p-6 text-gray-900" x-data="ecotoxModal()">

          <a
            href="{{ route('ecotox.data.search.filter', [
                'substances' => $request->input('substances'),
                'query_log_id' => $query_log_id,
            ]) }}">
            <button type="submit" class="btn-submit">Refine Search</button>
          </a>

          <div class="text-gray-600 flex border-l-2 border-white">
            @if (isset($request->displayOption) && $request->displayOption == 1)
              {{-- Simple output --}}
              @livewire('backend.query-counter', [
                  'queryId' => $query_log_id ?? null,
                  'resultsCount' => $resultsObjectsCount,
                  'count_again' => ! request()->hasAny(['page', 'tab', 'sort', 'filter', 'q']),
              ])
            @else
              {{-- Advanced output with better styling --}}
              <div class="flex flex-wrap items-center bg-gray-50 p-3 rounded-lg shadow-xs border border-gray-200">
                <div class="flex items-center mr-4">
                  <span class="text-gray-700">Number of matched records:</span>
                  <span class="font-bold text-lg ml-2 text-lime-700">
                    {{ number_format($tabCounts['all'], 0, '.', ' ') }}
                  </span>
                </div>

                <div class="flex items-center">
                  <span class="text-gray-700">of</span>
                  <span class="font-medium ml-2 text-gray-800">
                    {{ number_format($resultsObjectsCount, 0, '.', ' ') }}
                  </span>

                  @if (is_numeric($tabCounts['all']) && $resultsObjectsCount > 0)
                    <span class="ml-2 px-2 py-1 bg-green-100 text-green-800 rounded-full text-xs font-medium">
                      @if (($tabCounts['all'] / $resultsObjectsCount) * 100 < 0.01)
                        &le; 0.01% of total
                      @else
                        {{ number_format(($tabCounts['all'] / $resultsObjectsCount) * 100, 2, '.', ' ') }}% of
                        total
                      @endif
                    </span>
                  @endif
                </div>
              </div>
            @endif

            <div class="py-2 px-2">
              @auth
                <a href="{{ route('ecotox.data.search.export', request()->except('page')) }}" class="btn-download">Download CSV</a>
              @else
                <span class="text-gray-600">Downloads are available for registered users only.</span>
              @endauth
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
                  @endif @if (!$loop->last)
                    ;
                  @endif
                @endforeach
            </span>
          </div>

          {{-- Compartment tabs: counted over the whole search and filtered on the server (legacy grouping) --}}
          <div class="mt-4 border-b border-gray-200">
            <nav aria-label="Compartment tabs" class="-mb-px flex gap-8 overflow-x-auto">
              @foreach ($tabs as $tabKey => $tab)
                <a href="{{ request()->fullUrlWithQuery(['tab' => $tabKey, 'page' => null, 'filter' => null, 'q' => null]) }}"
                  @if ($activeTab === $tabKey) aria-current="page" @endif
                  @class([
                      'whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm',
                      'border-lime-500 text-lime-700' => $activeTab === $tabKey,
                      'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' => $activeTab !== $tabKey,
                  ])>
                  {{ $tab['label'] }}
                  <span @class([
                      'ml-2 py-0.5 px-2.5 text-xs font-medium rounded-full',
                      'bg-lime-100 text-lime-800' => $activeTab === $tabKey,
                      'bg-gray-100 text-gray-700' => $activeTab !== $tabKey,
                  ])>{{ number_format($tabCounts[$tabKey], 0, '.', ' ') }}</span>
                </a>
              @endforeach
            </nav>
          </div>
          <p class="mt-2 text-sm text-gray-600">{{ $tabs[$activeTab]['description'] }}</p>

          <!-- Results Table -->
          {{-- Single Unified Table --}}
          @php
            // Sortable column headers (#41). Clicking a header toggles the
            // direction; every other query parameter is preserved.
            $sortLink = function (string $column) use ($sortColumn, $sortDirection) {
                return request()->fullUrlWithQuery([
                    'sort' => $column,
                    'direction' => ($sortColumn === $column && $sortDirection === 'asc') ? 'desc' : 'asc',
                    'page' => null,
                ]);
            };

            // Columns of the table in display order: key => [label, filterable]
            $columns = [
                'ecotox_id' => ['Biotest ID', false],
                'taxonomic_group' => ['Taxonomic group', true],
                'scientific_name' => ['Scientific name', true],
                'endpoint' => ['Endpoint', true],
                'duration' => ['Duration', true],
                'effect_measurement' => ['Effect measurement', true],
                'test_type' => ['Test type', true],
                'standard_test' => ['Standard test', true],
                'test_item' => ['Effect based on', true],
                'ph' => ['pH', true],
                'exposure_regime' => ['Exposure regime', true],
                'purity' => ['Purity [%]', true],
                'concentration_qualifier' => ['', false],
                'concentration_value' => ['Effect value [µg/L]', true],
                'measured_or_nominal' => ['Measured or nominal', true],
            ];
            if ($isEditor) {
                $columns['reliability_study'] = ['Reliability score', true];
            }
            $columns['reference_id'] = ['Reference', true];
            if ($isEditor) {
                $columns['use_study'] = ['Use of study', true];
                $columns['editor'] = ['Editor', false];
            }

            $isFiltered = $activeFilters !== [] || $searchText !== '';
          @endphp
          <form id="ecotox-results-filter" method="GET" onsubmit="for (const el of this.elements) { if (el.name && el.value === '') { el.disabled = true; } }" x-on:pageshow.window="for (const el of $el.elements) { el.disabled = false; }" action="{{ route('ecotox.data.search.search') }}">
            @foreach ((array) $request->input('substances') as $substanceId)
              @if (is_scalar($substanceId))
                <input type="hidden" name="substances[]" value="{{ $substanceId }}">
              @endif
            @endforeach
            <input type="hidden" name="tab" value="{{ $activeTab }}">
            <input type="hidden" name="sort" value="{{ $sortColumn }}">
            <input type="hidden" name="direction" value="{{ $sortDirection }}">
            @if ($request->has('displayOption') && is_scalar($request->input('displayOption')))
              <input type="hidden" name="displayOption" value="{{ $request->input('displayOption') }}">
            @endif

            <div class="mt-4 flex flex-wrap items-center gap-2">
              <input type="search" name="q" value="{{ $searchText }}" placeholder="Search in results" maxlength="255"
                class="w-64 rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-500 focus:ring-lime-500">
              <button type="submit" class="btn-submit">Search</button>
              @if ($isFiltered)
                <a href="{{ request()->fullUrlWithQuery(['filter' => null, 'q' => null, 'page' => null]) }}"
                  class="link-lime-text text-sm">Clear filters</a>
              @endif
            </div>

            <div class="mt-4" x-data="{ reference: null }">
              @if ($tabTotal > 0)
                <table class="table-standard">
                  <thead>
                    <tr class="bg-gray-600 text-white">
                      @foreach ($columns as $key => [$label, $filterable])
                        <th>
                          <a href="{{ $sortLink($key) }}" class="inline-flex items-center gap-1 hover:underline">
                            {{ $label }}
                            @if ($sortColumn === $key)
                              <i class="fas fa-sort-{{ $sortDirection === 'asc' ? 'up' : 'down' }}"></i>
                            @else
                              <i class="fas fa-sort text-gray-400"></i>
                            @endif
                          </a>
                        </th>
                      @endforeach
                    </tr>
                    <tr data-filter-row class="bg-gray-600 text-white">
                      @foreach ($columns as $key => [$label, $filterable])
                        @if ($filterable)
                          @php
                            $activeValue = $activeFilters[$key] ?? null;
                          @endphp
                          <th class="p-1">
                            <select name="filter[{{ $key }}]" onchange="this.form.requestSubmit()"
                              class="w-full max-w-32 rounded-md border-gray-300 py-1 text-xs text-gray-900 focus:border-lime-500 focus:ring-lime-500">
                              <option value="">All</option>
                              @foreach ($filterOptions[$key] ?? [] as $option)
                                @php
                                  $isSelected = $activeValue !== null && (
                                      $key === 'concentration_value'
                                          ? is_numeric($option) && (float) $option === (float) $activeValue
                                          : mb_strtolower(rtrim($option)) === mb_strtolower(rtrim($activeValue))
                                  );
                                @endphp
                                <option value="{{ $option }}" @selected($isSelected)>
                                  {{ $key === 'concentration_value' ? \App\Support\EcotoxNumberFormat::stored($option) : $option }}
                                </option>
                              @endforeach
                            </select>
                          </th>
                        @else
                          <th></th>
                        @endif
                      @endforeach
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($resultsObjects as $e)
                      <tr data-ecotox-id="{{ $e->ecotox_id }}" class="@if ($loop->odd) bg-slate-100 @else bg-slate-200 @endif">
                        <td class="p-1 text-center font-mono">
                          @if ($isEditor)
                            <div class="flex space-x-2">
                              <a href="#" class="link-lime-text" title="Click to view details"
                                x-on:click.prevent="openModal('{{ $e->ecotox_id }}')">
                                {{ $e->ecotox_id ?? 'N/A' }}
                              </a>
                              <a href="{{ route('ecotox.data.form', $e->ecotox_id) }}"
                                 class="link-lime-text text-xs"
                                 title="View full form">
                                <i class="fas fa-external-link-alt"></i>
                              </a>
                            </div>
                          @else
                            {{ $e->ecotox_id ?? 'N/A' }}
                          @endif
                        </td>
                        <td class="p-1 text-center">{{ $e->taxonomic_group ?? 'N/A' }}</td>
                        <td class="p-1">
                          <div class="italic">{{ $e->scientific_name ?? 'N/A' }}</div>
                          @if ($e->common_name)
                            <div class="text-xs text-gray-500">{{ $e->common_name }}</div>
                          @endif
                        </td>
                        <td class="p-1 text-center">{{ $e->endpoint ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->duration ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->effect_measurement ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->test_type ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->standard_test ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->test_item ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->ph ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->exposure_regime ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->purity ?? 'N/A' }}</td>
                        <td class="p-1 text-center">{{ $e->concentration_qualifier ?? '' }}</td>
                        <td class="p-1 text-center">
                          @if ($e->concentration_value !== null && $e->concentration_value !== '')
                            <div>{{ \App\Support\EcotoxNumberFormat::stored($e->concentration_value) }}</div>
                            @if ($e->unit_concentration)
                              <div class="text-xs text-gray-500">{{ $e->unit_concentration }}</div>
                            @endif
                          @else
                            <span class="text-gray-400">N/A</span>
                          @endif
                        </td>
                        <td class="p-1 text-center">{{ $e->measured_or_nominal ?? 'N/A' }}</td>
                        @if ($isEditor)
                          <td class="p-1 text-center">{{ $e->reliability_study ?? 'N/A' }}</td>
                        @endif
                        <td class="p-1 text-center">
                          @if (filled($e->reference_id) && $references->has($e->ecotox_id))
                            @php
                              $reference = $references->get($e->ecotox_id);
                            @endphp
                            <a href="#" class="link-lime-text font-mono"
                              data-reference="{{ json_encode([
                                  'authors' => filled($reference->authors) ? (string) $reference->authors : null,
                                  'year' => $reference->year_publication !== null && $reference->year_publication !== '' ? (int) $reference->year_publication : null,
                                  'study_title' => filled($reference->study_title) ? (string) $reference->study_title : null,
                                  'source' => filled($reference->bibliographic_source) ? (string) $reference->bibliographic_source : null,
                              ], JSON_UNESCAPED_UNICODE) }}"
                              x-on:click.prevent="reference = JSON.parse($el.dataset.reference)">{{ $e->reference_id }}</a>
                          @elseif (filled($e->reference_id))
                            {{ $e->reference_id }}
                          @endif
                        </td>
                        @if ($isEditor)
                          <td class="p-1 text-center">{{ $e->use_study ?? 'N/A' }}</td>
                          <td class="p-1 text-center">
                            @if ($e->editorUser)
                              {{ $e->editorUser->full_name }}
                            @else
                              N/A
                            @endif
                          </td>
                        @endif
                      </tr>
                    @empty
                      <tr>
                        <td colspan="{{ count($columns) }}" class="py-8 text-center text-gray-500">
                          {{ $isFiltered ? 'No records match these filters.' : 'No records of this search are in this tab.' }}
                        </td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>

                <p id="ecotox-results-footer" class="mt-2 text-sm text-gray-600">Showing {{ number_format($filteredTotal, 0, '.', ' ') }} entries{{ $isFiltered ? ' (filtered from '.number_format($tabTotal, 0, '.', ' ').' total entries)' : '' }}</p>
              @else
                <div class="text-center py-8 text-gray-500">{{ $activeTab === 'all' ? 'No records match this search.' : 'No records of this search are in this tab.' }}</div>
              @endif

              <div x-show="reference" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4 print:hidden"
                x-on:click.self="reference = null" x-on:keydown.escape.window="reference = null">
                <div class="max-h-[90vh] w-full max-w-3xl overflow-auto rounded-lg bg-white p-6 shadow-xl">
                  <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-gray-900">Reference</h2>
                    <button type="button" class="text-2xl leading-none text-gray-500 hover:text-gray-800"
                      x-on:click="reference = null">&times;</button>
                  </div>
                  <div class="text-sm text-gray-800">
                    <div x-show="reference && reference.authors"
                      x-text="reference && reference.authors ? reference.authors + (reference.year !== null ? ' (' + reference.year + ')' : '') : ''"></div>
                    <div x-show="reference && reference.study_title" x-text="reference && reference.study_title"></div>
                    <div x-show="reference && reference.source" x-text="reference && reference.source"></div>
                  </div>
                </div>
              </div>
            </div>
          </form>

          @if (isset($request->displayOption) && $request->displayOption == 1)
            {{-- use simple output --}}
            <div class="flex justify-center space-x-4 mt-4">
              @if ($resultsObjects->onFirstPage())
                <span class="w-32 px-4 py-2 text-center text-gray-400 bg-gray-200 rounded-sm cursor-not-allowed">
                  Previous
                </span>
              @else
                <a href="{{ $resultsObjects->previousPageUrl() }}"
                  class="w-32 px-4 py-2 text-center text-white bg-stone-500 rounded-sm hover:bg-stone-600">
                  Previous
                </a>
              @endif

              @if ($resultsObjects->hasMorePages())
                <a href="{{ $resultsObjects->nextPageUrl() }}"
                  class="w-32 px-4 py-2 text-center text-white bg-stone-500 rounded-sm hover:bg-stone-600">
                  Next
                </a>
              @else
                <span class="w-32 px-4 py-2 text-center text-gray-400 bg-gray-200 rounded-sm cursor-not-allowed">
                  Next
                </span>
              @endif
            </div>
          @else
            {{-- use advanced output --}}
            {{ $resultsObjects->links('pagination::tailwind') }}
          @endif

          <!-- Include the modal component -->
          <x-ecotox-modal :auth-check="auth()->check()" :is-super-admin="auth()->check() && auth()->user()->hasRole('super_admin')" />

        </div>
      </div>
    </div>
  </div>
</x-app-layout>
