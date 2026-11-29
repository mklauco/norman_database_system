@php
  $inline = fn (string $text) => new Illuminate\Support\HtmlString(
      preg_replace('#&lt;(/?(?:i|b|em|strong|sub|sup)|br ?/?)&gt;#i', '<$1>', e($text))
  );
@endphp
<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          <a href="{{ route('ecotox.lowestpnec.index') }}" class="link-lime-text">&larr; Back to the list</a>

          <h1 class="mt-4 text-xl font-semibold text-gray-900">Lowest PNEC</h1>

          <dl data-section="substance" class="mt-4 grid grid-cols-1 md:grid-cols-[16rem_1fr] gap-x-6 gap-y-1 text-sm">
            <dt class="font-medium text-gray-700">NORMAN ID</dt>
            <dd class="font-mono">{{ $prefixedCode }}</dd>
            <dt class="font-medium text-gray-700">Substance name</dt>
            <dd>{{ $substanceName }}</dd>
            <dt class="font-medium text-gray-700">CAS No.</dt>
            <dd>{{ $casNumber }}</dd>
            <dt class="font-medium text-gray-700">StdInChIKey</dt>
            <dd>{{ $stdInChIKey }}</dd>
          </dl>

          @foreach ($sections as $matrix => $section)
            <section data-matrix="{{ $matrix }}" class="mt-8">
              <h3 class="px-3 py-2 text-base font-semibold text-lime-900 bg-lime-100 rounded-t-md">{{ $section['label'] }}</h3>

              @if ($section['fields'] === [])
                <p class="px-3 py-2 text-sm text-gray-500">No Lowest PNEC for this matrix.</p>
              @else
                <dl class="px-3 py-2 grid grid-cols-1 md:grid-cols-[16rem_1fr] gap-x-6 gap-y-1 text-sm border border-t-0 border-gray-200 rounded-b-md">
                  @php $tailStarted = false; @endphp
                  @foreach ($section['fields'] as $field)
                    @php
                      $isTail = $field['kind'] === 'tail';
                      $firstTail = $isTail && ! $tailStarted;
                      $tailStarted = $tailStarted || $isTail;
                      $rowClass = match ($field['kind']) {
                          'value' => 'bg-lime-100 font-semibold',
                          'borrowed' => 'bg-amber-100 font-semibold',
                          default => '',
                      };
                    @endphp
                    <dt @if ($field['kind'] === 'value') data-kind="value" @elseif ($field['kind'] === 'borrowed') data-kind="borrowed" @endif
                        class="font-medium text-gray-700 {{ $rowClass }} {{ $firstTail ? 'md:mt-3' : '' }}">{{ $field['label'] }}</dt>
                    <dd class="break-words {{ $rowClass }} {{ $firstTail ? 'md:mt-3' : '' }} {{ in_array($field['label'], ['NORMAN PNEC ID', 'NORMAN Dataset ID', 'Data source ID', 'Biotest ID'], true) ? 'font-mono' : '' }}">
                      @if ($field['url'])
                        <a href="{{ $field['url'] }}" target="_blank" rel="noopener noreferrer" class="link-lime-text">{{ $field['text'] }}</a>
                      @elseif ($field['kind'] === 'value' || $field['kind'] === 'borrowed')
                        {{ $field['text'] }}
                      @else
                        {{ $inline($field['text']) }}
                      @endif
                    </dd>
                  @endforeach
                </dl>
              @endif
            </section>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
