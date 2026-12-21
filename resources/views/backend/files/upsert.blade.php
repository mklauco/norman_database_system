{{-- Upload of a new dataset: one request creates the dataset (`files`) and its first version (`file_versions`). The edit page is edit.blade.php. --}}
@use('App\Services\Backend\FileVersionService')
@php
  $isSuperAdmin = auth()->user()?->hasRole('super_admin') ?? false;
  $uploadedBy = old('uploaded_by', auth()->id());

  $matrixEntityIds = $databaseEntities->whereIn('code', \App\Enums\DctMatrix::DATABASE_CODES)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
  $rescanByEntity = $databaseEntities->mapWithKeys(fn ($entity): array => [$entity->id => \App\Services\Backend\RescanTargets::find($entity->code)?->toPage()])->all();
  $sharedNames = $databaseEntities->groupBy('name')->filter(fn ($group): bool => $group->count() > 1)->keys()->all();
  $entityLabel = fn ($entity): string => $entity->name.(in_array($entity->name, $sharedNames, true) ? ' ('.$entity->code.')' : '');
  $selectedDb = (string) old('database_entity_id', '');

  $recordRows = [
      ['label' => 'Records', 'used' => 'true', 'table' => 'target ? target.table : \'\'', 'count' => 'number_of_records', 'from' => 'main_id_from', 'to' => 'main_id_to'],
      ['label' => 'Data sources', 'used' => 'usesSources', 'table' => 'target ? target.sourceTable : \'\'', 'count' => 'source_number', 'from' => 'source_id_from', 'to' => 'source_id_to'],
      ['label' => 'Analytical methods', 'used' => 'usesMethods', 'table' => 'target ? target.methodTable : \'\'', 'count' => 'method_number', 'from' => 'method_id_from', 'to' => 'method_id_to'],
  ];
  $recordKeys = collect($recordRows)->flatMap(fn ($row) => [$row['count'], $row['from'], $row['to']])->all();
  $recordErrors = collect($recordKeys)->flatMap(fn ($key) => $errors->get($key))->unique()->values();
  $numberInput = 'block w-full rounded-md border-gray-300 px-2 font-mono text-sm shadow-xs focus:border-gray-500 focus:ring-gray-500 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
  $formState = [
      'db' => $selectedDb,
      'targets' => $rescanByEntity,
      'matrixDbs' => $matrixEntityIds,
      'templateId' => (string) old('template_id', ''),
  ];

  $deliveryToday = FileVersionService::today()->format('Y-m-d');
  $receiverDefault = $receivers->contains('id', auth()->id()) ? auth()->id() : null;
  $duplicateIds = collect(session('duplicate_file_ids', []))
      ->filter(fn ($id) => is_numeric($id))
      ->map(fn ($id) => (int) $id)
      ->values();
@endphp
<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full space-y-4 px-4 sm:px-6 lg:px-8">
      <header class="min-w-0">
        <h1 class="break-words text-2xl font-semibold text-gray-900">Upload new dataset</h1>
        <p class="text-sm text-gray-600">Creates the dataset and its first version</p>
      </header>

      @if($errors->any())
        <div class="rounded-sm border border-red-400 bg-red-100 p-4 text-red-700" role="alert">
          <ul class="list-inside list-disc">
            @foreach($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form
        id="dataset-form"
        action="{{ route('files.store') }}"
        method="POST"
        enctype="multipart/form-data"
        class="grid grid-cols-1 gap-6 xl:grid-cols-2 xl:items-start min-[112.5rem]:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]"
        x-data="datasetForm(@js($formState))"
        x-on:submit="sending = true"
        x-on:pageshow.window="sending = false"
      >
        @csrf

        <div class="grid min-w-0 grid-cols-1 gap-6 min-[112.5rem]:grid-cols-2 min-[112.5rem]:items-start">
            <section aria-labelledby="dataset-heading" class="min-w-0 rounded-lg border border-gray-300 bg-white p-5 shadow-xs">
              <h2 id="dataset-heading" class="text-xl font-semibold text-gray-900">Dataset</h2>
              <p class="text-sm text-gray-600">What the data is about</p>

              <div class="mt-4 grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
                <x-files.field class="sm:col-span-2" name="name" label="Dataset name" :value="old('name')" :maxlength="255" placeholder="Enter a name" hint="The name shown in the list of datasets." />

                <x-files.field name="database_entity_id" type="select" label="Database" hint="The database this data belongs to." x-model="db">
                  <option value="">-- No database --</option>
                  @foreach($databaseEntities as $databaseEntity)
                    <option value="{{ $databaseEntity->id }}">{{ $entityLabel($databaseEntity) }}</option>
                  @endforeach
                </x-files.field>

                <div x-show="showMatrix" x-cloak @unless(in_array((int) $selectedDb, $matrixEntityIds, true)) style="display: none;" @endunless class="min-w-0">
                  <x-files.field name="matrix" type="select" label="Matrix" hint="What was sampled, e.g. ground water or biota." x-bind:disabled="!showMatrix">
                    <option value="" @selected((string) old('matrix') === '')>-- Not specified --</option>
                    @foreach(\App\Enums\DctMatrix::options() as $code => $matrixName)
                      <option value="{{ $code }}" @selected((string) old('matrix') === (string) $code)>{{ $matrixName }}</option>
                    @endforeach
                  </x-files.field>
                </div>

                <x-files.field class="sm:col-span-2" name="template_id" type="select" label="DCT template used" hint="The DCT template this dataset was prepared with." x-model="templateId">
                  <option value="">-- No template --</option>
                  @foreach($templates as $template)
                    <option value="{{ $template->id }}" x-bind:disabled="templateHidden({{ $template->database_entity_id ?? 'null' }}, {{ $template->id }})" x-bind:hidden="templateHidden({{ $template->database_entity_id ?? 'null' }}, {{ $template->id }})">{{ $template->name }}@if(isset($template->version)) (v{{ $template->version }})@endif @unless($template->is_active)(archived)@endunless</option>
                  @endforeach
                </x-files.field>

                <x-files.field name="project_id" type="select" label="Project" hint="Members of this project can also see restricted data.">
                  <option value="">-- No project --</option>
                  @foreach($projects as $project)
                    <option value="{{ $project->id }}" @selected((string) old('project_id') === (string) $project->id)>{{ $project->name }}@if($project->abbreviation) ({{ $project->abbreviation }})@endif</option>
                  @endforeach
                </x-files.field>

                <x-files.field name="is_protected" type="select" label="Who can see the data" hint="Restricted data is shown only to administrators, users of the EMPODAT module and members of the project.">
                  <option value="0" @selected((string) old('is_protected', 0) === '0')>Everybody</option>
                  <option value="1" @selected((string) old('is_protected', 0) === '1')>Restricted</option>
                </x-files.field>

                <x-files.field class="sm:col-span-2" name="description" type="textarea" label="Description" :value="old('description')" :rows="3" :maxlength="2000" hint="A short description of what the dataset contains." />

                <x-files.field name="doi" label="DOI" :value="old('doi')" :maxlength="255" placeholder="e.g., 10.60954/empodat.xxxx" :mono="true" hint="Filled in after the DOI is registered.">
                  <x-slot name="labelExtra">
                    <button type="button" onclick="document.getElementById('doi-info-modal').classList.remove('hidden')" class="ml-2 rounded-sm text-xs text-gray-500 underline hover:text-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500">More info</button>
                  </x-slot>
                </x-files.field>

                <div class="min-w-0" role="group" aria-labelledby="uploaded-by-label">
                  <div id="uploaded-by-label" class="mb-1 block text-sm font-medium text-gray-700">Person responsible</div>
                  @livewire('backend.user-search', ['selectedUserId' => $uploadedBy ? (int) $uploadedBy : null, 'compact' => true])
                  <p class="mt-1 text-xs text-gray-500">The person who manages this dataset.</p>
                  @error('uploaded_by')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                  @enderror
                </div>
              </div>
            </section>

            <section aria-labelledby="administration-heading" class="min-w-0 rounded-lg border border-gray-200 bg-gray-50 p-5">
              <h2 id="administration-heading" class="text-lg font-semibold text-gray-800">Administration</h2>
              <p class="text-sm font-medium text-red-700">Where the records are in the database. Filled in after the data is loaded.</p>

              @if($isSuperAdmin)
                <div class="mt-4 space-y-5">
                  <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-gray-800">Records in the database</h3>
                    <p class="mt-1 text-sm text-gray-700">Rescan is possible after the dataset is saved.</p>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(8rem,auto)_minmax(0,0.8fr)_minmax(0,1fr)_minmax(0,1fr)] sm:items-center sm:gap-x-3 sm:gap-y-2">
                      <div class="hidden sm:contents" aria-hidden="true">
                        <span></span>
                        <span class="text-xs font-medium text-gray-600">Count</span>
                        <span class="text-xs font-medium text-gray-600">First ID</span>
                        <span class="text-xs font-medium text-gray-600">Last ID</span>
                      </div>
                      @foreach($recordRows as $row)
                        <div class="grid grid-cols-1 gap-2 rounded-md border border-gray-200 bg-white p-3 sm:contents" x-bind:class="{ 'opacity-60': !({{ $row['used'] }}) }">
                          <div class="min-w-0 text-sm font-medium text-gray-800">
                            {{ $row['label'] }}
                            <span class="block font-mono text-xs font-normal text-gray-500" x-text="{{ $row['table'] }}"></span>
                            @if($row['used'] !== 'true')
                              <span class="block text-xs font-normal italic text-gray-500" x-show="!{{ $row['used'] }}" x-cloak style="display: none;">Not used by this database</span>
                            @endif
                          </div>
                          @foreach(['count' => 'Count', 'from' => 'First ID', 'to' => 'Last ID'] as $part => $partLabel)
                            @php $key = $row[$part]; @endphp
                            <div class="min-w-0">
                              <span class="mb-0.5 block text-xs text-gray-600 sm:hidden" aria-hidden="true">{{ $partLabel }}</span>
                              <input
                                type="number"
                                name="{{ $key }}"
                                id="{{ $key }}"
                                value="{{ old($key) }}"
                                aria-label="{{ $row['label'] }}, {{ strtolower($partLabel) }}"
                                @if($row['used'] !== 'true') x-bind:readonly="!{{ $row['used'] }}" x-bind:class="!{{ $row['used'] }} ? 'bg-gray-100 text-gray-500' : ''" @endif
                                @if($errors->has($key)) aria-invalid="true" @endif
                                class="{{ $numberInput }} {{ $errors->has($key) ? 'border-red-500' : '' }}"
                              >
                            </div>
                          @endforeach
                        </div>
                      @endforeach
                    </div>
                    @if($recordErrors->isNotEmpty())
                      <ul class="mt-2 list-inside list-disc text-sm text-red-600" role="alert">
                        @foreach($recordErrors as $message)
                          <li>{{ $message }}</li>
                        @endforeach
                      </ul>
                    @endif
                  </div>

                  <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">

                    <x-files.field class="sm:col-span-2" name="note" type="textarea" label="Internal note" :value="old('note')" :rows="2" :maxlength="2000" hint="For administrators, e.g. which dataset replaced this one." />

                  </div>
                </div>
              @else
                <p class="mt-1 text-sm font-medium text-gray-700">Only a super administrator can change this part.</p>
              @endif
            </section>
        </div>

        <div id="versions-area" class="min-w-0 scroll-mt-4 rounded-lg border border-gray-300 border-t-4 border-t-lime-600 bg-white p-5">
          <section class="min-w-0" aria-labelledby="versions-heading">
            <h2 id="versions-heading" class="text-xl font-semibold text-gray-900">Versions</h2>
            <p class="mt-1 text-sm text-gray-600">First version of the dataset</p>

            <div class="mt-4 grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
              <div class="min-w-0 sm:col-span-2">
                <x-files.field type="file" name="file" label="DCT file" :required="true" accept=".xlsx,.xls,.xlsb,.xlsm,.csv,.txt,.zip,.pdf" hint="Up to 100 MB. Allowed: xlsx, xls, xlsb, xlsm, csv, txt, zip, pdf." />
                @if($duplicateIds->isNotEmpty())
                  <div class="mt-3">
                    <x-files.duplicate-warning :ids="$duplicateIds" :message="$errors->first('confirm_duplicate')" />
                  </div>
                @endif
              </div>

              <x-files.field class="sm:col-span-2" name="version_name" label="Version name" :value="old('version_name')" :maxlength="255" />
              <x-files.field name="sender_first_name" label="Sender first name" :value="old('sender_first_name')" :maxlength="255" />
              <x-files.field name="sender_last_name" label="Sender last name" :required="true" :value="old('sender_last_name')" :maxlength="255" />
              <x-files.field name="sender_email" type="email" label="Sender email" :value="old('sender_email')" :maxlength="255" />
              <x-files.field name="sender_organisation" label="Sender organisation" :value="old('sender_organisation')" :maxlength="255" />

              <x-files.field name="received_by" type="select" label="Received by" :required="true">
                <option value="">Select a user</option>
                @foreach($receivers as $receiver)
                  <option value="{{ $receiver->id }}" @selected((string) old('received_by', $receiverDefault) === (string) $receiver->id)>{{ $receiver->last_name }}, {{ $receiver->first_name }}</option>
                @endforeach
              </x-files.field>
              <x-files.field name="received_at" type="date" label="Received on" :required="true" :max="$deliveryToday" :value="old('received_at', $deliveryToday)" />

              <x-files.field class="sm:col-span-2" name="email_text" type="textarea" label="Email text or notes" :rows="5" :maxlength="10000" :value="old('email_text')" />
            </div>
          </section>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 xl:col-span-2">
          <p class="mr-auto text-sm text-gray-600" x-show="sending" style="display: none;">The upload is running. A file of up to 100 MB can take a while, please wait.</p>
          <a
            href="{{ $backUrl }}"
            class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs transition hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500"
          >Cancel</a>
          <button type="submit" x-bind:disabled="sending" class="btn-submit disabled:cursor-not-allowed disabled:opacity-50">
            <span x-show="!sending">Upload dataset</span>
            <span x-show="sending" style="display: none;">Uploading...</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  @include('backend.files.partials._doi_modal')

  @verbatim
    <script>
      window.datasetForm = function (cfg) {
        return {
          sending: false,
          db: cfg.db,
          targets: cfg.targets,
          matrixDbs: cfg.matrixDbs,
          templateId: cfg.templateId,
          get target() { return this.targets[this.db] || null; },
          get showMatrix() { return this.matrixDbs.includes(Number(this.db)); },
          get usesSources() { return !!(this.target && this.target.sourceTable); },
          get usesMethods() { return !!(this.target && this.target.methodTable); },
          templateHidden(entity, id) {
            return entity !== null
              && String(entity) !== String(this.db)
              && String(id) !== String(this.templateId);
          },
        };
      };
    </script>
  @endverbatim
</x-app-layout>
