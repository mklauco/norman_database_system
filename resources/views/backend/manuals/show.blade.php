<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full px-4 sm:px-6 lg:px-8">
      <div class="bg-white overflow-hidden shadow-xs sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <div class="mb-4 flex justify-between items-start gap-4">
            <div>
              <h1 class="text-2xl font-semibold text-gray-800">
                {{ $manual->title }}
                @unless ($manual->is_active)
                  <span class="ml-2 px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-800 align-middle">Inactive</span>
                @endunless
              </h1>
              @if ($manual->description)
                <p class="text-sm text-gray-600 mt-1">{{ $manual->description }}</p>
              @endif
            </div>
            <div class="flex items-center gap-4 whitespace-nowrap">
              <a href="{{ route('manuals.index') }}" class="link-lime-text">All manuals</a>
              @can('update', $manual)
                <a href="{{ route('manuals.edit', $manual) }}" class="btn-submit">Edit manual</a>
              @endcan
            </div>
          </div>

          @if (count($linkedPages) > 0)
            <div class="mb-6 bg-gray-50 border border-gray-200 rounded-lg p-4">
              <h2 class="text-sm font-semibold text-gray-700 mb-2">This manual is about these pages:</h2>
              <ul class="space-y-1">
                @foreach ($linkedPages as $page)
                  <li>
                    @if ($page['url'])
                      <a href="{{ $page['url'] }}" class="link-lime-text font-mono text-xs">{{ $page['uri'] }}</a>
                    @else
                      <span class="font-mono text-xs">{{ $page['uri'] }}</span>
                    @endif
                  </li>
                @endforeach
              </ul>
            </div>
          @endif

          <x-manual-article :html="$html" />

          <p class="mt-8 text-sm text-gray-500">
            Last changed <span class="font-mono">{{ $manual->updated_at?->format('Y-m-d H:i') }}</span>
            @if ($manual->updater)
              by {{ $manual->updater->full_name }}
            @endif
          </p>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
