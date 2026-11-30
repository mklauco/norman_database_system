@php
  $input = 'block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-600 focus:ring-lime-600';
  $button = 'inline-flex items-center rounded-md bg-lime-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-lime-700 disabled:cursor-not-allowed disabled:opacity-50';
  $buttonPlain = 'inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:bg-gray-50';
  $live = ['institution', 'matrix_habitat', 'pnec_type', 'AF'];
@endphp

<div class="space-y-4">
  <div class="flex flex-wrap items-baseline justify-between gap-2">
    <h2 class="text-xl font-bold text-gray-900">Substance: {{ $substanceName }}</h2>
    <span class="text-sm text-gray-500">Derivation <span class="font-mono">{{ $derId }}</span></span>
  </div>

  @if ($duplicate)
    <div class="rounded-md border border-amber-300 bg-amber-50 p-4">
      <p class="text-sm font-medium text-gray-900">This PNEC already exist! Please choose another combination or proceed to the voting in the lowest PNEC module</p>
      <div class="mt-3 flex flex-wrap gap-2">
        <button type="button" wire:click="anotherCombination" class="{{ $button }}">Another combination</button>
        <button type="button" wire:click="lowestPnec" class="{{ $button }}">Lowest PNEC</button>
      </div>
    </div>
  @endif

  <form wire:submit="save" class="space-y-4">
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-xs">
      <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
          <tr>
            <th class="px-3 py-2 text-left font-medium text-gray-700">Parameter</th>
            <th class="px-3 py-2 text-left font-medium text-gray-700">Database entry</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          @foreach ($groups as $group => $rows)
            <tr wire:key="group-{{ $loop->index }}" class="bg-lime-50">
              <td colspan="2" class="px-3 py-1.5 font-semibold text-gray-900">{{ $group }}</td>
            </tr>
            @foreach ($rows as $field)
              @php
                $name = $field['name'];
                $mono = in_array($name, ['ecotox_id', 'sus_id', 'der_id'], true);
              @endphp
              <tr wire:key="field-{{ $name }}" class="align-top">
                <td class="w-1/3 px-3 py-2 text-gray-800" @if ($field['description']) title="{{ $field['description'] }}" @endif>
                  {{ $field['label'] }}
                  @if ($field['mandatory'])
                    <span class="text-rose-600" title="Mandatory">*</span>
                  @endif
                </td>
                <td class="px-3 py-2">
                  @if ($field['kind'] === 'dossier')
                    <div class="flex flex-wrap items-center gap-2">
                      <label class="{{ $buttonPlain }} cursor-pointer">
                        Upload file
                        <input type="file" wire:model="dossierUpload" class="sr-only" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip">
                      </label>
                      <button type="button" wire:click="toggleFiles" class="{{ $buttonPlain }}">Select file</button>
                      <span wire:loading wire:target="dossierUpload" class="text-xs text-gray-500">Uploading...</span>
                      @if ($dossierName)
                        <a href="{{ $dossierUrl }}" target="_blank" class="link-lime-text text-sm">{{ $dossierName }}</a>
                      @endif
                    </div>
                    @error('dossierUpload') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @if ($showFiles)
                      <div class="mt-2 rounded-md border border-gray-200">
                        @forelse ($files as $file)
                          <button type="button" wire:key="file-{{ $file['legacy_file_id'] }}" wire:click="selectFile({{ $file['legacy_file_id'] }})"
                            class="flex w-full flex-wrap justify-between gap-2 border-b border-gray-100 px-3 py-1.5 text-left text-sm last:border-b-0 hover:bg-lime-50">
                            <span class="text-gray-900">{{ $file['name'] }}</span>
                            <span class="text-xs text-gray-500">{{ $file['uploaded_by'] }} {{ $file['date'] }}</span>
                          </button>
                        @empty
                          <p class="px-3 py-2 text-sm text-gray-500">No files uploaded for this substance.</p>
                        @endforelse
                      </div>
                    @endif
                  @elseif ($field['kind'] !== 'input')
                    <span class="{{ $mono ? 'font-mono ' : '' }}text-gray-900">{{ $values[$name] ?? '' }}</span>
                  @elseif ($field['type'] === 'dropdown')
                    <select wire:model{{ in_array($name, $live, true) ? '.live' : '' }}="values.{{ $name }}" @required($field['mandatory']) class="{{ $input }}">
                      @foreach ($field['options'] ?? [] as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                      @endforeach
                    </select>
                  @elseif ($field['type'] === 'text')
                    <textarea wire:model="values.{{ $name }}" rows="{{ mb_strlen($values[$name] ?? '') > 60 ? 2 : 1 }}" @required($field['mandatory']) class="{{ $input }}"></textarea>
                  @else
                    <input type="text" wire:model="values.{{ $name }}" @if ($field['type'] === 'numeric') inputmode="decimal" @endif @required($field['mandatory']) class="{{ $input }} {{ $mono ? 'font-mono' : '' }}">
                  @endif

                  @if ($name === 'justification' && ($values['justification'] ?? '') === 'other')
                    <input type="text" wire:model="values.justification_other" required placeholder="Justification" class="{{ $input }} mt-2">
                    @error('values.justification_other') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                  @endif
                  @error('values.'.$name) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </td>
              </tr>
            @endforeach
          @endforeach
        </tbody>
      </table>
    </div>

    <div class="flex flex-wrap gap-2">
      <button type="submit" wire:loading.attr="disabled" wire:target="save" @disabled($duplicate) class="{{ $button }}">Save PNEC</button>
      <button type="button" wire:click="cancel" class="{{ $buttonPlain }}">Cancel</button>
    </div>
  </form>
</div>
