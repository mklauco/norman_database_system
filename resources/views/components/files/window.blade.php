@props([
    'name',
    'title',
    'show' => false,
    'owns' => false,
    'submit' => null,
    'method' => 'POST',
    'url' => null,
    'bind' => null,
    'multipart' => false,
    'danger' => false,
    'upload' => false,
    'blockExpr' => null,
    'withVersion' => false,
    'maxWidth' => 'xl',
])

@php
$versionError = $owns ? $errors->getBag('version')->first('version') : null;
@endphp

<x-modal :name="'version-'.$name" :show="$show" :max-width="$maxWidth" :static="true">
  <div class="p-6" role="dialog" aria-modal="true" aria-labelledby="version-{{ $name }}-title">
    <h3 id="version-{{ $name }}-title" class="mb-4 text-lg font-semibold text-gray-900">{{ $title }}</h3>

    @if($versionError)
      <div class="mb-4 rounded-sm border border-red-400 bg-red-100 p-3 text-sm text-red-700" x-show="errorsActive">{{ $versionError }}</div>
    @endif

    @if($withVersion)
      <p class="mb-4 text-sm text-gray-600">
        Version <span class="font-mono" x-text="v.id === 'dataset' ? '' : '#' + v.id"></span>
        <span class="font-semibold text-gray-900" x-text="v.label"></span>
      </p>
    @endif

    @if($submit)
      <form
        method="POST"
        @if($url) action="{{ $url }}" @else x-bind:action="{{ $bind }}" @endif
        @if($multipart) enctype="multipart/form-data" @endif
        x-data="{ sending: false }"
        x-on:submit="sending = true"
        x-on:pageshow.window="sending = false"
      >
        @csrf
        <input type="hidden" name="return_to" x-bind:value="returnTo">
        @if($method !== 'POST')
          @method($method)
        @endif

        <div class="space-y-4">
          {{ $slot }}
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
          <p class="mr-auto text-sm text-gray-600" x-show="sending" style="display: none;">
            @if($upload)
              The upload is running. A file of up to 100 MB can take a while, please wait.
            @else
              Saving...
            @endif
          </p>
          <button
            type="button"
            x-on:click="$dispatch('close')"
            x-bind:disabled="sending"
            class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 transition disabled:cursor-not-allowed disabled:opacity-50"
          >Cancel</button>
          <button
            type="submit"
            x-bind:disabled="sending @if($blockExpr) || ({{ $blockExpr }}) @endif"
            class="{{ $danger ? 'btn-submit-danger' : 'btn-submit' }} disabled:cursor-not-allowed disabled:opacity-50"
          >
            <span x-show="!sending">{{ $submit }}</span>
            <span x-show="sending" style="display: none;">{{ $upload ? 'Uploading...' : 'Saving...' }}</span>
          </button>
        </div>
      </form>
    @else
      <div class="space-y-4">
        {{ $slot }}
      </div>
      <div class="mt-6 flex justify-end">
        <button
          type="button"
          x-on:click="$dispatch('close')"
          class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs hover:bg-gray-50 transition"
        >Close</button>
      </div>
    @endif
  </div>
</x-modal>
