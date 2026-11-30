<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <h2 class="mb-4 text-xl font-semibold text-gray-800">List of lowest PNEC - summary</h2>
          @include('ecotox.admin._menu')

          <p class="mb-4 text-sm text-gray-700">{{ number_format($rows->total(), 0, '.', ' ') }} substances with more than one Lowest PNEC row (all matrices).</p>

          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
              <thead class="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-600">
                <tr>
                  <th class="px-3 py-2">SusDat ID</th>
                  <th class="px-3 py-2">Substance name</th>
                  <th class="px-3 py-2 text-right">Number of items</th>
                  <th class="px-3 py-2"></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                @foreach ($rows as $row)
                  <tr>
                    <td class="px-3 py-1 font-mono">{{ \App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController::ns($row->sus_id) }}</td>
                    <td class="px-3 py-1">{{ $row->name }}</td>
                    <td class="px-3 py-1 text-right">{{ $row->items }}</td>
                    <td class="px-3 py-1">
                      @if ($row->substance_id)
                        <a href="{{ route('ecotox.quality.search.search', ['substances' => [$row->substance_id]]) }}" class="link-lime-text">Show</a>
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="mt-4">{{ $rows->links() }}</div>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
