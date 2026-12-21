{{-- Administration of a dataset as plain values: the view page, and the edit page for an admin who is not a super_admin. Expects $file. --}}
@php
  $valueTarget = \App\Services\Backend\RescanTargets::find($file->databaseEntity?->code);
  $valueRows = [
      ['label' => 'Records', 'table' => $valueTarget?->table, 'count' => $file->number_of_records ?: ($file->analysis_number ?? 0), 'from' => $file->main_id_from, 'to' => $file->main_id_to],
      ['label' => 'Data sources', 'table' => $valueTarget?->sourceTable, 'count' => $file->source_number, 'from' => $file->source_id_from, 'to' => $file->source_id_to],
      ['label' => 'Analytical methods', 'table' => $valueTarget?->methodTable, 'count' => $file->method_number, 'from' => $file->method_id_from, 'to' => $file->method_id_to],
  ];
@endphp
<div class="mt-4 space-y-5">
  <div class="min-w-0">
    <h3 class="text-sm font-semibold text-gray-800">Records in the database</h3>
    <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(8rem,auto)_minmax(0,0.8fr)_minmax(0,1fr)_minmax(0,1fr)] sm:gap-x-3 sm:gap-y-2">
      <div class="hidden sm:contents" aria-hidden="true">
        <span></span>
        <span class="text-xs font-medium text-gray-600">Count</span>
        <span class="text-xs font-medium text-gray-600">First ID</span>
        <span class="text-xs font-medium text-gray-600">Last ID</span>
      </div>
      @foreach($valueRows as $row)
        <div class="grid grid-cols-1 gap-1 rounded-md border border-gray-200 bg-white p-3 sm:contents">
          <div class="min-w-0 text-sm font-medium text-gray-800">
            {{ $row['label'] }}
            @if($row['table'])
              <span class="block font-mono text-xs font-normal text-gray-500">{{ $row['table'] }}</span>
            @else
              <span class="block text-xs font-normal italic text-gray-500">Not used by this database</span>
            @endif
          </div>
          @foreach(['count' => 'Count', 'from' => 'First ID', 'to' => 'Last ID'] as $part => $partLabel)
            <div class="min-w-0 text-sm text-gray-900">
              <span class="text-xs text-gray-600 sm:hidden">{{ $partLabel }}</span>
              @if($row[$part] !== null)
                <span class="font-mono">{{ number_format((float) $row[$part], 0, '.', ' ') }}</span>
              @else
                <span class="italic text-gray-500">{{ $row['table'] ? 'Unknown' : '-' }}</span>
              @endif
            </div>
          @endforeach
        </div>
      @endforeach
    </div>
  </div>

  <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
    <x-files.field class="sm:col-span-2" name="note" type="textarea" label="Internal note" :editable="false" :value="$file->note" />
  </div>
</div>
