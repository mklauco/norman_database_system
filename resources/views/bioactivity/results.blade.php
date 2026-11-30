<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
        <div class="flex items-start justify-between">
          <form action="{{ route('bioactivity.search.filter') }}" method="POST">
            @csrf
            @include('bioactivity.search-fields', ['filters' => $filters])
            <button type="submit" class="btn-submit"><i class="fas fa-filter mr-1"></i>Refine Search</button>
          </form>
          <form action="{{ route('bioactivity.search.export') }}" method="POST">
            @csrf
            @include('bioactivity.search-fields', ['filters' => $filters])
            <button type="submit" class="btn-download"><i class="fas fa-file-excel mr-1"></i>XLSX Export</button>
          </form>
        </div>
        <div class="flex items-center">
          <span>Search parameters:</span>
          @php
            $parameterLabels = ['criteria' => 'Criteria', 'batch' => 'Batch', 'compounds' => 'Compounds', 'endpoints' => 'Activity measures', 'adverse_effects' => 'Adverse effects', 'effect_types' => 'Effect types', 'assays' => 'Bioassays'];
            $parameters = [];
            foreach ($parameterLabels as $key => $parameterLabel) {
                $value = $filters[$key] ?? null;
                if ($key === 'batch' && is_string($value) && trim($value) !== '') {
                    $parameters[] = $parameterLabel.': '.count(array_filter(preg_split('/\r\n|\r|\n/', $value), fn ($line) => trim($line) !== '')).' identifiers';
                } elseif (is_array($value) && $value !== []) {
                    $parameters[] = $parameterLabel.': '.count($value).' selected';
                } elseif ($key === 'criteria' && $value && $parameters !== []) {
                    $parameters[] = $parameterLabel.': '.$value;
                }
            }
          @endphp
          @if ($parameters !== [])
            <span class="ml-1 font-bold">{{ implode('; ', $parameters) }}</span>
          @else
            <span class="italic text-gray-400 ml-1">no parameters have been chosen</span>
          @endif
        </div>
        <p class="mb-2">Number of matched records: <b>{{ number_format($results->total(), 0, '.', ' ') }}</b></p>
        <div class="overflow-x-auto">
          <table class="table-standard">
            <thead>
              <tr class="bg-gray-600 text-white">
                <th>ID</th><th>Substance</th><th>CAS number</th><th>Bioassay</th><th>Activity measure</th><th>Effect concentration</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($results as $record)
                <tr class="{{ $loop->odd ? 'bg-slate-100' : 'bg-slate-200' }}">
                  <td class="p-1 text-center">
                    <div class="flex items-center justify-center gap-2">
                      <a href="{{ route('bioactivity.search.show', $record) }}" target="_blank" rel="noopener noreferrer" class="text-teal-600 hover:text-teal-800 transition-colors" title="View full record details" aria-label="View full record details {{ $record->id }}">
                        <i class="fas fa-search" aria-hidden="true"></i>
                      </a>
                      <a href="{{ route('bioactivity.search.show', $record) }}" target="_blank" rel="noopener noreferrer" class="font-mono link-lime-text">{{ number_format($record->id, 0, '.', ' ') }}</a>
                    </div>
                  </td>
                  <td class="p-1 text-center">{{ $record->substance_name ?: $record->substance?->name }}</td>
                  <td class="p-1 text-center">{!! filled($record->cas_number) ? e($record->cas_number) : '<span class="text-gray-400">N/A</span>' !!}</td>
                  <td class="p-1 text-center">{{ $record->assay_name_other ?: $record->assayName?->name }}</td>
                  <td class="p-1 text-center">{{ $record->endpoint_other ?: $record->endpoint?->name }}</td>
                  <td class="p-1 text-center">@if ($record->effect_concentration === null)<span class="text-gray-400">N/A</span>@else{{ $record->effect_concentration }} {{ $record->effectConcentrationUnit?->name }}@endif</td>
                </tr>
              @empty
                <tr><td colspan="6" class="p-1 text-center">No matching records found.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @if ($results->hasPages())
          @if (request()->isMethod('get'))
            <div class="flex items-center justify-center gap-4 mt-4">
              @if (! $results->onFirstPage())
                <a class="w-32 px-4 py-2 text-center text-white bg-stone-500 rounded-sm" href="{{ $results->appends($filters)->previousPageUrl() }}">Previous</a>
              @endif
              <span>Page {{ $results->currentPage() }} of {{ $results->lastPage() }}</span>
              @if ($results->hasMorePages())
                <a class="w-32 px-4 py-2 text-center text-white bg-stone-500 rounded-sm" href="{{ $results->appends($filters)->nextPageUrl() }}">Next</a>
              @endif
            </div>
          @else
          <form action="{{ route('bioactivity.search.results') }}" method="POST" class="flex items-center justify-center gap-4 mt-4">
            @csrf
            @include('bioactivity.search-fields', ['filters' => $filters])
            <button type="submit" name="page" value="{{ $results->currentPage() - 1 }}" class="w-32 px-4 py-2 text-white bg-stone-500 rounded-sm disabled:opacity-50" @disabled($results->onFirstPage())>Previous</button>
            <span>Page {{ $results->currentPage() }} of {{ $results->lastPage() }}</span>
            <button type="submit" name="page" value="{{ $results->currentPage() + 1 }}" class="w-32 px-4 py-2 text-white bg-stone-500 rounded-sm disabled:opacity-50" @disabled(! $results->hasMorePages())>Next</button>
          </form>
          @endif
        @endif
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
