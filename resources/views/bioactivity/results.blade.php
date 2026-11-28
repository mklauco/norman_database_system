<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg p-6 text-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
          <h1 class="text-xl font-semibold">Bioactivity search results</h1>
          <div class="flex flex-wrap gap-3">
            <form action="{{ route('bioactivity.search.filter') }}" method="POST">
              @csrf
              @include('bioactivity.search-fields', ['filters' => $filters])
              <button type="submit" class="btn-submit">Refine Search</button>
            </form>
            <form action="{{ route('bioactivity.search.export') }}" method="POST">
              @csrf
              @include('bioactivity.search-fields', ['filters' => $filters])
              <button type="submit" class="btn-submit">XLSX Export</button>
            </form>
          </div>
        </div>
        <p class="mb-4">Number of matched records: <strong>{{ number_format($results->total(), 0, '.', ' ') }}</strong></p>
        <div class="overflow-x-auto">
          <table class="table-standard w-full">
            <thead>
              <tr class="bg-gray-600 text-white">
                <th>ID</th><th>Substance</th><th>CAS number</th><th>Bioassay</th><th>Activity measure</th><th>Effect concentration</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($results as $record)
                <tr class="{{ $loop->odd ? 'bg-slate-100' : 'bg-slate-200' }}">
                  <td class="p-2">
                    <div class="flex items-center justify-center gap-2">
                      <a href="{{ route('bioactivity.search.show', $record) }}" target="_blank" rel="noopener noreferrer" class="text-teal-600 hover:text-teal-800 transition-colors" title="View full record details" aria-label="View full record details {{ $record->id }}">
                        <i class="fas fa-search" aria-hidden="true"></i>
                      </a>
                      {{--<a href="{{ route('bioactivity.search.show', $record) }}" target="_blank" rel="noopener noreferrer" class="font-mono link-lime-text">{{ number_format($record->id, 0, '.', ' ') }}</a>--}}
                      {{ number_format($record->id, 0, '.', ' ') }}
                    </div>
                  </td>
                  <td class="p-2">{{ $record->substance_name ?: $record->substance?->name }}</td>
                  <td class="p-2">{{ $record->cas_number }}</td>
                  <td class="p-2">{{ $record->assay_name_other ?: $record->assayName?->name }}</td>
                  <td class="p-2">{{ $record->endpoint_other ?: $record->endpoint?->name }}</td>
                  <td class="p-2">{{ $record->effect_concentration === null ? '—' : $record->effect_concentration }} {{ $record->effectConcentrationUnit?->name }}</td>
                </tr>
              @empty
                <tr><td colspan="6" class="p-4 text-center">No matching records found.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @if ($results->hasPages())
          @if (request()->isMethod('get'))
            <div class="flex items-center justify-center gap-4 mt-4">
              @if (! $results->onFirstPage())
                <a class="btn-submit" href="{{ $results->appends($filters)->previousPageUrl() }}">Previous</a>
              @endif
              <span>Page {{ $results->currentPage() }} of {{ $results->lastPage() }}</span>
              @if ($results->hasMorePages())
                <a class="btn-submit" href="{{ $results->appends($filters)->nextPageUrl() }}">Next</a>
              @endif
            </div>
          @else
          <form action="{{ route('bioactivity.search.results') }}" method="POST" class="flex items-center justify-center gap-4 mt-4">
            @csrf
            @include('bioactivity.search-fields', ['filters' => $filters])
            <button type="submit" name="page" value="{{ $results->currentPage() - 1 }}" class="btn-submit disabled:opacity-50" @disabled($results->onFirstPage())>Previous</button>
            <span>Page {{ $results->currentPage() }} of {{ $results->lastPage() }}</span>
            <button type="submit" name="page" value="{{ $results->currentPage() + 1 }}" class="btn-submit disabled:opacity-50" @disabled(! $results->hasMorePages())>Next</button>
          </form>
          @endif
        @endif
      </div>
    </div>
  </div>
</x-app-layout>
