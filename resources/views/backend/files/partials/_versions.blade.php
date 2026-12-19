{{-- Versions table and its windows. Expects $file, $versions, $datasetHasProcessedVersion, $versionAudits, $receivers, $processors, $currentFileMissing, $fallbackFileName. --}}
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

  $config = [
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

@verbatim
<script>
  window.dctVersions = function (cfg) {
    const empty = {
      id: null,
      label: '',
      file_name: '',
      is_processed: false,
      urls: {},
      req: { name: false, delivery: false, processed_by: false, processed_at: false },
      defaults: {},
      view: [],
    };

    return {
      versions: cfg.versions,
      datasetFileName: cfg.datasetFileName,
      current: cfg.openId,
      errorsActive: cfg.openKey !== null,
      form: Object.assign({}, cfg.blank),
      touched: {},
      init() {
        if (cfg.openKey) {
          const base = cfg.openKey === 'add' ? {} : this.defaultsFor(cfg.openKey, cfg.openId);
          this.form = Object.assign({}, cfg.blank, base, cfg.old);
          this.touched = { received_at: true, received_by: true };
        }
      },
      get v() {
        return this.versions[this.current] || empty;
      },
      defaultsFor(win, id) {
        if (win === 'add') {
          return cfg.addDefaults;
        }
        const version = this.versions[id];
        return version && version.defaults[win] ? version.defaults[win] : {};
      },
      openWin(win, id = null) {
        this.current = id;
        this.errorsActive = false;
        this.touched = {};
        this.form = Object.assign({}, cfg.blank, this.defaultsFor(win, id));
        this.$nextTick(() => this.$dispatch('open-modal', 'version-' + win));
      },
      onOlderToggle() {
        const older = this.form.is_older_version;
        ['received_at', 'received_by'].forEach((key) => {
          if (!this.touched[key]) {
            this.form[key] = older ? '' : cfg.addDefaults[key];
          }
        });
      },
    };
  };
</script>
@endverbatim

<section class="mt-8" aria-labelledby="versions-heading" x-data="dctVersions(@js($config))">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h3 id="versions-heading" class="text-lg font-semibold text-gray-800">Versions</h3>
    <button type="button" class="btn-submit text-sm" x-on:click="openWin('add')">Add version</button>
  </div>

  <div class="overflow-x-auto rounded-lg border border-gray-200">
    <table class="w-full min-w-[48rem] text-left text-sm">
      <thead>
        <tr class="bg-gray-600 text-white">
          <th scope="col" class="px-3 py-2 font-medium">Version</th>
          <th scope="col" class="px-3 py-2 font-medium whitespace-nowrap">Received</th>
          <th scope="col" class="px-3 py-2 font-medium whitespace-nowrap">Processed</th>
          <th scope="col" class="px-3 py-2 text-right font-medium whitespace-nowrap">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-200">
        @forelse($versions as $version)
          @php
            $status = $version->status($datasetHasProcessedVersion);
            $missing = $version->isFileMissing();
            $isCopy = $version->isCopy();
            $locked = $version->is_rejected || $version->is_deleted;
            $sentence = $version->is_first_recorded ? $version->firstRecordedSentence() : null;
            $sender = $version->senderName();
          @endphp
          <tr class="align-top {{ $version->is_deleted ? 'bg-gray-100 text-gray-500' : 'bg-white' }}">
            <td class="px-3 py-3">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs text-gray-500">#{{ $version->id }}</span>
                @if($version->version_name)
                  <span class="font-semibold text-gray-900">{{ $version->version_name }}</span>
                @endif
                @if($version->is_first_recorded)
                  <span class="rounded-sm bg-gray-700 px-1.5 py-0.5 text-xs font-bold uppercase tracking-wide text-white">First recorded</span>
                @endif
              </div>
              @if($sentence)
                <p class="mt-1 text-xs text-gray-600">{{ $sentence }}</p>
              @endif
              <div class="mt-1 break-all text-gray-700">
                {{ $version->file_name ?: $unknown }}
                @if($missing)
                  <span class="ml-1 rounded-sm bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">File missing</span>
                @endif
              </div>
              @if($version->is_file_replaced)
                <p class="mt-1 flex items-start gap-1 text-xs text-amber-800">
                  <svg class="h-4 w-4 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" role="img" aria-label="File replaced">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                  </svg>
                  <span>The file of this version was replaced on <span class="font-mono">{{ $version->uploaded_at ? $version->uploaded_at->format('Y-m-d') : $unknown }}</span> by {{ $version->uploader ? $personName($version->uploader) : $unknown }}.</span>
                </p>
              @endif
            </td>
            <td class="px-3 py-3 whitespace-nowrap">
              @if($version->received_at)
                <div class="font-mono">{{ $version->received_at->format('Y-m-d') }}</div>
              @else
                <div class="italic text-gray-500">{{ $unknown }}</div>
              @endif
              <div class="text-xs text-gray-600">{{ $sender ?: $unknown }}</div>
            </td>
            <td class="px-3 py-3 whitespace-nowrap">
              <div class="flex items-center gap-3">
                <span class="inline-flex items-center rounded-sm px-2 py-0.5 text-xs font-medium {{ $statusClasses[$status] ?? 'bg-gray-200 text-gray-800' }}">{{ $status }}</span>
                @if($isSuper)
                  <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $version->is_processed ? 'true' : 'false' }}"
                    aria-label="Processed, version {{ $version->label() }}"
                    title="{{ $locked ? 'A rejected or deleted version cannot be switched.' : ($version->is_processed ? 'Switch off' : 'Switch on') }}"
                    @disabled($locked)
                    x-on:click="openWin('{{ $version->is_processed ? 'unprocess' : 'process' }}', {{ $version->id }})"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40 {{ $version->is_processed ? 'bg-green-600' : 'bg-gray-300' }}"
                  >
                    <span class="inline-block h-5 w-5 rounded-full bg-white shadow transition {{ $version->is_processed ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                  </button>
                @endif
              </div>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-1">
                <x-files.icon-action icon="view" label="View" x-on:click="openWin('view', {{ $version->id }})" />
                @unless($version->is_deleted)
                  <x-files.icon-action icon="edit" label="Edit" x-on:click="openWin('edit', {{ $version->id }})" />
                @endunless
                @unless($missing)
                  <x-files.icon-action icon="download" label="Download" :href="route('files.versions.download', ['file' => $file->id, 'version' => $version->id])" />
                @endunless
                <x-files.row-menu>
                  @unless($version->isFileFrozen() || $version->is_deleted)
                    <x-files.menu-item x-on:click="openWin('replace', {{ $version->id }})">Replace file</x-files.menu-item>
                  @endunless
                  @if($isCopy && $missing)
                    <x-files.menu-item x-on:click="openWin('attach', {{ $version->id }})">Attach file</x-files.menu-item>
                  @endif
                  <x-files.menu-item x-on:click="openWin('history', {{ $version->id }})">Change history</x-files.menu-item>
                  @if($isSuper)
                    @if($version->is_rejected)
                      <x-files.menu-item x-on:click="openWin('unreject', {{ $version->id }})">Undo rejection</x-files.menu-item>
                    @else
                      <x-files.menu-item x-on:click="openWin('reject', {{ $version->id }})">Reject</x-files.menu-item>
                    @endif
                  @endif
                  @if($version->is_deleted)
                    <x-files.menu-item x-on:click="openWin('restore', {{ $version->id }})">Restore</x-files.menu-item>
                  @elseif(! $version->is_first_recorded)
                    <x-files.menu-item tone="danger" x-on:click="openWin('delete', {{ $version->id }})">Mark as deleted</x-files.menu-item>
                  @endif
                </x-files.row-menu>
              </div>
            </td>
          </tr>
        @empty
          <tr class="bg-white align-top">
            <td class="px-3 py-3">
              <div class="break-all text-gray-700">
                {{ $file->original_name ?: $unknown }}
                @if($currentFileMissing)
                  <span class="ml-1 rounded-sm bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">File missing</span>
                @endif
              </div>
            </td>
            <td class="px-3 py-3 italic text-gray-500 whitespace-nowrap">{{ $unknown }}</td>
            <td class="px-3 py-3 whitespace-nowrap">
              <span class="inline-flex items-center rounded-sm px-2 py-0.5 text-xs font-medium {{ $statusClasses[FileVersion::STATUS_PROCESSED] }}">{{ FileVersion::STATUS_PROCESSED }}</span>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-1">
                <x-files.icon-action icon="view" label="View" x-on:click="openWin('view', 'dataset')" />
                @if($currentFileMissing)
                  <x-files.icon-action icon="attach" label="Attach file" x-on:click="openWin('attach', null)" />
                @else
                  <x-files.icon-action icon="download" label="Download" :href="route('files.download', $file)" />
                @endif
              </div>
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  {{-- Windows --}}
  @php $ownsAdd = $openKey === 'add'; @endphp
  <x-files.window name="add" title="Add version" :show="$ownsAdd" :owns="$ownsAdd" submit="Add version" :url="route('files.versions.store', $file)" :multipart="true" :upload="true" max-width="2xl">
    <p class="text-sm text-gray-600">File that is in the database now: <span class="font-medium text-gray-900">{{ $file->original_name ?: $unknown }}</span></p>
    <x-files.field type="file" id="add_file" name="file" label="DCT file" :required="true" :accept="$uploadAccept" :hint="$uploadHint" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
    @if($ownsAdd)
      <x-files.duplicate-warning :ids="$duplicateIds" :message="$duplicateMessage" condition="errorsActive && current === null" />
    @endif
    <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
      <input type="checkbox" name="is_older_version" value="1" x-model="form.is_older_version" x-on:change="onOlderToggle()" class="rounded-sm border-gray-300 text-lime-600 focus:ring-lime-500">
      This is an older version
    </label>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <x-files.field class="sm:col-span-2" id="add_version_name" name="version_name" label="Version name" :required="true" :maxlength="255" model="form.version_name" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field id="add_sender_first_name" name="sender_first_name" label="Sender first name" :maxlength="255" model="form.sender_first_name" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field id="add_sender_last_name" name="sender_last_name" label="Sender last name" req-expr="!form.is_older_version" :maxlength="255" model="form.sender_last_name" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field id="add_sender_email" name="sender_email" type="email" label="Sender email" :maxlength="255" model="form.sender_email" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field id="add_sender_organisation" name="sender_organisation" label="Sender organisation" :maxlength="255" model="form.sender_organisation" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field id="add_received_by" name="received_by" type="select" label="Received by" req-expr="!form.is_older_version" model="form.received_by" x-on:change="touched.received_by = true" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive">
        <option value="">Select a user</option>
        @foreach($receiverList as $option)
          <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
        @endforeach
      </x-files.field>
      <x-files.field id="add_received_at" name="received_at" type="date" label="Received on" req-expr="!form.is_older_version" :max="$today" model="form.received_at" x-on:input="touched.received_at = true" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field class="sm:col-span-2" id="add_email_text" name="email_text" type="textarea" label="Email text or notes" :rows="5" :maxlength="10000" model="form.email_text" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
      <x-files.field class="sm:col-span-2" id="add_change_notes" name="change_notes" type="textarea" label="What changed" :rows="3" :maxlength="2000" model="form.change_notes" bag="version" :show-errors="$ownsAdd" errors-expr="errorsActive" />
    </div>
  </x-files.window>

  @php $ownsAttach = $openKey === 'attach'; @endphp
  <x-files.window name="attach" title="Attach file" :show="$ownsAttach" :owns="$ownsAttach" submit="Attach file" :url="route('files.versions.attach-file', $file)" :multipart="true" :upload="true" :with-version="false">
    <p class="text-sm text-gray-600">The file of this record is missing on the server: <span class="font-medium text-gray-900" x-text="v.file_name || datasetFileName || 'Unknown'"></span></p>
    <x-files.field type="file" id="attach_file" name="file" label="New file" :required="true" :accept="$uploadAccept" :hint="$uploadHint" bag="version" :show-errors="$ownsAttach" errors-expr="errorsActive" />
    @if($ownsAttach)
      <x-files.duplicate-warning :ids="$duplicateIds" :message="$duplicateMessage" condition="errorsActive" />
    @endif
  </x-files.window>

  @php $ownsEdit = $openKey === 'edit'; @endphp
  <x-files.window name="edit" title="Edit version" :show="$ownsEdit" :owns="$ownsEdit" submit="Save" method="PATCH" bind="v.urls.update" :with-version="true" max-width="2xl">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <x-files.field class="sm:col-span-2" id="edit_version_name" name="version_name" label="Version name" req-expr="v.req.name" :maxlength="255" model="form.version_name" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field id="edit_sender_first_name" name="sender_first_name" label="Sender first name" :maxlength="255" model="form.sender_first_name" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field id="edit_sender_last_name" name="sender_last_name" label="Sender last name" req-expr="v.req.delivery" :maxlength="255" model="form.sender_last_name" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field id="edit_sender_email" name="sender_email" type="email" label="Sender email" :maxlength="255" model="form.sender_email" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field id="edit_sender_organisation" name="sender_organisation" label="Sender organisation" :maxlength="255" model="form.sender_organisation" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      @foreach($receiverVariants as $variant)
        <template x-if="{{ $variant['when'] }}">
          <x-files.field id="edit_received_by" name="received_by" type="select" label="Received by" req-expr="v.req.delivery" model="form.received_by" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive">
            <option value="">Select a user</option>
            @foreach($receiverList as $option)
              <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
            @endforeach
            @if($variant['extra'])
              <option value="{{ $variant['extra']['id'] }}">{{ $variant['extra']['name'] }}</option>
            @endif
          </x-files.field>
        </template>
      @endforeach
      <x-files.field id="edit_received_at" name="received_at" type="date" label="Received on" req-expr="v.req.delivery" :max="$today" model="form.received_at" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field class="sm:col-span-2" id="edit_email_text" name="email_text" type="textarea" label="Email text or notes" :rows="5" :maxlength="10000" model="form.email_text" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      <x-files.field class="sm:col-span-2" id="edit_change_notes" name="change_notes" type="textarea" label="What changed" :rows="3" :maxlength="2000" model="form.change_notes" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      @if($isSuper)
        @foreach($processorVariants as $variant)
          <template x-if="{{ $variant['when'] }}">
            <x-files.field id="edit_processed_by" name="processed_by" type="select" label="Processed by" req-expr="v.req.processed_by" model="form.processed_by" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive">
              <option value="">Select a user</option>
              @foreach($processorList as $option)
                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
              @endforeach
              @if($variant['extra'])
                <option value="{{ $variant['extra']['id'] }}">{{ $variant['extra']['name'] }}</option>
              @endif
            </x-files.field>
          </template>
        @endforeach
        <x-files.field id="edit_processed_at" name="processed_at" type="date" label="Processed on" req-expr="v.req.processed_at" :max="$today" model="form.processed_at" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
        <x-files.field class="sm:col-span-2" id="edit_processing_notes" name="processing_notes" type="textarea" label="Processing notes" :rows="3" :maxlength="2000" model="form.processing_notes" bag="version" :show-errors="$ownsEdit" errors-expr="errorsActive" />
      @endif
    </div>
  </x-files.window>

  @php $ownsReplace = $openKey === 'replace'; @endphp
  <x-files.window name="replace" title="Replace file" :show="$ownsReplace" :owns="$ownsReplace" submit="Replace file" method="POST" bind="v.urls.replace" :multipart="true" :upload="true" :with-version="true">
    <p class="text-sm text-gray-600">Current file: <span class="font-medium text-gray-900" x-text="v.file_name || 'Unknown'"></span></p>
    <p class="text-sm text-gray-600">The old file stays on the server and can be downloaded from the audit log.</p>
    <x-files.field type="file" id="replace_file" name="file" label="New file" :required="true" :accept="$uploadAccept" :hint="$uploadHint" bag="version" :show-errors="$ownsReplace" errors-expr="errorsActive" />
    @if($ownsReplace)
      <x-files.duplicate-warning :ids="$duplicateIds" :message="$duplicateMessage" :condition="'errorsActive && current === '.($openId ?? 'null')" />
    @endif
  </x-files.window>

  @php $ownsProcess = $openKey === 'process'; @endphp
  <x-files.window name="process" title="Processed, switch on" :show="$ownsProcess" :owns="$ownsProcess" submit="Switch on" method="PATCH" bind="v.urls.process" :with-version="true">
    <p class="text-sm text-gray-600">The dataset will use this file: <span class="font-medium text-gray-900" x-text="v.file_name || 'Unknown'"></span></p>
    <p class="text-sm text-gray-600">A version of this dataset that is switched on now will be switched off.</p>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <x-files.field id="process_processed_by" name="processed_by" type="select" label="Processed by" :required="true" model="form.processed_by" bag="version" :show-errors="$ownsProcess" errors-expr="errorsActive">
        <option value="">Select a user</option>
        @foreach($processorList as $option)
          <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
        @endforeach
      </x-files.field>
      <x-files.field id="process_processed_at" name="processed_at" type="date" label="Processed on" :required="true" :max="$today" model="form.processed_at" bag="version" :show-errors="$ownsProcess" errors-expr="errorsActive" />
      <x-files.field class="sm:col-span-2" id="process_processing_notes" name="processing_notes" type="textarea" label="Processing notes" :rows="3" :maxlength="2000" model="form.processing_notes" bag="version" :show-errors="$ownsProcess" errors-expr="errorsActive" />
    </div>
  </x-files.window>

  @php $ownsUnprocess = $openKey === 'unprocess'; @endphp
  <x-files.window name="unprocess" title="Processed, switch off" :show="$ownsUnprocess" :owns="$ownsUnprocess" submit="Switch off" method="PATCH" bind="v.urls.unprocess" :with-version="true">
    <p class="text-sm text-gray-600">After switching off, the dataset will use this file: <span class="font-medium text-gray-900">{{ $fallbackFileName ?: $unknown }}</span></p>
  </x-files.window>

  @php $ownsReject = $openKey === 'reject'; @endphp
  <x-files.window name="reject" title="Reject version" :show="$ownsReject" :owns="$ownsReject" submit="Reject" method="PATCH" bind="v.urls.reject" :danger="true" :with-version="true" block-expr="v.is_processed">
    <p class="text-sm text-gray-600">A rejected version stays in the list and can be viewed and downloaded. The rejection can be undone at any time.</p>
    <p class="rounded-sm border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" x-show="v.is_processed" style="display: none;">This version is in the database. Switch it off first.</p>
    <x-files.field id="reject_rejection_reason" name="rejection_reason" type="textarea" label="Reason" :required="true" :rows="4" :maxlength="2000" model="form.rejection_reason" bag="version" :show-errors="$ownsReject" errors-expr="errorsActive" />
  </x-files.window>

  @php $ownsUnreject = $openKey === 'unreject'; @endphp
  <x-files.window name="unreject" title="Undo rejection" :show="$ownsUnreject" :owns="$ownsUnreject" submit="Undo rejection" method="PATCH" bind="v.urls.unreject" :with-version="true">
    <p class="text-sm text-gray-600">The version will be usable again.</p>
  </x-files.window>

  @php $ownsDelete = $openKey === 'delete'; @endphp
  <x-files.window name="delete" title="Mark as deleted" :show="$ownsDelete" :owns="$ownsDelete" submit="Mark as deleted" method="PATCH" bind="v.urls.delete" :danger="true" :with-version="true" block-expr="v.is_processed">
    <p class="text-sm text-gray-600">Use this for a version uploaded by mistake. The version and its file are kept, and it can be restored.</p>
    <p class="rounded-sm border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" x-show="v.is_processed" style="display: none;">This version is in the database. Switch it off first.</p>
  </x-files.window>

  @php $ownsRestore = $openKey === 'restore'; @endphp
  <x-files.window name="restore" title="Restore version" :show="$ownsRestore" :owns="$ownsRestore" submit="Restore" method="PATCH" bind="v.urls.restore" :with-version="true">
    <p class="text-sm text-gray-600">The version will no longer be marked as deleted.</p>
  </x-files.window>

  <x-files.window name="view" title="Version" max-width="3xl">
    <dl class="grid max-h-[65vh] grid-cols-1 gap-x-6 gap-y-3 overflow-y-auto sm:grid-cols-2">
      <template x-for="item in v.view" :key="item.label">
        <div class="min-w-0" x-bind:class="item.long ? 'sm:col-span-2' : ''">
          <dt class="text-xs font-medium text-gray-500" x-text="item.label"></dt>
          <dd class="break-words whitespace-pre-wrap text-sm text-gray-900" x-bind:class="{ 'font-mono': item.mono && !item.empty, 'italic text-gray-500': item.empty }" x-text="item.value"></dd>
        </div>
      </template>
    </dl>
  </x-files.window>

  <x-files.window name="history" title="Change history" max-width="5xl">
    @foreach($versions as $version)
      <template x-if="current === {{ $version->id }}">
        <div>
          <p class="mb-3 text-sm text-gray-600">Version <span class="font-mono">#{{ $version->id }}</span> <span class="font-semibold text-gray-900">{{ $version->label() }}</span></p>
          @php $historyAudits = $versionAudits->get($version->id, collect()); @endphp
          @if($historyAudits->isNotEmpty())
            <div class="max-h-[60vh] overflow-y-auto">
              @include('backend.files._audits_table', ['audits' => $historyAudits, 'showFile' => false])
            </div>
          @else
            <p class="text-sm text-gray-500">No changes recorded yet.</p>
          @endif
        </div>
      </template>
    @endforeach
  </x-files.window>
</section>
