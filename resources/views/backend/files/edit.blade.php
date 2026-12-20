{{-- Edit page of a dataset. Dataset and Administration are stored in `files` (one form). Versions are stored in `file_versions`, each window has its own form. `files.processing_notes` is not on the page: it repeats `files.note`, and without an input it stays as it is. --}}
@php
  $title = $file->name ?? $file->original_name ?? 'Unnamed File';
  $useOld = ! session('version_window');
  $val = fn (string $key, mixed $default) => $useOld ? old($key, $default) : $default;
  $selected = fn (string $key, mixed $current, mixed $option): bool => (string) $val($key, $current) === (string) $option;
  $isSuperAdmin = auth()->user()?->hasRole('super_admin') ?? false;
  $uploadedBy = $val('uploaded_by', $file->uploaded_by);
  $number = fn (mixed $value): ?string => ($value === null || $value === '') ? null : number_format((float) $value, 0, '.', ' ');

  $matrixCodes = ['empodat', 'empodat_suspect', 'arbg', 'arbg.bacteria', 'arbg.gene', 'passive', 'indoor', 'bioassay', 'literature', 'sars'];
  $matrixEntityIds = $databaseEntities->whereIn('code', $matrixCodes)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
  $rescanByEntity = $databaseEntities->mapWithKeys(fn ($entity): array => [$entity->id => \App\Services\Backend\RescanTargets::find($entity->code)?->toPage()])->all();
  $savedTarget = \App\Services\Backend\RescanTargets::find($file->databaseEntity?->code);
  $sharedNames = $databaseEntities->groupBy('name')->filter(fn ($group): bool => $group->count() > 1)->keys()->all();
  $entityLabel = fn ($entity): string => $entity->name.(in_array($entity->name, $sharedNames, true) ? ' ('.$entity->code.')' : '');
  $selectedDb = (string) $val('database_entity_id', $file->database_entity_id);
  $selectedTarget = \App\Services\Backend\RescanTargets::find($databaseEntities->firstWhere('id', (int) $selectedDb)?->code);

  $storedListType = trim((string) $file->list_type);
  $storedMatrixCode = $file->matrice_dct;
  $storedIsOfficial = \App\Enums\DctMatrix::isOfficialPair($file->list_type, $storedMatrixCode);
  $storedHasMatrix = $storedListType !== '' || $storedMatrixCode !== null;
  $storedMatrixChoice = $storedIsOfficial ? (string) $storedMatrixCode : ($storedHasMatrix ? 'keep' : '');
  $storedMatrixLabel = 'Stored: '.($storedListType !== '' ? $storedListType : 'no text').($storedMatrixCode !== null ? ' (code '.$storedMatrixCode.')' : ' (no code)');

  $shownCount = $file->number_of_records ?: ($file->analysis_number ?? 0);
  $recordRows = [
      ['label' => 'Records', 'used' => 'true', 'table' => 'target ? target.table : \'\'', 'count' => 'number_of_records', 'from' => 'main_id_from', 'to' => 'main_id_to', 'shown' => $shownCount],
      ['label' => 'Data sources', 'used' => 'usesSources', 'table' => 'target ? target.sourceTable : \'\'', 'count' => 'source_number', 'from' => 'source_id_from', 'to' => 'source_id_to', 'shown' => $file->source_number],
      ['label' => 'Analytical methods', 'used' => 'usesMethods', 'table' => 'target ? target.methodTable : \'\'', 'count' => 'method_number', 'from' => 'method_id_from', 'to' => 'method_id_to', 'shown' => $file->method_number],
  ];
  $recordKeys = collect($recordRows)->flatMap(fn ($row) => [$row['count'], $row['from'], $row['to']])->all();
  $recordErrors = collect($recordKeys)->flatMap(fn ($key) => $errors->get($key))->unique()->values();
  $numberInput = 'block w-full rounded-md border-gray-300 px-2 font-mono text-sm shadow-xs focus:border-gray-500 focus:ring-gray-500 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
  $formState = [
      'db' => $selectedDb,
      'savedDb' => (string) $file->database_entity_id,
      'targets' => $rescanByEntity,
      'matrixDbs' => $matrixEntityIds,
      'templateId' => (string) $val('template_id', $file->template_id),
      'storedTemplate' => (string) $file->template_id,
  ];
@endphp
<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full space-y-4 px-4 sm:px-6 lg:px-8">
      @if(session('success'))
        <div class="rounded-sm border border-green-400 bg-green-100 p-4 text-green-700" role="status">{{ session('success') }}</div>
      @endif
      @if(session('error'))
        <div class="rounded-sm border border-red-400 bg-red-100 p-4 text-red-700" role="alert">{{ session('error') }}</div>
      @endif
      @if($errors->any())
        <div class="rounded-sm border border-red-400 bg-red-100 p-4 text-red-700" role="alert">
          <p class="font-medium">The dataset was not saved. Please correct the following:</p>
          <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <span class="rounded-sm bg-gray-200 px-3 py-1 font-mono text-lg font-bold text-gray-900">ID: {{ $file->id }}</span>
          <h1 class="mt-2 break-words text-2xl font-semibold text-gray-900">{{ $title }}</h1>
          <p class="text-sm text-gray-600">Edit dataset</p>
        </div>
        <div class="flex flex-col items-start gap-2 sm:items-end">
          <a href="{{ route('files.show', $file) }}" class="link-lime-text">View dataset</a>
          <a href="#versions-area" class="link-lime-text xl:hidden">Versions and upload</a>
        </div>
      </header>

      <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] xl:items-start min-[112.5rem]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        {{-- Table files, one form: Dataset and Administration. Side by side on a wide screen. --}}
        <form
          id="dataset-form"
          action="{{ route('files.update', $file) }}"
          method="POST"
          class="grid min-w-0 grid-cols-1 gap-6 min-[112.5rem]:grid-cols-2 min-[112.5rem]:items-start"
          x-data="datasetForm(@js($formState))"
          x-on:submit="sending = true"
          x-on:pageshow.window="sending = false"
        >
          @csrf
          @method('PUT')

          <section aria-labelledby="dataset-heading" class="min-w-0 rounded-lg border border-gray-300 bg-white p-5 shadow-xs">
            <h2 id="dataset-heading" class="text-xl font-semibold text-gray-900">Dataset</h2>
            <p class="text-sm text-gray-600">What the data is about</p>

            <div class="mt-4 grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
              <x-files.field class="sm:col-span-2" name="name" label="Dataset name" :value="$val('name', $file->name)" :maxlength="255" placeholder="Enter a name" hint="The name shown in the list of datasets." />

              <x-files.field name="database_entity_id" type="select" label="Database" hint="The database this data belongs to." x-model="db">
                <option value="">-- No database --</option>
                @foreach($databaseEntities as $databaseEntity)
                  <option value="{{ $databaseEntity->id }}">{{ $entityLabel($databaseEntity) }}</option>
                @endforeach
              </x-files.field>

              <div x-show="showMatrix" x-cloak @unless(in_array((int) $selectedDb, $matrixEntityIds, true)) style="display: none;" @endunless class="min-w-0">
                <x-files.field name="matrix" type="select" label="Matrix" hint="What was sampled, e.g. ground water or biota." x-bind:disabled="!showMatrix">
                  <option value="" @selected($val('matrix', $storedMatrixChoice) === '')>-- Not specified --</option>
                  @foreach(\App\Enums\DctMatrix::options() as $code => $matrixName)
                    <option value="{{ $code }}" @selected((string) $val('matrix', $storedMatrixChoice) === (string) $code)>{{ $matrixName }}</option>
                  @endforeach
                  @if($storedMatrixChoice === 'keep')
                    <option value="keep" @selected($val('matrix', $storedMatrixChoice) === 'keep')>{{ $storedMatrixLabel }}</option>
                  @endif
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
                  <option value="{{ $project->id }}" @selected($selected('project_id', $file->project_id, $project->id))>{{ $project->name }}@if($project->abbreviation) ({{ $project->abbreviation }})@endif</option>
                @endforeach
              </x-files.field>

              <x-files.field name="is_protected" type="select" label="Who can see the data" hint="Restricted data is shown only to administrators, users of the EMPODAT module and members of the project.">
                <option value="0" @selected($selected('is_protected', (int) $file->is_protected, 0))>Everybody</option>
                <option value="1" @selected($selected('is_protected', (int) $file->is_protected, 1))>Restricted</option>
              </x-files.field>

              <x-files.field class="sm:col-span-2" name="description" type="textarea" label="Description" :value="$val('description', $file->description)" :rows="3" :maxlength="2000" hint="A short description of what the dataset contains." />

              <x-files.field name="doi" label="DOI" :value="$val('doi', $file->doi)" :maxlength="255" placeholder="e.g., 10.60954/empodat.xxxx" :mono="true" hint="Filled in after the DOI is registered.">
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

              <x-files.field name="is_deleted" type="select" label="Dataset state" hint="A deleted dataset is hidden from everybody except super administrators.">
                <option value="0" @selected($selected('is_deleted', (int) $file->is_deleted, 0))>Active</option>
                <option value="1" @selected($selected('is_deleted', (int) $file->is_deleted, 1))>Deleted</option>
              </x-files.field>
            </div>
          </section>

          <section aria-labelledby="administration-heading" class="min-w-0 rounded-lg border border-gray-200 bg-gray-50 p-5">
            <h2 id="administration-heading" class="text-lg font-semibold text-gray-800">Administration</h2>
            <p class="text-sm text-gray-600">Where the records are in the database. Filled in after the data is loaded.</p>

            @if($isSuperAdmin)
              <div class="mt-4 space-y-5">
                <div class="min-w-0">
                  <h3 class="text-sm font-semibold text-gray-800">Records in the database</h3>
                  <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2" x-show="target" x-cloak @unless($selectedTarget) style="display: none;" @endunless>
                    <span class="text-sm text-gray-700">Rescan counts in <span class="font-mono" x-text="target ? target.table : ''">{{ $selectedTarget?->table }}</span></span>
                    <button
                      type="button"
                      x-on:click="rescan()"
                      x-bind:disabled="!canRescan"
                      @unless($savedTarget) disabled @endunless
                      class="rounded-md bg-gray-600 px-4 py-2 text-sm text-white transition hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-gray-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                    >Rescan</button>
                  </div>
                  <p class="mt-1 text-xs text-gray-500" x-show="target" x-cloak x-text="target ? target.sentence : ''" @unless($selectedTarget) style="display: none;" @endunless></p>
                  <p class="mt-1 text-sm text-gray-700" x-show="target && !isSavedDb" x-cloak style="display: none;">Save the dataset first, then rescan.</p>
                  <p class="mt-1 text-sm text-gray-700" x-show="!target" x-cloak @if($selectedTarget) style="display: none;" @endif>This database has no table of records, so there is nothing to count.</p>

                  <input type="hidden" name="count_shown" value="{{ $shownCount }}">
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
                          @php $key = $row[$part]; $default = $key === 'number_of_records' ? $shownCount : $file->{$key}; @endphp
                          <div class="min-w-0">
                            <span class="mb-0.5 block text-xs text-gray-600 sm:hidden" aria-hidden="true">{{ $partLabel }}</span>
                            <input
                              type="number"
                              name="{{ $key }}"
                              id="{{ $key }}"
                              value="{{ $val($key, $default) }}"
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

                  <x-files.field class="sm:col-span-2" name="note" type="textarea" label="Internal note" :value="$val('note', $file->note)" :rows="2" :maxlength="2000" hint="For administrators, e.g. which dataset replaced this one." />

                </div>
              </div>
            @else
              <p class="mt-1 text-sm font-medium text-gray-700">Only a super administrator can change this part.</p>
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
                    @foreach($recordRows as $row)
                      @php
                        $rowTable = match ($row['label']) {
                            'Records' => $savedTarget?->table,
                            'Data sources' => $savedTarget?->sourceTable,
                            default => $savedTarget?->methodTable,
                        };
                      @endphp
                      <div class="grid grid-cols-1 gap-1 rounded-md border border-gray-200 bg-white p-3 sm:contents">
                        <div class="min-w-0 text-sm font-medium text-gray-800">
                          {{ $row['label'] }}
                          @if($rowTable)
                            <span class="block font-mono text-xs font-normal text-gray-500">{{ $rowTable }}</span>
                          @endif
                        </div>
                        @foreach(['count', 'from', 'to'] as $part)
                          <div class="min-w-0 font-mono text-sm text-gray-900">{{ $number($part === 'count' && $row['label'] === 'Records' ? $shownCount : $file->{$row[$part]}) ?? 'Unknown' }}</div>
                        @endforeach
                      </div>
                    @endforeach
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2">
                  <x-files.field class="sm:col-span-2" name="note" type="textarea" label="Internal note" :editable="false" :value="$file->note" />
                </div>
              </div>
            @endif
          </section>

          <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 min-[112.5rem]:col-span-2">
            <a
              href="{{ route('files.show', $file) }}"
              class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-xs transition hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500"
            >Cancel</a>
            <button type="submit" x-bind:disabled="sending" class="btn-submit disabled:cursor-not-allowed disabled:opacity-50">
              <span x-show="!sending">Save dataset</span>
              <span x-show="sending" style="display: none;">Saving...</span>
            </button>
          </div>
        </form>

        {{-- Table file_versions, outside the dataset form --}}
        <div id="versions-area" class="min-w-0 scroll-mt-4 rounded-lg border border-gray-300 border-t-4 border-t-lime-600 bg-white p-5">
          @include('backend.files.partials._versions', ['variant' => 'cards', 'returnTo' => 'edit', 'guardForm' => 'dataset-form'])
        </div>
      </div>

      @if($isSuperAdmin && $savedTarget)
        <form id="rescan-form" action="{{ route('files.rescan', $file) }}" method="POST" class="hidden">
          @csrf
        </form>
      @endif
    </div>
  </div>

  @include('backend.files.partials._doi_modal')

  @verbatim
    <script>
      window.datasetForm = function (cfg) {
        return {
          sending: false,
          db: cfg.db,
          savedDb: cfg.savedDb,
          targets: cfg.targets,
          matrixDbs: cfg.matrixDbs,
          templateId: cfg.templateId,
          storedTemplate: cfg.storedTemplate,
          snapshot: null,
          init() {
            this.$nextTick(() => { this.snapshot = this.state(); });
          },
          state() {
            const pairs = [];
            new FormData(document.getElementById('dataset-form')).forEach((value, key) => {
              if (key !== '_token' && key !== '_method' && typeof value === 'string') {
                pairs.push(key + '=' + value);
              }
            });
            return pairs.join('\u0001');
          },
          get target() { return this.targets[this.db] || null; },
          get isSavedDb() { return String(this.db) === String(this.savedDb); },
          get canRescan() { return this.target !== null && this.isSavedDb; },
          get showMatrix() { return this.matrixDbs.includes(Number(this.db)); },
          get usesSources() { return !!(this.target && this.target.sourceTable); },
          get usesMethods() { return !!(this.target && this.target.methodTable); },
          templateHidden(entity, id) {
            return entity !== null
              && String(entity) !== String(this.db)
              && String(id) !== String(this.templateId)
              && String(id) !== String(this.storedTemplate);
          },
          rescan() {
            if (!this.canRescan) {
              return;
            }
            const changed = this.snapshot !== null && this.state() !== this.snapshot;
            const question = changed
              ? 'You have changed the dataset and not saved it. Rescan will discard these changes. Continue?'
              : 'Count the records of this dataset in ' + this.target.table + ' again?';
            if (window.confirm(question)) {
              document.getElementById('rescan-form').submit();
            }
          },
        };
      };
    </script>
  @endverbatim
</x-app-layout>
