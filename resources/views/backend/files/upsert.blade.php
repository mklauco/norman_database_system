@php
  $isCreate = $isCreate ?? false;
  $mode = $isCreate ? 'create' : 'edit';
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

          <!-- Rescan Form (outside main form to avoid nested forms) -->
          @if(!$isCreate && $file->database_entity_id)
            <form id="rescan-form-{{ $file->id }}" action="{{ route('files.rescan', $file) }}" method="POST" class="hidden">
              @csrf
            </form>
          @endif
        </div>
      </div>
    </div>
  </div>

  <!-- DOI Info Modal -->
  <div id="doi-info-modal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
      <!-- Background overlay -->
      <div class="fixed inset-0 bg-gray-500/75 transition-opacity" onclick="document.getElementById('doi-info-modal').classList.add('hidden')"></div>

      <!-- Modal panel -->
      <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
        <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
          <div class="flex justify-between items-start mb-4">
            <h3 class="text-lg font-semibold text-gray-900" id="modal-title">DOI Registration Guide</h3>
            <button type="button" onclick="document.getElementById('doi-info-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
              <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <div class="text-sm text-gray-700">
            <p class="font-semibold text-gray-800 mb-2">Steps</p>
            <ol class="list-decimal list-inside space-y-2 mb-4">
              <li>
                <span class="font-semibold">DOI:</span> Add "empodat" to the beginning of the DOI<br>
                <span class="ml-5 text-gray-600">e.g.: 10.60954 | <span class="text-red-600 font-semibold">empodat.</span>xxxx-xxxx</span>
              </li>
              <li>
                <span class="font-semibold">State:</span> <span class="text-red-600 font-semibold">Registered</span> registered with the DOI Resolver
              </li>
              <li>
                <span class="font-semibold">URL:</span><br>
                <span class="ml-5 text-red-600 font-semibold break-all">https://www.norman-network.com/nds/empodat/datasets/?id=1</span>
              </li>
              <li>
                <span class="font-semibold">Creators:</span> Choose <span class="font-semibold">Unknown</span>.<br>
                <span class="ml-5"><span class="font-semibold">Name:</span> <span class="text-red-600 font-semibold">???</span></span>
              </li>
              <li>
                <span class="font-semibold">Titles:</span> <span class="text-red-600 font-semibold">SW Seine-Normandy Water Agency 2010 19072016</span>
              </li>
              <li>
                <span class="font-semibold">Titles - Language:</span> <span class="text-red-600 font-semibold">English</span>
              </li>
              <li>
                <span class="font-semibold">Publisher:</span> <span class="text-red-600 font-semibold">Seine-Normandy Water Agency</span>
              </li>
              <li>
                <span class="font-semibold">Publication Year:</span> <span class="text-red-600 font-semibold">2025</span>
              </li>
              <li>
                <span class="font-semibold">Resource Type General:</span> Choose <span class="text-red-600 font-semibold">Dataset</span>
              </li>
            </ol>

            <p class="font-semibold text-gray-800 mb-2">After registration</p>
            <ol class="list-decimal list-inside space-y-2">
              <li>Copy DOI to box <span class="font-semibold">DOI</span>.</li>
              <li>Fill in the description of the dataset (if any) in the <span class="font-semibold">Description</span> block.</li>
              <li>Choose one or more <span class="font-semibold">Tags</span>.</li>
            </ol>
          </div>
        </div>

        <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
          <button type="button" onclick="document.getElementById('doi-info-modal').classList.add('hidden')" class="w-full inline-flex justify-center rounded-md border border-gray-300 shadow-xs px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 sm:w-auto sm:text-sm">
            Close
          </button>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
