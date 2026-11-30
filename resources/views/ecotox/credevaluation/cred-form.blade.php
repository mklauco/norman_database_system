<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>

  <div class="container mx-auto px-4 py-8">
    @if (!empty($returnUrl))
      <div class="mb-4">
        <a href="{{ $returnUrl }}" class="link-lime-text text-sm">← Back to search results</a>
      </div>
    @endif

    <livewire:ecotox.cred-evaluation-form :ecotox-id="$record->ecotox_id" />
  </div>
</x-app-layout>
