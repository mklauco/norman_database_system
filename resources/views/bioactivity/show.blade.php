<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          <div class="mb-6 bg-sky-50 border-l-4 border-sky-500 p-4 rounded-r-lg">
            <div class="flex items-center">
              <div class="shrink-0">
                <i class="fas fa-info-circle text-sky-500 text-lg"></i>
              </div>
              <div class="ml-3">
                <p class="text-sm text-sky-700">
                  <strong>Note:</strong> This record is displayed in a new browser tab.
                  To return to your search results, please switch to the previous tab instead of using the "Search" link in the navigation bar. You may use keystroke <span class="font-mono">CTRL+SHIFT+TAB</span>.
                </p>
              </div>
            </div>
          </div>

          @foreach ($sections as $section => $fields)
            <div class="mb-6 bg-white border border-gray-200 rounded-lg p-6 shadow-xs">
              <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ $section }}</h2>
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach ($fields as $label => $value)
                  <div>
                    <h3 class="text-sm font-medium text-gray-800 mb-1">{{ $label }}</h3>
                    <p class="text-sm text-teal-800 break-words whitespace-pre-wrap {{ in_array($label, ['Record ID', 'Substance ID'], true) ? 'font-mono' : '' }}">@if ($label === 'Substance ID' && $bioactivity->substance)<a class="link-lime-text" href="{{ route('substances.show', $bioactivity->substance) }}">{{ $value }}</a>@elseif ($value === null || $value === '')<span class="text-gray-400">N/A</span>@else{{ $value }}@endif</p>
                  </div>
                @endforeach
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
