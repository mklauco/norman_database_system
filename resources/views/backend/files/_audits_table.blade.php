{{-- Audit entries of DCT files and of their versions. Expects $audits; $showFile adds the File column.
     Version audits may carry dataset_id and version_label (set by the controller); both can be missing. --}}
@php
  $auditTextLimit = 120;
  $shortAuditText = fn (string $text): string => mb_strlen($text) > $auditTextLimit
      ? mb_substr($text, 0, $auditTextLimit).'…'
      : $text;
  $formatAuditValue = function (mixed $value): string {
      if ($value === null || $value === '') {
          return '—';
      }
      if (is_bool($value)) {
          return $value ? 'Yes' : 'No';
      }
      if (is_array($value)) {
          return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      }

      return (string) $value;
  };
@endphp
<div class="overflow-x-auto">
  <table class="table-standard w-full">
    <thead>
      <tr class="bg-gray-600 text-white">
        <th class="py-2 px-2 text-left whitespace-nowrap">Date (CET)</th>
        @if($showFile)
          <th class="py-2 px-2 text-left">File</th>
        @endif
        <th class="py-2 px-2 text-left">Event</th>
        <th class="py-2 px-2 text-left">User</th>
        <th class="py-2 px-2 text-left">Changes</th>
      </tr>
    </thead>
    <tbody>
      @foreach($audits as $audit)
        @php
          $isVersionAudit = $audit->auditable_type === \App\Models\Backend\FileVersion::class;
          $datasetId = $audit->dataset_id ?? ($isVersionAudit ? null : $audit->auditable_id);
          $versionLabel = $isVersionAudit ? $audit->version_label : null;
        @endphp
        <tr class="@if($loop->odd) bg-slate-100 @else bg-slate-200 @endif align-top">
          <td class="py-2 px-2 font-mono whitespace-nowrap">{{ $audit->created_at->timezone('Europe/Bratislava')->format('Y-m-d H:i:s') }}</td>
          @if($showFile)
            <td class="py-2 px-2 font-mono">
              @if($datasetId)
                <a href="{{ route('files.show', $datasetId) }}" class="link-lime-text">{{ $datasetId }}</a>
              @else
                —
              @endif
            </td>
          @endif
          <td class="py-2 px-2">
            <span class="px-1 py-0.5 text-xs font-medium rounded-sm
              @if($audit->event === 'created') bg-green-100 text-green-800
              @elseif($audit->event === 'updated') bg-amber-100 text-amber-800
              @elseif($audit->event === 'deleted') bg-red-100 text-red-800
              @else bg-gray-100 text-gray-800 @endif">
              {{ ucfirst($audit->event) }}
            </span>
            @if($isVersionAudit)
              <span class="block mt-1 text-xs text-gray-600">Version{{ $versionLabel ? ': '.$versionLabel : '' }}</span>
            @endif
          </td>
          <td class="py-2 px-2 whitespace-nowrap" title="IP: {{ $audit->ip_address ?? '—' }}">
            @if($audit->user)
              {{ $audit->user->full_name }}
            @else
              <span class="text-gray-500 italic">System</span>
            @endif
          </td>
          <td class="py-2 px-2 text-sm">
            @if($audit->event === 'updated')
              <div class="flex flex-col gap-1">
                @foreach($audit->old_values as $field => $oldValue)
                  @continue($field === 'files_record')
                  @php
                    $oldText = $formatAuditValue($oldValue);
                    $newText = $formatAuditValue($audit->new_values[$field] ?? null);
                  @endphp
                  <div class="min-w-0 break-all">
                    <span class="font-medium">{{ $field }}:</span>
                    <span class="text-red-700 line-through" @if(mb_strlen($oldText) > $auditTextLimit) title="{{ $oldText }}" @endif>{{ $shortAuditText($oldText) }}</span>
                    <span aria-hidden="true">→</span>
                    <span class="text-green-700" @if(mb_strlen($newText) > $auditTextLimit) title="{{ $newText }}" @endif>{{ $shortAuditText($newText) }}</span>
                    @if($field === 'file_path' && is_string($oldValue) && $oldValue !== '')
                      <a href="{{ route('files.audits.previous', $audit->id) }}" class="link-lime-text ml-1">download previous file</a>
                    @endif
                  </div>
                @endforeach
              </div>
            @elseif($audit->event === 'created' && $isVersionAudit)
              @php
                $newValues = $audit->new_values;
                $isFirstRecorded = filter_var($newValues['is_first_recorded'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $addedName = ($newValues['version_name'] ?? '') !== '' ? $newValues['version_name'] : ($isFirstRecorded ? 'First recorded' : null);
                $addedFile = $newValues['file_name'] ?? null;
                $addedText = ! empty($newValues['files_record'])
                    ? 'First recorded version copied from the dataset record'
                    : 'Version added'.($addedName ? ': '.$addedName : '');
                $addedText .= $addedFile ? ' (file: '.$addedFile.')' : '';
              @endphp
              <span @if(mb_strlen($addedText) > $auditTextLimit) title="{{ $addedText }}" @endif>{{ $shortAuditText($addedText) }}</span>
            @elseif($audit->event === 'created')
              Uploaded: {{ $formatAuditValue($audit->new_values['original_name'] ?? $audit->new_values['name'] ?? null) }}
            @elseif($audit->event === 'deleted')
              Record removed from the database
            @endif
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
