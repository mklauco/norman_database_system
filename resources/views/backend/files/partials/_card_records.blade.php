{{-- Records and ID ranges card. Expects $file and $mode ('view', 'edit' or 'create'). --}}
@php
  $editable = $mode !== 'view';
  $recordFields = ['number_of_records', 'analysis_number', 'source_number', 'method_number', 'main_id_from', 'main_id_to', 'source_id_from', 'source_id_to', 'method_id_from', 'method_id_to'];
  $recordsOpen = $mode !== 'create' || $errors->hasAny($recordFields);
  $numberValue = fn (string $key, bool $zeroDefault = false) => $editable
      ? old($key, $file->{$key} ?? ($zeroDefault ? 0 : null))
      : $file->{$key};
  $numberDisplay = fn ($value) => ($value === null || $value === '') ? null : number_format((float) $value, 0, '.', ' ');
@endphp
<x-files.card title="Records and ID ranges" :collapsible="$mode === 'create'" :open="$recordsOpen">
  @if($mode === 'edit' && $file->database_entity_id)
    <x-slot name="actions">
      <a
        href="{{ route('files.rescan', $file) }}"
        onclick="event.preventDefault(); if(confirm('Rescan this file? This will update the ID range and record count.')) { document.getElementById('rescan-form-{{ $file->id }}').submit(); }"
        title="Recalculate main_id_from, main_id_to and number_of_records from the database."
        class="cursor-pointer rounded-md bg-gray-600 px-4 py-2 text-sm text-white transition hover:bg-gray-700"
      >Rescan</a>
    </x-slot>
  @endif

  <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach(['number_of_records' => 'Number of Records', 'analysis_number' => 'Analysis Number', 'source_number' => 'Source Number', 'method_number' => 'Method Number'] as $key => $label)
      <x-files.field :name="$key" type="number" :label="$label" :editable="$editable" :value="$numberValue($key, $key === 'number_of_records')" :display="$numberDisplay($file->{$key})" :mono="true" />
    @endforeach
  </div>
  <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
    @foreach(['main_id_from' => 'Main ID From', 'main_id_to' => 'Main ID To', 'source_id_from' => 'Source ID From', 'source_id_to' => 'Source ID To', 'method_id_from' => 'Method ID From', 'method_id_to' => 'Method ID To'] as $key => $label)
      <x-files.field :name="$key" type="number" :label="$label" :editable="$editable" :value="$numberValue($key)" :display="$numberDisplay($file->{$key})" :mono="true" />
    @endforeach
  </div>
</x-files.card>
