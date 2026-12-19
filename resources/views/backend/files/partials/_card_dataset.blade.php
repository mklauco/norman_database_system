{{-- Dataset card. Expects $file and $mode ('view', 'edit' or 'create'). --}}
@php
  $editable = $mode !== 'view';
  $val = fn (string $key, mixed $default) => $editable ? old($key, $default) : $default;
  $cardDate = fn ($date): ?string => $date ? $date->format('Y-m-d H:i:s') : null;
@endphp
<x-files.card title="Dataset">
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-files.field class="lg:col-span-2" name="name" label="Display Name" :editable="$editable" :value="$val('name', $file->name)" :maxlength="255" placeholder="Enter a display name" />

    <x-files.field name="database_entity_id" type="select" label="Database" :editable="$editable" :display="$file->databaseEntity?->name">
      @if($editable)
        <option value="">-- No Database Entity --</option>
        @foreach($databaseEntities as $databaseEntity)
          <option value="{{ $databaseEntity->id }}" @selected((string) old('database_entity_id', $file->database_entity_id) === (string) $databaseEntity->id)>{{ $databaseEntity->name }}</option>
        @endforeach
      @endif
    </x-files.field>

    <x-files.field name="project_id" type="select" label="Project" :editable="$editable" :display="$file->project ? $file->project->name.($file->project->abbreviation ? ' ('.$file->project->abbreviation.')' : '') : null">
      @if($editable)
        <option value="">-- No Project --</option>
        @foreach($projects as $project)
          <option value="{{ $project->id }}" @selected((string) old('project_id', $file->project_id) === (string) $project->id)>{{ $project->name }}@if($project->abbreviation) ({{ $project->abbreviation }})@endif</option>
        @endforeach
      @endif
    </x-files.field>

    <x-files.field name="template_id" type="select" label="Template" :editable="$editable" :display="$file->template?->name">
      @if($editable)
        <option value="">-- No Template --</option>
        @foreach($templates as $template)
          <option value="{{ $template->id }}" @selected((string) old('template_id', $file->template_id) === (string) $template->id)>{{ $template->name }}@if(isset($template->version)) (v{{ $template->version }})@endif @unless($template->is_active)(archived)@endunless</option>
        @endforeach
      @endif
    </x-files.field>

    <x-files.field name="doi" label="DOI" :editable="$editable" :value="$val('doi', $file->doi)" :maxlength="255" placeholder="e.g., 10.60954/empodat.xxxx" :mono="true">
      @if($editable)
        <x-slot name="labelExtra">
          <button type="button" onclick="document.getElementById('doi-info-modal').classList.remove('hidden')" class="ml-2 text-xs text-gray-500 hover:text-gray-700 underline">More info</button>
        </x-slot>
      @endif
    </x-files.field>

    <x-files.field name="list_type" label="List Type" :editable="$editable" :value="$val('list_type', $file->list_type)" :maxlength="255" placeholder="e.g., SW, GW, SEDIMENT" />

    <x-files.field name="matrice_dct" type="number" label="Matrice DCT" :editable="$editable" :value="$val('matrice_dct', $file->matrice_dct)" :mono="true" />

    <x-files.field name="is_protected" type="select" label="Protection" :editable="$editable">
      @if($editable)
        <option value="0" @selected((string) old('is_protected', (int) $file->is_protected) === '0')>Unprotected</option>
        <option value="1" @selected((string) old('is_protected', (int) $file->is_protected) === '1')>Protected</option>
      @elseif($file->is_protected)
        <span class="inline-flex items-center rounded-sm bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">Protected</span>
      @else
        <span class="inline-flex items-center rounded-sm bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Unprotected</span>
      @endif
    </x-files.field>

    @if($mode !== 'create')
      <x-files.field name="is_deleted" type="select" label="Status" :editable="$editable">
        @if($editable)
          <option value="0" @selected((string) old('is_deleted', (int) $file->is_deleted) === '0')>Active</option>
          <option value="1" @selected((string) old('is_deleted', (int) $file->is_deleted) === '1')>Deleted</option>
        @elseif($file->is_deleted)
          <span class="inline-flex items-center rounded-sm bg-red-600 px-2 py-0.5 text-xs font-medium text-white">Deleted</span>
        @else
          <span class="inline-flex items-center rounded-sm bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Active</span>
        @endif
      </x-files.field>
    @endif

    @if($editable)
      <div class="min-w-0">
        <label class="mb-1 block text-sm font-medium text-gray-700">Uploaded By</label>
        @livewire('backend.user-search', ['selectedUserId' => old('uploaded_by', $file->uploaded_by) ? (int) old('uploaded_by', $file->uploaded_by) : null, 'compact' => true])
        @error('uploaded_by')
          <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
      </div>
    @else
      <x-files.field name="uploaded_by" label="Uploaded By" :editable="false">
        @if($file->uploader)
          <div>{{ $file->uploader->first_name }} {{ $file->uploader->last_name }}</div>
          <div class="text-xs text-gray-600">{{ $file->uploader->email }}</div>
        @endif
      </x-files.field>

      @php $uploadDate = $file->uploaded_at ?? $file->created_at; @endphp
      <x-files.field name="uploaded_at" label="Upload Date" :editable="false">
        @if($uploadDate)
          <span class="font-mono">{{ $uploadDate->format('Y-m-d H:i:s') }}</span>
          <div class="text-xs text-gray-600">{{ $uploadDate->diffForHumans() }}</div>
        @endif
      </x-files.field>

      <x-files.field name="created_at" label="Created At" :editable="false">
        @if($file->created_at)
          <span class="font-mono">{{ $file->created_at->format('Y-m-d H:i:s') }}</span>
          <div class="text-xs text-gray-600">{{ $file->created_at->diffForHumans() }}</div>
        @endif
      </x-files.field>

      <x-files.field name="updated_at" label="Last Modified" :editable="false">
        @if($file->updated_at)
          <span class="font-mono">{{ $file->updated_at->format('Y-m-d H:i:s') }}</span>
          <div class="text-xs text-gray-600">{{ $file->updated_at->diffForHumans() }}</div>
        @endif
      </x-files.field>
    @endif
  </div>
</x-files.card>
