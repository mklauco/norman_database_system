<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900" x-data>

          <a href="{{ route('ecotox.quality.search.filter', [
              'substances' => $request->input('substances'),
              'query_log_id' => $query_log_id,
          ]) }}">
            <button type="submit" class="btn-submit">Refine Search</button>
          </a>

          @if ($result === null)
            <div class="text-center py-8 text-gray-500">No Quality Target records for this substance.</div>
          @else
            @php
              $activeTab = $result['activeTab'];
              $tabs = $result['tabs'];
              $rows = $result['rows'];
              $sortColumn = $result['sortColumn'];
              $sortDirection = $result['sortDirection'];
              $searchText = $result['searchText'];
              $afLabel = $result['afLabel'];
              $matched = $result['matched'];
              $isFiltered = $searchText !== '';
              $sortLink = function (string $column) use ($sortColumn, $sortDirection) {
                  return request()->fullUrlWithQuery([
                      'sort' => $column,
                      'direction' => $sortColumn === $column && $sortDirection === 'asc' ? 'desc' : 'asc',
                  ]);
              };
              $columns = \App\Http\Controllers\Ecotox\EcotoxQualityController::COLUMNS;
              $columns['af'] = $afLabel;
            @endphp

            <div class="text-gray-600 flex border-l-2 border-white">
              @if (isset($request->displayOption) && $request->displayOption == 1)
                @livewire('backend.query-counter', [
                    'queryId' => $query_log_id ?? null,
                    'resultsCount' => $resultsObjectsCount,
                    'count_again' => ! request()->hasAny(['page', 'tab', 'sort', 'q']),
                ])
              @else
                <div class="flex flex-wrap items-center bg-gray-50 p-3 rounded-lg shadow-xs border border-gray-200">
                  <div class="flex items-center mr-4">
                    <span class="text-gray-700">Number of matched records:</span>
                    <span class="font-bold text-lg ml-2 text-lime-700">{{ number_format($matched, 0, '.', ' ') }}</span>
                  </div>

                  <div class="flex items-center">
                    <span class="text-gray-700">of</span>
                    <span class="font-medium ml-2 text-gray-800">{{ number_format($resultsObjectsCount, 0, '.', ' ') }}</span>

                    @if ($resultsObjectsCount > 0)
                      <span class="ml-2 px-2 py-1 bg-green-100 text-green-800 rounded-full text-xs font-medium">
                        @if (($matched / $resultsObjectsCount) * 100 < 0.01)
                          &le; 0.01% of total
                        @else
                          {{ number_format(($matched / $resultsObjectsCount) * 100, 2, '.', ' ') }}% of total
                        @endif
                      </span>
                    @endif
                  </div>
                </div>
              @endif

              <div class="py-2 px-2">
                @auth
                  <a href="{{ route('ecotox.quality.search.export', request()->query()) }}" class="btn-download">Download CSV</a>
                @else
                  <span class="text-gray-600">Downloads are available for registered users only.</span>
                @endauth
              </div>
            </div>

            <div class="text-gray-600 flex border-l-2 border-white">
              Search parameters:&nbsp;<span class="font-semibold">
                @foreach ($searchParameters as $value)
                  @foreach ($value as $item)
                    {{ $item }}@if (! $loop->last), @endif
                  @endforeach
                @endforeach
              </span>
            </div>

            @if ($tabs === [])
              <div class="text-center py-8 text-gray-500">No Quality Target records for this substance.</div>
            @else
              <div class="mt-4 border-b border-gray-200">
                <nav aria-label="Quality Target tabs" class="-mb-px flex gap-8 overflow-x-auto">
                  @foreach ($tabs as $tabKey => $tab)
                    <a href="{{ request()->fullUrlWithQuery(['tab' => $tabKey, 'q' => null, 'sort' => null, 'direction' => null]) }}"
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
                      ])>{{ number_format($tab['count'], 0, '.', ' ') }}</span>
                    </a>
                  @endforeach
                </nav>
              </div>

              <form method="GET" onsubmit="for (const el of this.elements) { if (el.name && el.value === '') { el.disabled = true; } }" x-on:pageshow.window="for (const el of $el.elements) { el.disabled = false; }" action="{{ route('ecotox.quality.search.search') }}" class="mt-4 flex flex-wrap items-center gap-2">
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
                <input type="search" name="q" value="{{ $searchText }}" placeholder="Search in results" maxlength="255"
                  class="w-64 rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-500 focus:ring-lime-500">
                <button type="submit" class="btn-submit">Search</button>
                @if ($isFiltered)
                  <a href="{{ request()->fullUrlWithQuery(['q' => null]) }}" class="link-lime-text text-sm">Clear filters</a>
                @endif
              </form>

              <div class="mt-4 overflow-x-auto">
                <table class="table-standard">
                  <thead>
                    <tr class="bg-gray-600 text-white">
                      @foreach ($columns as $key => $label)
                        <th>
                          @if ($key === 'pdf')
                            {{ $label }}
                          @else
                            <a href="{{ $sortLink($key) }}" class="inline-flex items-center gap-1 hover:underline">
                              {{ $label }}
                              @if ($sortColumn === $key)
                                <i class="fas fa-sort-{{ $sortDirection === 'asc' ? 'up' : 'down' }}"></i>
                              @else
                                <i class="fas fa-sort text-gray-400"></i>
                              @endif
                            </a>
                          @endif
                        </th>
                      @endforeach
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($rows as $row)
                      <tr class="@if ($loop->odd) bg-slate-100 @else bg-slate-200 @endif">
                        <td class="p-1 font-mono">
                          @if ($row['pnec_link'])
                            <a href="#" class="link-lime-text font-mono"
                              x-on:click.prevent="$dispatch('quality-record', { type: @js($row['pnec_link']), id: @js($row['pnec_link_id']) })">{{ $row['pnec_id'] }}</a>
                          @else
                            {{ $row['pnec_id'] }}
                          @endif
                        </td>
                        <td class="p-1">{{ $row['pnec_type'] }}</td>
                        <td class="p-1">{{ $row['pnec_type_country'] }}</td>
                        <td class="p-1">{{ $row['institution'] }}</td>
                        <td class="p-1">
                          @if ($row['detail'] !== null)
                            <i>{{ $row['species'] }}</i><br>{{ $row['detail'] }}
                          @else
                            {{ $row['species'] }}
                          @endif
                        </td>
                        <td class="p-1">{{ $row['method'] }}</td>
                        <td class="p-1">{{ $row['af'] }}</td>
                        <td class="p-1">{{ $row['justification'] }}</td>
                        <td class="p-1 text-right">{{ \App\Support\EcotoxNumberFormat::legacyRound($row['value']) }}</td>
                        <td class="p-1">{{ $row['remarks'] }}</td>
                        <td class="p-1">{{ $row['editor'] }}</td>
                        <td class="p-1 font-mono">
                          @if ($row['biotest_link'])
                            <a href="#" class="link-lime-text font-mono"
                              x-on:click.prevent="$dispatch('quality-record', { type: 'biotest', id: @js($row['biotest_id']) })">{{ $row['biotest_id'] }}</a>
                          @else
                            {{ $row['biotest_id'] }}
                          @endif
                        </td>
                        <td class="p-1">
                          @if ($row['der_id'])
                            <a href="{{ route('ecotox.pnecderivation.pdf', $row['der_id']) }}" target="_blank" class="link-lime-text">PDF</a>
                          @endif
                        </td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="{{ count($columns) }}" class="py-8 text-center text-gray-500">No records match this search.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>

                <p class="mt-2 text-sm text-gray-600">Showing {{ number_format(count($rows), 0, '.', ' ') }} entries{{ $isFiltered ? ' (filtered from '.number_format($result['tabTotal'], 0, '.', ' ').' total entries)' : '' }}</p>
              </div>

              @if ($result['history'] !== [])
                <div class="mt-8 overflow-x-auto">
                  <h3 class="mb-2 text-lg font-semibold text-gray-800">Lowest PNEC</h3>
                  <table class="table-standard">
                    <thead>
                      <tr class="bg-gray-600 text-white">
                        <th>#</th>
                        <th>PNEC type</th>
                        <th>PNEC type country</th>
                        <th>Institution</th>
                        <th>Scientific name / Endpoint</th>
                        <th>{{ $afLabel }}</th>
                        <th>PNEC value</th>
                        <th>Editor</th>
                        <th>PNEC ID</th>
                        <th>Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach ($result['history'] as $item)
                        <tr class="@if ($item['active']) bg-lime-100 @elseif ($loop->odd) bg-slate-100 @else bg-slate-200 @endif">
                          <td class="p-1">#{{ $item['number'] }}
                            @if ($item['active'])
                              <span class="ml-1 rounded-full bg-lime-200 px-2 py-0.5 text-xs font-medium text-lime-800">active</span>
                            @endif
                          </td>
                          <td class="p-1">{{ $item['pnec_type'] }}</td>
                          <td class="p-1">{{ $item['country'] }}</td>
                          <td class="p-1">{{ $item['institution'] }}</td>
                          <td class="p-1">{{ $item['endpoint'] }}</td>
                          <td class="p-1">{{ $item['af'] }}</td>
                          <td class="p-1 text-right">{{ \App\Support\EcotoxNumberFormat::legacyRound($item['value']) }}</td>
                          <td class="p-1">{{ $item['editor'] }}</td>
                          <td class="p-1 font-mono">
                            @if ($item['base_id'] !== null && $item['base_id'] !== '')
                              <a href="#" class="link-lime-text font-mono"
                                x-on:click.prevent="$dispatch('quality-record', { type: @js($item['base_type']), id: @js($item['base_id']) })">{{ $item['base_id'] }}</a>
                            @endif
                          </td>
                          <td class="p-1 whitespace-nowrap">{{ $item['date'] }}</td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>
              @endif

              @include('ecotox.quality.record-popup')
            @endif
          @endif
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
