<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <h2 class="mb-4 text-xl font-semibold text-gray-800">Verified Lowest PNEC - Settings</h2>
          @include('ecotox.admin._menu')

          <p class="mb-4 max-w-3xl text-sm text-gray-700">
            The button recalculates the stored vote total of every active Lowest PNEC of fresh water, marine water, sediment and the biota matrices (fish and mollusc) from the votes. Rows without votes stay as they are; Biota (WFD), the mammal, soil and bird matrices are not touched.
          </p>

          <form method="POST" action="{{ route('ecotox.admin.verified.recalculate') }}" x-data
                @submit="if (! confirm('Recalculate the vote totals of all active Lowest PNEC rows?')) $event.preventDefault()">
            @csrf
            <button type="submit" class="rounded-md bg-lime-600 px-4 py-2 text-sm font-medium text-white hover:bg-lime-700">Recalculate vote totals</button>
          </form>

          @if (session()->has('recalculated_examples'))
            @php $examples = session('recalculated_examples'); @endphp
            <h3 class="mt-6 mb-2 text-sm font-semibold text-gray-800">Changed rows (examples)</h3>
            @if (count($examples) === 0)
              <p class="text-sm text-gray-600">No stored total differed from the votes.</p>
            @else
              <table class="divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-600">
                  <tr><th class="px-3 py-2">ID</th><th class="px-3 py-2 text-right">Before</th><th class="px-3 py-2 text-right">After</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  @foreach ($examples as $example)
                    <tr>
                      <td class="px-3 py-1 font-mono">{{ $example['lowest_id'] }}</td>
                      <td class="px-3 py-1 text-right">{{ $example['before'] }}</td>
                      <td class="px-3 py-1 text-right">{{ $example['after'] }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            @endif
          @endif
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
