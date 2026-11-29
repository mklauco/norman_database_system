<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg p-6 text-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
          <h1 class="text-xl font-semibold">Bioactivity record <span class="font-mono">{{ $bioactivity->id }}</span></h1>
          <a class="link-lime-text" href="{{ route('bioactivity.search.filter') }}">Back to search</a>
        </div>

        <div class="space-y-6">
          @foreach ($sections as $section => $fields)
            <section>
              <h2 class="bg-emerald-100 p-2 text-center font-semibold">{{ $section }}</h2>
              <dl class="divide-y divide-gray-200">
                @foreach ($fields as $label => $value)
                  <div class="grid grid-cols-1 gap-1 px-2 py-2 text-sm sm:grid-cols-3 sm:gap-4">
                    <dt class="font-semibold">{{ $label }}</dt>
                    <dd class="break-words whitespace-pre-wrap sm:col-span-2 {{ in_array($label, ['Record ID', 'Substance ID'], true) ? 'font-mono' : '' }}">@if ($label === 'Substance ID' && $bioactivity->substance)<a class="link-lime-text" href="{{ route('substances.show', $bioactivity->substance) }}">{{ $value }}</a>@else{{ $value === null || $value === '' ? '—' : $value }}@endif</dd>
                  </div>
                @endforeach
              </dl>
            </section>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
