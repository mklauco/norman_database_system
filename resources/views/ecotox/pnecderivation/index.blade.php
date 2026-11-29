<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white overflow-hidden shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          <h1 class="text-xl font-semibold text-gray-800">PNEC derivation</h1>

          <form method="GET" action="{{ route('ecotox.pnecderivation.index') }}"
            class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-3">
            <div class="md:col-span-2">
              <label for="q" class="block text-sm font-medium text-gray-700">Search criteria – Individual
                substance(s)</label>
              <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100"
                placeholder="Enter a part of the 'Substance Name' or 'CAS No' or 'NORMAN SUSDAT ID' - minimum 3 characters"
                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-500 focus:ring-lime-500">
              @if ($searchTooShort)
                <p class="mt-1 text-sm text-amber-700">Enter at least 3 characters.</p>
              @endif
            </div>

            <div>
              <span class="block text-sm font-medium text-gray-700">Search criteria – Filter entries to:</span>
              <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="new" value="1" @checked($onlyNew)
                  class="rounded border-gray-300 text-lime-600 focus:ring-lime-500">
                Compounds with new data
              </label>
            </div>

            <div class="md:col-span-3 flex gap-2">
              <button type="submit" class="btn-submit">Search</button>
              <a href="{{ route('ecotox.pnecderivation.index') }}" class="btn-submit">Reset</a>
            </div>
          </form>

          <div class="mt-6 text-sm text-gray-700">
            @if ($substances->total() > 0)
              Showing {{ number_format($substances->firstItem(), 0, '.', ' ') }} to
              {{ number_format($substances->lastItem(), 0, '.', ' ') }} of
              {{ number_format($substances->total(), 0, '.', ' ') }} entries
            @else
              No compounds found.
            @endif
          </div>

          @if ($substances->total() > 0)
            <div class="mt-2 overflow-x-auto">
              <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                  <tr>
                    <th class="px-3 py-2 text-left font-medium text-gray-600">Substance</th>
                    <th class="px-3 py-2 text-left font-medium text-gray-600">CAS No</th>
                    <th class="px-3 py-2 text-left font-medium text-gray-600">SusDat ID</th>
                    <th class="px-3 py-2 text-right font-medium text-gray-600">Records</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  @foreach ($substances as $substance)
                    <tr>
                      <td class="px-3 py-2">
                        <a class="link-lime-text"
                          href="{{ route('ecotox.pnecderivation.show', $substance['substance_id']) }}">{{ $substance['name'] }}</a>
                      </td>
                      <td class="px-3 py-2">{{ $substance['cas'] }}</td>
                      <td class="px-3 py-2 font-mono">{{ $substance['code'] }}</td>
                      <td class="px-3 py-2 text-right">{{ number_format((int) $substance['records'], 0, '.', ' ') }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>

            <div class="mt-4">
              {{ $substances->links('pagination::tailwind') }}
            </div>
          @endif

        </div>
      </div>
    </div>
  </div>
</x-app-layout>
