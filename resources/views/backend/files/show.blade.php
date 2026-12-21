{{-- View page of a dataset, the same three columns as the edit page. Dataset and Administration come from `files`, Versions from `file_versions`. --}}
@php
  $hasMatrix = in_array($file->databaseEntity?->code, \App\Enums\DctMatrix::DATABASE_CODES, true) || $file->list_type || $file->matrice_dct;
  $matrixName = trim((string) $file->list_type) ?: \App\Enums\DctMatrix::tryFrom((int) $file->matrice_dct)?->label();
  $dateTime = fn ($date): ?string => $date?->format('Y-m-d H:i');
@endphp
<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full space-y-4 px-4 sm:px-6 lg:px-8">
      <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-3">
            <span class="rounded-sm bg-gray-200 px-3 py-1 font-mono text-lg font-bold text-gray-900">ID: {{ $file->id }}</span>
            <h1 class="min-w-0 break-words text-2xl font-semibold text-gray-900">{{ $file->name ?? $file->original_name ?? 'Unnamed File' }}</h1>
            @if($file->is_deleted)
              <span class="rounded-sm bg-red-600 px-2 py-1 text-sm text-white">DELETED</span>
            @endif
            @if($file->is_protected)
              <span class="rounded-sm bg-red-600 px-2 py-1 text-sm text-white">RESTRICTED</span>
            @endif
          </div>
          <a href="{{ route('files.index') }}" class="link-lime-text mt-1 inline-block text-sm">&larr; Back to the list</a>
        </div>
        <a href="{{ route('files.edit', $file) }}" class="btn-submit text-sm">Edit dataset</a>
      </header>

      <div class="grid grid-cols-1 gap-6 xl:grid-cols-2 xl:items-start min-[112.5rem]:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 grid-cols-1 gap-6 min-[112.5rem]:grid-cols-2 min-[112.5rem]:items-start">
          <section aria-labelledby="dataset-heading" class="min-w-0 rounded-lg border border-gray-300 bg-white p-5 shadow-xs">
            <h2 id="dataset-heading" class="text-xl font-semibold text-gray-900">Dataset</h2>
            <p class="text-sm text-gray-600">What the data is about</p>

            <div class="mt-4 grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
              <x-files.field class="sm:col-span-2" name="name" label="Dataset name" :editable="false" :display="$file->name" />
              <x-files.field name="database_entity_id" label="Database" :editable="false" :display="$file->databaseEntity?->name" />
              @if($hasMatrix)
                <x-files.field name="matrix" label="Matrix" :editable="false" :display="$matrixName" />
              @endif
              <x-files.field class="sm:col-span-2" name="template_id" label="DCT template used" :editable="false" :display="$file->template ? $file->template->name.($file->template->version ? ' (v'.$file->template->version.')' : '') : null" />
              <x-files.field name="project_id" label="Project" :editable="false" :display="$file->project ? $file->project->name.($file->project->abbreviation ? ' ('.$file->project->abbreviation.')' : '') : null" />
              <x-files.field name="is_protected" label="Who can see the data" :editable="false" :display="$file->is_protected ? 'Restricted' : 'Everybody'" />
              <x-files.field class="sm:col-span-2" name="description" type="textarea" label="Description" :editable="false" :display="$file->description" />
              <x-files.field name="doi" label="DOI" :editable="false" :display="$file->doi" :mono="true" />
              <x-files.field name="uploaded_by" label="Person responsible" :editable="false" :display="$file->uploader ? trim($file->uploader->first_name.' '.$file->uploader->last_name) : null" />
              <x-files.field name="is_deleted" label="Dataset state" :editable="false" :display="$file->is_deleted ? 'Deleted' : 'Active'" />
              <x-files.field name="created_at" label="Added to NDS" :editable="false" :display="$dateTime($file->created_at)" :mono="true" />
              <x-files.field name="updated_at" label="Last changed" :editable="false" :display="$dateTime($file->updated_at)" :mono="true" />
            </div>
          </section>

          <section aria-labelledby="administration-heading" class="min-w-0 rounded-lg border border-gray-200 bg-gray-50 p-5">
            <h2 id="administration-heading" class="text-lg font-semibold text-gray-800">Administration</h2>
            <p class="text-sm font-medium text-red-700">Where the records are in the database. Filled in after the data is loaded.</p>
            @include('backend.files.partials._administration_values')
          </section>
        </div>

        <div id="versions-area" class="min-w-0 rounded-lg border border-gray-300 border-t-4 border-t-lime-600 bg-white p-5">
          @include('backend.files.partials._versions')
        </div>
      </div>

      <section aria-labelledby="history-heading" class="rounded-lg border border-gray-300 bg-white p-5 shadow-xs">
        <div class="mb-3 flex items-center justify-between gap-3">
          <h2 id="history-heading" class="text-xl font-semibold text-gray-900">History</h2>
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
      </section>
    </div>
  </div>
</x-app-layout>
