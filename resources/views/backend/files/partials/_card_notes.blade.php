{{-- Notes card. Expects $file and $mode ('view', 'edit' or 'create'). --}}
@php $editable = $mode !== 'view';
  $val = fn (string $key, mixed $default) => $editable ? old($key, $default) : $default; @endphp
<x-files.card title="Notes">
  <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    <x-files.field name="description" type="textarea" label="Description" :editable="$editable" :value="$val('description', $file->description)" :rows="4" :maxlength="2000" placeholder="File description..." />
    <x-files.field name="processing_notes" type="textarea" label="Processing Notes" :editable="$editable" :value="$val('processing_notes', $file->processing_notes)" :rows="4" :maxlength="2000" placeholder="Processing notes..." />
    <x-files.field name="note" type="textarea" label="Note" :editable="$editable" :value="$val('note', $file->note)" :rows="4" :maxlength="2000" placeholder="Additional notes..." />
  </div>
</x-files.card>
