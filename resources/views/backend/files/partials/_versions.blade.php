{{-- Versions and their windows. Expects $file, $versions, $datasetHasProcessedVersion, $versionAudits, $receivers, $processors, $currentFileMissing, $fallbackFileName.
     Optional: $variant ('table' on the view page, 'cards' on the edit page), $returnTo ('show' or 'edit'), $guardForm (id of a form whose unsaved changes are checked before a window that saves). --}}
@use('App\Models\Backend\FileVersion')
@use('App\Services\Backend\FileVersionService')
@php
  $isSuper = (bool) auth()->user()?->hasRole('super_admin');
  $userId = auth()->id();
  $today = FileVersionService::today()->format('Y-m-d');
  $windowState = session('version_window');
  $openKey = is_array($windowState) ? ($windowState['key'] ?? null) : null;
  $openId = is_array($windowState) ? ($windowState['version_id'] ?? null) : null;
  $openId = is_numeric($openId) ? (int) $openId : null;
  $duplicateIds = collect(session('duplicate_file_ids', []))
      ->filter(fn ($id) => is_numeric($id))
      ->map(fn ($id) => (int) $id)
      ->values();
  $duplicateMessage = $errors->getBag('version')->first('confirm_duplicate');

  $unknown = 'Unknown';
  $text = fn ($value): string => $value === null ? '' : (string) $value;
  $personName = fn ($user): string => $user ? trim($user->last_name.', '.$user->first_name, ' ,') : '';
  $dateOnly = fn ($date): string => $date ? $date->format('Y-m-d') : '';
  $dateTime = fn ($date): string => $date ? $date->format('Y-m-d H:i:s') : '';
  $yesNo = fn ($flag): string => $flag ? 'Yes' : 'No';
  $row = fn (string $label, ?string $value, bool $mono = false, bool $long = false): array => [
      'label' => $label,
      'value' => ($value === null || $value === '') ? $unknown : $value,
      'empty' => $value === null || $value === '',
      'mono' => $mono,
      'long' => $long,
  ];

  $receiverOptions = $receivers->mapWithKeys(fn ($user) => [(string) $user->id => ['id' => (string) $user->id, 'name' => $personName($user)]]);
  $processorOptions = $processors->mapWithKeys(fn ($user) => [(string) $user->id => ['id' => (string) $user->id, 'name' => $personName($user)]]);
  $extraReceivers = [];
  $extraProcessors = [];
  foreach ($versions as $version) {
      if ($version->received_by && ! $receiverOptions->has((string) $version->received_by) && $version->receiver) {
          $extraReceivers[$version->id] = ['id' => (string) $version->received_by, 'name' => $personName($version->receiver)];
      }
      if ($version->processed_by && ! $processorOptions->has((string) $version->processed_by) && $version->processor) {
          $extraProcessors[$version->id] = ['id' => (string) $version->processed_by, 'name' => $personName($version->processor)];
      }
  }
  $receiverVariants = [['when' => '!'.\Illuminate\Support\Js::from(array_keys($extraReceivers)).'.includes(current)', 'extra' => null]];
  foreach ($extraReceivers as $versionId => $extra) {
      $receiverVariants[] = ['when' => 'current === '.$versionId, 'extra' => $extra];
  }
  $processorVariants = [['when' => '!'.\Illuminate\Support\Js::from(array_keys($extraProcessors)).'.includes(current)', 'extra' => null]];
  foreach ($extraProcessors as $versionId => $extra) {
      $processorVariants[] = ['when' => 'current === '.$versionId, 'extra' => $extra];
  }

  $formKeys = [
      'version_name', 'sender_first_name', 'sender_last_name', 'sender_email', 'sender_organisation',
      'received_by', 'received_at', 'email_text', 'change_notes',
      'processed_by', 'processed_at', 'processing_notes', 'rejection_reason',
  ];
  $blank = array_fill_keys($formKeys, '');
  $blank['is_older_version'] = false;

  $deliveryKeys = ['version_name', 'sender_first_name', 'sender_last_name', 'sender_email', 'sender_organisation', 'received_by', 'received_at', 'email_text', 'change_notes'];
  $windowFields = [
      'add' => $deliveryKeys,
      'edit' => array_merge($deliveryKeys, ['processed_by', 'processed_at', 'processing_notes']),
      'process' => ['processed_by', 'processed_at', 'processing_notes'],
      'reject' => ['rejection_reason'],
  ];
  $old = [];
  $oldInput = session()->getOldInput();
  foreach ($windowFields[$openKey] ?? [] as $key) {
      if (array_key_exists($key, $oldInput) && ! is_array($oldInput[$key])) {
          $old[$key] = (string) $oldInput[$key];
      }
  }
  if ($openKey === 'add') {
      $old['is_older_version'] = in_array(old('is_older_version'), [1, '1', true, 'on', 'true'], true);
  }

  $addDefaults = [
      'received_at' => $today,
      'received_by' => $receivers->contains('id', $userId) ? (string) $userId : '',
      'is_older_version' => false,
  ];

  $payload = [];
  foreach ($versions as $version) {
      $id = $version->id;
      $routeArgs = ['file' => $file->id, 'version' => $id];
      $payload[$id] = [
          'id' => $id,
          'label' => $version->label(),
          'file_name' => $text($version->file_name),
          'is_processed' => (bool) $version->is_processed,
          'urls' => [
              'update' => route('files.versions.update', $routeArgs),
              'replace' => route('files.versions.replace-file', $routeArgs),
              'process' => route('files.versions.process', $routeArgs),
              'unprocess' => route('files.versions.unprocess', $routeArgs),
              'reject' => route('files.versions.reject', $routeArgs),
              'unreject' => route('files.versions.unreject', $routeArgs),
              'delete' => route('files.versions.delete', $routeArgs),
              'restore' => route('files.versions.restore', $routeArgs),
          ],
          'req' => [
              'name' => ! $version->is_first_recorded,
              'delivery' => ! $version->is_older_version && ! $version->isCopy(),
              'processed_by' => $version->is_processed && $version->processed_by !== null,
              'processed_at' => $version->is_processed && $version->processed_at !== null,
          ],
          'defaults' => [
              'edit' => [
                  'version_name' => $text($version->version_name),
                  'sender_first_name' => $text($version->sender_first_name),
                  'sender_last_name' => $text($version->sender_last_name),
                  'sender_email' => $text($version->sender_email),
                  'sender_organisation' => $text($version->sender_organisation),
                  'received_by' => $text($version->received_by),
                  'received_at' => $dateOnly($version->received_at),
                  'email_text' => $text($version->email_text),
                  'change_notes' => $text($version->change_notes),
                  'processed_by' => $text($version->processed_by),
                  'processed_at' => $dateOnly($version->processed_at),
                  'processing_notes' => $text($version->processing_notes),
              ],
              'process' => [
                  'processed_by' => $processors->contains('id', $userId) ? (string) $userId : '',
                  'processed_at' => $today,
                  'processing_notes' => $text($version->processing_notes),
              ],
              'reject' => ['rejection_reason' => ''],
          ],
          'view' => [
              $row('Version number', (string) $id, true),
              $row('Dataset number', (string) $version->file_id, true),
              $row('Version name', $version->version_name),
              $row('First recorded version', $yesNo($version->is_first_recorded)),
              $row('Older version', $yesNo($version->is_older_version)),
              $row('File name', $version->file_name, false, true),
              $row('File path', $version->file_path, true, true),
              $row('File size', $version->formatted_file_size),
              $row('File type', $version->mime_type),
              $row('Checksum (SHA-256)', $version->checksum, true, true),
              $row('File replaced later', $yesNo($version->is_file_replaced)),
              $row('Sender first name', $version->sender_first_name),
              $row('Sender last name', $version->sender_last_name),
              $row('Sender email', $version->sender_email),
              $row('Sender organisation', $version->sender_organisation),
              $row('Received by', $personName($version->receiver)),
              $row('Received on', $dateOnly($version->received_at), true),
              $row('Email text', $version->email_text, false, true),
              $row('What changed', $version->change_notes, false, true),
              $row('Uploaded by', $personName($version->uploader)),
              $row('Uploaded at', $dateTime($version->uploaded_at), true),
              $row('Processed', $yesNo($version->is_processed)),
              $row('Processed by', $personName($version->processor)),
              $row('Processed on', $dateOnly($version->processed_at), true),
              $row('Processing notes', $version->processing_notes, false, true),
              $row('Rejected', $yesNo($version->is_rejected)),
              $row('Reason for rejection', $version->rejection_reason, false, true),
              $row('Marked as deleted', $yesNo($version->is_deleted)),
              $row('Copy of the dataset record', $version->files_record ? json_encode($version->files_record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, true, true),
              $row('Created at', $dateTime($version->created_at), true),
              $row('Last modified', $dateTime($version->updated_at), true),
          ],
      ];
  }

  if ($versions->isEmpty()) {
      $payload['dataset'] = [
          'id' => 'dataset',
          'label' => $file->original_name ?: $unknown,
          'file_name' => $text($file->original_name),
          'is_processed' => true,
          'urls' => [],
          'req' => ['name' => false, 'delivery' => false, 'processed_by' => false, 'processed_at' => false],
          'defaults' => [],
          'view' => [
              $row('File name', $file->original_name, false, true),
              $row('File path', $file->file_path, true, true),
              $row('File size', $file->formatted_file_size),
              $row('File type', $file->mime_type),
              $row('Uploaded by', $personName($file->uploader)),
              $row('Uploaded at', $dateTime($file->uploaded_at), true),
          ],
      ];
  }

  $variant = $variant ?? 'table';
  $returnTo = $returnTo ?? 'show';
  $guardForm = $guardForm ?? null;
  $addLabel = $variant === 'cards' ? 'Upload new version' : 'Add version';

  $config = [
      'returnTo' => $returnTo,
      'guardForm' => $guardForm,
      'versions' => $payload,
      'openKey' => $openKey,
      'openId' => $openId,
      'old' => $old,
      'blank' => $blank,
      'addDefaults' => $addDefaults,
      'datasetFileName' => $text($file->original_name),
  ];

  $statusClasses = [
      FileVersion::STATUS_PROCESSED => 'bg-green-100 text-green-800',
      FileVersion::STATUS_NOT_PROCESSED_YET => 'bg-amber-100 text-amber-800',
      FileVersion::STATUS_NOT_PROCESSED => 'bg-gray-200 text-gray-800',
      FileVersion::STATUS_REJECTED => 'bg-orange-100 text-orange-800',
      FileVersion::STATUS_DELETED => 'bg-red-600 text-white',
  ];
  $receiverList = $receiverOptions->values();
  $processorList = $processorOptions->values();
  $uploadAccept = '.xlsx,.xls,.xlsb,.xlsm,.csv,.txt,.zip,.pdf';
  $uploadHint = 'Up to 100 MB. Allowed: xlsx, xls, xlsb, xlsm, csv, txt, zip, pdf.';
@endphp

@include('backend.files.partials._versions_script')

@if($variant === 'cards')
<section class="min-w-0" aria-labelledby="versions-heading" x-data="dctVersions(@js($config))">
  <div class="flex flex-col gap-3">
    <div>
      <h2 id="versions-heading" class="text-xl font-semibold text-gray-900">Versions</h2>
      <p class="mt-1 text-sm text-gray-600">The DCT files received for this dataset</p>
    </div>
    <button type="button" class="btn-submit w-full text-center" x-on:click="openWin('add')">Upload new version</button>
  </div>

  <div class="mt-4">
    @include('backend.files.partials._versions_list_cards')
  </div>

  @include('backend.files.partials._versions_windows')
</section>
@else
<section class="mt-8" aria-labelledby="versions-heading" x-data="dctVersions(@js($config))">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h3 id="versions-heading" class="text-lg font-semibold text-gray-800">Versions</h3>
    <button type="button" class="btn-submit text-sm" x-on:click="openWin('add')">Add version</button>
  </div>

  @include('backend.files.partials._versions_list_table')

  @include('backend.files.partials._versions_windows')
</section>
@endif
