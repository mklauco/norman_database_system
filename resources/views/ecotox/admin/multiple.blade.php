<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <h2 class="mb-4 text-xl font-semibold text-gray-800">List of multiple lowest PNEC</h2>
          @include('ecotox.admin._menu')

          <div class="mb-4 flex flex-wrap gap-2">
            @foreach ($matrices as $number => $name)
              <a href="{{ route('ecotox.admin.multiple', ['matrix' => $number, 'q' => $all ? 1 : 0]) }}"
                 class="rounded-md border px-3 py-1 text-sm {{ $number === $matrix ? 'border-lime-600 bg-lime-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-lime-50' }}">
                <span class="font-mono">{{ $number }}</span> {{ $name }}
              </a>
            @endforeach
          </div>

          <div class="mb-4 flex flex-wrap items-center gap-6 text-sm text-gray-700">
            <form method="GET" action="{{ route('ecotox.admin.multiple') }}" class="flex items-center gap-4">
              <input type="hidden" name="matrix" value="{{ $matrix }}">
              <label class="inline-flex items-center gap-2"><input type="radio" name="q" value="0" class="text-stone-600 focus:ring-stone-500" @checked(! $all) onchange="this.form.submit()"> Active only</label>
              <label class="inline-flex items-center gap-2"><input type="radio" name="q" value="1" class="text-stone-600 focus:ring-stone-500" @checked($all) onchange="this.form.submit()"> All</label>
            </form>
            <span>Matrix: <strong>{{ $matrices[$matrix] }}</strong> &ndash; {{ number_format($substances, 0, '.', ' ') }} substances, {{ number_format($totalRows, 0, '.', ' ') }} rows</span>
            <a href="{{ route('ecotox.admin.multiple.export', ['matrix' => $matrix, 'q' => $all ? 1 : 0]) }}" class="link-lime-text">Download CSV</a>
          </div>

          @if ($rows->isEmpty())
            <p class="text-sm text-gray-600">No substance has more than one Lowest PNEC with votes in this matrix.</p>
          @else
            <div class="overflow-x-auto">
              <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-600">
                  <tr>
                    <th class="px-2 py-2">#</th>
                    <th class="px-2 py-2">ID</th>
                    <th class="px-2 py-2">PNEC ID</th>
                    <th class="px-2 py-2">DataSet</th>
                    <th class="px-2 py-2">SusDat ID</th>
                    <th class="px-2 py-2"><s>SusDat ID</s></th>
                    <th class="px-2 py-2">Substance name</th>
                    <th class="px-2 py-2">PNEC type</th>
                    <th class="px-2 py-2">Institution</th>
                    <th class="px-2 py-2">Derivation method</th>
                    <th class="px-2 py-2">AF</th>
                    <th class="px-2 py-2">Date</th>
                    <th class="px-2 py-2">Editor</th>
                    <th class="px-2 py-2 text-right">Value</th>
                    <th class="px-2 py-2 text-right">&Sigma;</th>
                    <th class="px-2 py-2"></th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  @php $previous = null; @endphp
                  @foreach ($rows as $row)
                    @php
                      $border = $previous !== null && $previous !== $row->sus_id ? 'border-t-2 border-gray-400' : '';
                      $previous = $row->sus_id;
                      $tab = $tabs[$matrix] ?? null;
                    @endphp
                    <tr id="row-{{ $row->lowest_id }}" class="{{ $row->is_active ? 'bg-lime-100' : '' }} {{ $border }}">
                      <td class="px-2 py-1 text-gray-500">{{ ($rows->currentPage() - 1) * $rows->perPage() + $loop->iteration }}</td>
                      <td class="px-2 py-1 font-mono">{{ $row->lowest_id }}</td>
                      <td class="px-2 py-1 font-mono">{{ $row->norman_pnec_id }}</td>
                      <td class="px-2 py-1 font-mono">{{ $row->dataset_id }}</td>
                      <td class="px-2 py-1 font-mono">
                        @if ($row->substance_id)
                          <a href="{{ route('ecotox.quality.search.search', array_filter(['substances' => [$row->substance_id], 'tab' => $tab])) }}" class="link-lime-text">{{ \App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController::ns($row->sus_id) }}</a>
                        @else
                          {{ \App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController::ns($row->sus_id) }}
                        @endif
                      </td>
                      <td class="px-2 py-1 font-mono">@if ($row->sus_id_origin !== null)<s>{{ \App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController::ns($row->sus_id_origin) }}</s>@endif</td>
                      <td class="px-2 py-1">{{ $row->substance_name }}</td>
                      <td class="px-2 py-1">{{ $row->lowest_pnec_type }}</td>
                      <td class="px-2 py-1">{{ $row->lowest_institution }}</td>
                      <td class="px-2 py-1">{{ $row->lowest_derivation_method }}</td>
                      <td class="px-2 py-1">{{ $row->lowest_af }}</td>
                      <td class="px-2 py-1 whitespace-nowrap">{{ $row->lowest_year ? date('d.m.Y', strtotime($row->lowest_year)) : '' }}</td>
                      <td class="px-2 py-1">{{ $row->editor_name }}</td>
                      <td class="px-2 py-1 text-right">{{ App\Support\EcotoxNumberFormat::stored($row->lowest_pnec_value) }}</td>
                      <td class="px-2 py-1 text-right">{{ $row->votes }}</td>
                      <td class="px-2 py-1">
                        @if (! $row->is_active || (int) $row->active_groups > 1)
                          <form method="POST" action="{{ route('ecotox.admin.multiple.active', $row->lowest_id) }}" x-data
                                @submit="if (! confirm('Make {{ e($row->norman_pnec_id) }} the active Lowest PNEC of {{ \App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController::ns($row->sus_id) }}?')) $event.preventDefault()">
                            @csrf
                            <button type="submit" class="rounded-md border border-lime-600 px-2 py-1 text-xs font-medium text-lime-700 hover:bg-lime-50">Make active</button>
                          </form>
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
          @endif
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
