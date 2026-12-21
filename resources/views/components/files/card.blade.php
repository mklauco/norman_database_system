@props([
    'title',
    'collapsible' => false,
    'open' => true,
])

<section {{ $attributes->merge(['class' => 'rounded-lg border border-gray-200 bg-gray-50 p-4']) }} @if($collapsible) x-data="{ open: @js($open) }" @endif>
  <div class="flex items-center justify-between gap-3">
    <h3 class="text-lg font-semibold text-gray-800">
      @if($collapsible)
        <button type="button" class="flex items-center gap-2 text-left" x-on:click="open = ! open" x-bind:aria-expanded="open">
          <svg class="h-4 w-4 transition-transform" x-bind:class="open ? 'rotate-90' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" />
          </svg>
          {{ $title }}
        </button>
      @else
        {{ $title }}
      @endif
    </h3>
    {{ $actions ?? '' }}
  </div>
  <div class="mt-4" @if($collapsible) x-show="open" @unless($open) style="display: none;" @endunless @endif>
    {{ $slot }}
  </div>
</section>
