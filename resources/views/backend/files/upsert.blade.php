{{-- Upload of a new dataset. The edit page is edit.blade.php. --}}
@php
  $isCreate = true;
  $mode = 'create';
@endphp
<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <!-- Flash Messages -->
          @if(session('success'))
            <div class="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-sm">
              {{ session('success') }}
            </div>
          @endif
          @if(session('error'))
            <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-sm">
              {{ session('error') }}
            </div>
          @endif
          @if($errors->any())
            <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-sm">
              <ul class="list-disc list-inside">
                @foreach($errors->all() as $error)
                  <li>{{ $error }}</li>
                @endforeach
              </ul>
            </div>
          @endif

          <!-- File Actions -->
          <div class="mb-6 flex justify-between items-center">
            <div>
              @if(!$isCreate)
                <div class="mb-2">
                  <span class="font-mono text-lg font-bold text-gray-900 bg-gray-200 px-3 py-1 rounded-sm">ID: {{ $file->id }}</span>
                </div>
              @endif
              <h2 class="text-xl font-semibold text-gray-800">
                {{ $isCreate ? 'Upload New File' : 'Edit File' }}
              </h2>
            </div>
            @if(!$isCreate)
              <a href="{{ route('files.show', $file) }}" class="link-lime-text">
                View Details
              </a>
            @endif
          </div>

          <form
            action="{{ $isCreate ? route('files.store') : route('files.update', $file) }}"
            method="POST"
            @if($isCreate) enctype="multipart/form-data" @endif
            class="space-y-6"
            x-data="{ sending: false }"
            x-on:submit="sending = true"
            x-on:pageshow.window="sending = false"
          >
            @csrf
            @if(!$isCreate)
              @method('PUT')
            @endif

            <div class="space-y-6">
              @include('backend.files.partials._card_dataset')
              @if($isCreate)
                @include('backend.files.partials._card_delivery')
              @endif
              @include('backend.files.partials._card_notes')
              @include('backend.files.partials._card_records')
            </div>

            <!-- Form Actions -->
            <div class="flex flex-wrap items-center justify-end gap-3 pt-6 border-t border-gray-200">
              @if($isCreate)
                <p class="mr-auto text-sm text-gray-600" x-show="sending" style="display: none;">
                  The upload is running. A file of up to 100 MB can take a while, please wait.
                </p>
              @endif
              <a
                href="{{ route('files.index') }}"
                class="inline-flex justify-center items-center px-4 py-2 border border-gray-300 shadow-xs text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 transition"
              >
                Cancel
              </a>
              <button
                type="submit"
                x-bind:disabled="sending"
                class="btn-submit disabled:cursor-not-allowed disabled:opacity-50"
              >
                <span x-show="!sending">{{ $isCreate ? 'Upload File' : 'Update File' }}</span>
                <span x-show="sending" style="display: none;">{{ $isCreate ? 'Uploading...' : 'Saving...' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  @include('backend.files.partials._doi_modal')
</x-app-layout>
