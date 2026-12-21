{{-- The windows of the versions. Variables come from _versions. --}}
  {{-- Windows --}}
  @php $ownsAdd = $openKey === 'add'; @endphp
  <x-files.window name="add" title="{{ $addLabel }}" :show="$ownsAdd" :owns="$ownsAdd" submit="{{ $addLabel }}" :url="route('files.versions.store', $file)" :multipart="true" :upload="true" max-width="2xl">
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
          <p class="mb-3 text-sm text-gray-600">Version <span class="font-semibold text-gray-900">{{ $version->label() }}</span> <span class="text-xs text-gray-400">(internal ID: <span class="font-mono">{{ $version->id }}</span>)</span></p>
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
