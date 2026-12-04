<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white overflow-hidden shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <h1 class="text-xl font-semibold text-gray-800">PNEC derivation for: {{ $substance['name'] }}</h1>
              <p class="mt-1 text-sm text-gray-600">
                SusDat ID: <span class="font-mono">{{ $substance['code'] }}</span>
                @if (!empty($substance['cas']))
                  &middot; CAS No: {{ $substance['cas'] }}
                @endif
              </p>
            </div>
            <a class="link-lime-text text-sm" href="{{ route('ecotox.pnecderivation.index') }}">Other compound</a>
          </div>

          <p class="mt-4 text-sm text-gray-700">Please classify the endpoints that you want to use for PNEC derivation. You should give 3 points for the lowest endpoint (i.e. the keystudy), 2 points for the most sensitive endpoint of a second trophic level and 1 point for endpoints of a 3rd trophic level as well as for all other valid endpoints to be used, e.g. in a SSD. Every endpoint that you do not want to consider can be left blank . Indicative studies (e.g. values with ">" or "<" values, or biomarker results) could be used as supplementary information and should be marked with an "I". Based on your selection, the PNEC derivation methods and respective assessment factor will be suggested automatically, if you press "Derive PNEC". If you want to differ from the default method or AF, e.g. for the indicative method, you have to give a justification. In case you want to suggest a second combination, please press "Derive PNEC" again.</p>

          <div class="mt-6">
            @livewire('ecotox.pnec-derivation-page', ['substanceId' => $substance['substance_id']])
          </div>

        </div>
      </div>
    </div>
  </div>
</x-app-layout>
