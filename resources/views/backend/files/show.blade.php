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

          <!-- File Details Header -->
          <div class="mb-6 flex justify-between items-start">
            <div>
              <div class="mb-2">
                <span class="font-mono text-lg font-bold text-gray-900 bg-gray-200 px-3 py-1 rounded-sm">ID: {{ $file->id }}</span>
                @if($file->is_deleted)
                  <span class="ml-2 text-sm text-white bg-red-600 px-2 py-1 rounded-sm">DELETED</span>
                @endif
                @if($file->is_protected)
                  <span class="ml-2 text-sm text-white bg-red-600 px-2 py-1 rounded-sm">PROTECTED</span>
                @endif
              </div>
              <h2 class="text-2xl font-semibold text-gray-800">{{ $file->name ?? $file->original_name ?? 'Unnamed File' }}</h2>
            </div>
            <div class="flex gap-2">
              @if(!$file->is_deleted)
                <a href="{{ route('files.edit', $file) }}" class="px-4 py-2 bg-gray-600 text-white rounded-sm hover:bg-gray-700 transition">
                  Edit
                </a>
                @if($file->file_path)
                  <a href="{{ route('files.download', $file) }}" class="btn-submit">
                    Download
                  </a>
                @else
                  <span class="px-4 py-2 bg-gray-400 text-white rounded-sm cursor-not-allowed">
                    No File Path
                  </span>
                @endif
              @endif
            </div>
          </div>

          <div class="space-y-6">
            @include('backend.files.partials._card_dataset', ['mode' => 'view'])
            @include('backend.files.partials._card_notes', ['mode' => 'view'])
            @include('backend.files.partials._card_records', ['mode' => 'view'])
          </div>

          @include('backend.files.partials._versions')

          <!-- History -->
          <div class="mt-8">
            <div class="mb-3 flex justify-between items-center">
              <h3 class="font-semibold text-lg text-gray-800">History</h3>
              @if($auditsTotal > $audits->count())
                <a href="{{ route('files.audits.index', ['file_id' => $file->id]) }}" class="link-lime-text text-sm">
                  All {{ number_format($auditsTotal, 0, '.', ' ') }} changes &rarr;
                </a>
              @endif
            </div>
            @if($audits->isNotEmpty())
              @include('backend.files._audits_table', ['audits' => $audits, 'showFile' => false])
            @else
              <p class="text-sm text-gray-500">No changes recorded yet.</p>
            @endif
          </div>

          <!-- Back Button -->
          <div class="mt-8 pt-6 border-t border-gray-200">
            <a href="{{ route('files.index') }}" class="link-lime-text">
              &larr; Back to Files
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
