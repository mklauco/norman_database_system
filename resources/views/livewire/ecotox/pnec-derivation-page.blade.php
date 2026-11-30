@php
  $visible = array_filter($blocks, fn (array $b): bool => $b['records'] !== []);
  $blockValues = array_map('intval', array_keys($visible));
  $heads = ['Biotest ID', 'Compartment', 'Taxonomic group', 'Test endpoint', 'Effect / Effect measurement', 'Test type', 'Exposure', 'Op.', 'Effect value [µg/L]', 'Measured or nominal', 'Reliability', 'Reference'];
  $numericColumns = [8];
  $field = 'block rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-600 focus:ring-lime-600';
  $button = 'inline-flex items-center rounded-md bg-lime-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-lime-700 disabled:cursor-not-allowed disabled:opacity-50';
  $buttonPlain = 'rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:bg-gray-50';
@endphp

@assets
  <script>
    window.pnecTable = function () {
      return {
        query: '',
        other: '',
        voteMessage: '',
        copied: false,
        sortCol: null,
        sortAsc: true,
        total: 0,
        shown: 0,
        initTable() {
          this.total = this.rows().length;
          this.shown = this.total;
          const hook = Livewire.hook('morphed', () => {
            if (!this.$el.isConnected) {
              return;
            }
            this.total = this.rows().length;
            this.apply();
          });
        },
        rows() {
          return Array.from(this.$refs.body.querySelectorAll('tr'));
        },
        stripe(row, odd) {
          const unvoted = row.dataset.unvoted === '1';
          row.classList.remove('bg-amber-50', 'bg-amber-100', 'bg-gray-100', 'bg-gray-50');
          row.classList.add(unvoted ? (odd ? 'bg-amber-100' : 'bg-amber-50') : (odd ? 'bg-gray-100' : 'bg-gray-50'));
        },
        apply() {
          const q = this.query.trim().toLowerCase();
          let shown = 0;
          this.rows().forEach((row) => {
            const match = q === '' || row.textContent.replace(/\s+/g, ' ').toLowerCase().includes(q);
            row.classList.toggle('hidden', !match);
            if (match) {
              shown++;
              this.stripe(row, shown % 2 === 1);
            }
          });
          this.shown = shown;
        },
        sort(col, numeric) {
          this.sortAsc = this.sortCol === col ? !this.sortAsc : true;
          this.sortCol = col;
          const dir = this.sortAsc ? 1 : -1;
          const value = (row) => {
            const cell = row.cells[col];
            return numeric ? parseFloat(cell.dataset.sort) : cell.textContent.replace(/\s+/g, ' ').trim().toLowerCase();
          };
          const sorted = this.rows().sort((a, b) => {
            let x = value(a);
            let y = value(b);
            if (numeric) {
              x = Number.isNaN(x) ? -Infinity : x;
              y = Number.isNaN(y) ? -Infinity : y;
              return x === y ? 0 : (x < y ? -dir : dir);
            }
            return x.localeCompare(y, undefined, { numeric: true }) * dir;
          });
          sorted.forEach((row) => this.$refs.body.appendChild(row));
          this.apply();
        },
        arrow(col) {
          return this.sortCol === col ? (this.sortAsc ? ' ▲' : ' ▼') : '';
        },
        footer() {
          const fmt = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
          return this.shown === this.total
            ? `Showing ${fmt(this.total)} entries`
            : `Showing ${fmt(this.shown)} entries (filtered from ${fmt(this.total)} total entries)`;
        },
        checkVote(el) {
          const value = el.value.trim().toUpperCase();
          let message = '';
          if (value !== '' && !/^[123IN]$/.test(value)) {
            el.value = '';
            message = 'Use only I, N, 1, 2 or 3!';
          } else if ((value === '2' || value === '3')
            && Array.from(this.$refs.body.querySelectorAll('input[data-vote]')).filter((input) => input.value.trim() === value).length > 1) {
            el.value = '';
            message = value + ' has already been used!';
          } else {
            el.value = value;
          }
          this.voteMessage = message;
          el.dispatchEvent(new Event('input', { bubbles: true }));
        },
        cellText(cell) {
          const input = cell.querySelector('input');
          return (input ? input.value : cell.innerText).replace(/\s+/g, ' ').trim();
        },
        table() {
          const head = Array.from(this.$refs.table.querySelectorAll('thead th')).map((th) => (th.dataset.label || th.textContent).replace(/\s+/g, ' ').replace(/[▲▼]$/, '').trim());
          const body = this.rows().filter((row) => !row.classList.contains('hidden'))
            .map((row) => Array.from(row.cells).map((cell) => this.cellText(cell)));
          return [head, ...body];
        },
        async copy() {
          const data = this.table().map((r) => r.join('\t')).join('\n');
          try {
            await navigator.clipboard.writeText(data);
            this.copied = true;
            setTimeout(() => (this.copied = false), 1500);
          } catch (e) {
            window.alert('Copy to clipboard failed.');
          }
        },
        csv(name) {
          const data = this.table().map((r) => r.map((c) => '"' + c.replace(/"/g, '""') + '"').join(',')).join('\r\n');
          const blob = new Blob(['﻿' + data], { type: 'text/csv;charset=utf-8;' });
          const link = document.createElement('a');
          link.href = URL.createObjectURL(blob);
          link.download = name + '_' + new Date().toISOString().slice(0, 10) + '.csv';
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
          URL.revokeObjectURL(link.href);
        },
        printTable() {
          document.body.classList.add('pnec-printing');
          this.$el.classList.add('pnec-print-target');
          window.print();
          this.$el.classList.remove('pnec-print-target');
          document.body.classList.remove('pnec-printing');
        },
      };
    };
  </script>
  <style>
    @media print {
      body.pnec-printing .pnec-block:not(.pnec-print-target) { display: none !important; }
    }
  </style>
@endassets

<div x-data="{ ...ecotoxModal(), open: [], all: @js($blockValues), popup: null,
  toggle(n) { this.open = this.open.includes(n) ? this.open.filter(x => x !== n) : [...this.open, n]; } }"
  class="space-y-6">

  @if ($notice !== '')
    <div class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-800" role="status">{{ $notice }}</div>
  @endif

  @if ($visible === [])
    <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
      No data available. Please first classify at least three acute studies (in
      <a class="link-lime-text" href="{{ route('ecotox.data.search.filter') }}">Search Ecotox data</a>), covering the three
      trophic levels of the base set (i.e. fish, Daphnia and algae).
    </div>
  @else
    <div class="flex gap-2 print:hidden">
      <button type="button" class="{{ $buttonPlain }}" x-on:click="open = [...all]">Expand all</button>
      <button type="button" class="{{ $buttonPlain }}" x-on:click="open = []">Collapse all</button>
    </div>

    @foreach ($visible as $value => $data)
      @php
        $block = $data['block'];
        $count = count($data['records']);
        $options = $data['derivationOptions'];
      @endphp
      <section wire:key="block-{{ $value }}" class="pnec-block rounded-lg border border-gray-200 bg-white shadow-xs"
        x-data="pnecTable()" x-init="initTable()">

        <h2 class="print:hidden">
          <button type="button" class="flex w-full flex-wrap items-center gap-3 px-4 py-3 text-left" x-on:click="toggle({{ $value }})"
            x-bind:aria-expanded="open.includes({{ $value }})">
            <span class="inline-block w-4 text-lime-700" x-text="open.includes({{ $value }}) ? '▾' : '▸'"></span>
            <span class="text-lg font-semibold text-gray-900">{{ $block->label() }}</span>
            @if ($data['complete'])
              <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">all studies voted</span>
            @else
              <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">studies not yet voted</span>
            @endif
          </button>
        </h2>
        <h2 class="hidden px-4 py-3 text-lg font-semibold print:block">{{ $block->label() }}</h2>

        <div x-show="open.includes({{ $value }})" x-cloak class="border-t border-gray-200 p-4 print:!block">

          <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <div class="flex gap-2">
              <button type="button" class="btn-submit" x-on:click="copy()" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
              <button type="button" class="btn-submit" x-on:click="csv('pnec_derivation_{{ $value }}')">CSV</button>
              <button type="button" class="btn-submit" x-on:click="printTable()">Print</button>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700">
              Search:
              <input type="search" x-model="query" x-on:input="apply()"
                class="rounded-md border-gray-300 text-sm focus:border-lime-500 focus:ring-lime-500">
            </label>
          </div>

          <div class="mt-2 overflow-x-auto">
            <table class="table-standard" x-ref="table">
              <thead>
                <tr class="bg-gray-600 text-white">
                  @foreach ($heads as $label)
                    <th class="cursor-pointer select-none" x-on:click="sort({{ $loop->index }}, @js(in_array($loop->index, $numericColumns, true)))">
                      {{ $label }}<span class="print:hidden" x-text="arrow({{ $loop->index }})"></span>
                    </th>
                  @endforeach
                  <th data-label="Select studies for this PNEC">Select studies for this PNEC</th>
                  <th data-label="Selected studies from existing PNEC">
                    <select x-model="other" title="Selected studies from existing PNEC"
                      class="w-28 rounded-sm border-gray-300 text-xs text-gray-900 focus:border-lime-500 focus:ring-lime-500 print:hidden">
                      <option value="">Selected studies from existing PNEC</option>
                      @foreach ($options as $order => $derId)
                        <option value="{{ $derId }}">#{{ $order }}</option>
                      @endforeach
                    </select>
                  </th>
                </tr>
              </thead>
              <tbody x-ref="body">
                @foreach ($data['records'] as $e)
                  @php
                    $id = $e['ecotox_id'];
                    $unvoted = $e['own_vote'] === null;
                    $reference = $e['reference'];
                    $referenceText = $reference
                        ? trim(($reference['authors'] ?? '').($reference['year_publication'] ? ' ('.$reference['year_publication'].')' : ''))
                        : '';
                  @endphp
                  <tr wire:key="rec-{{ $value }}-{{ $id }}" data-unvoted="{{ $unvoted ? 1 : 0 }}"
                    class="{{ $unvoted ? ($loop->odd ? 'bg-amber-100' : 'bg-amber-50') : ($loop->odd ? 'bg-gray-100' : 'bg-gray-50') }}">
                    <td class="p-1 text-center font-mono">
                      <a href="#" class="link-lime-text" title="Click to view details"
                        x-on:click.prevent="openModal(@js($id))">{{ $id }}</a>
                    </td>
                    <td class="p-1 text-center">{{ $e['matrix_habitat'] }}</td>
                    <td class="p-1 text-center">{{ $e['taxonomic_group'] }}</td>
                    <td class="whitespace-nowrap p-1"><span class="italic">{{ $e['scientific_name'] }}</span><br>{{ $e['endpoint'] }} | {{ $e['duration'] }}</td>
                    <td class="p-1 text-center">{{ $e['effect'] }}<br>{{ $e['effect_measurement'] }}</td>
                    <td class="p-1 text-center">{{ $e['test_type'] }}</td>
                    <td class="whitespace-nowrap p-1 text-center">{{ $e['exposure_regime'] }} | pH {{ $e['ph'] }}<br>{{ $e['test_item'] }} | {{ $e['purity'] }}</td>
                    <td class="p-1 text-center">{{ $e['concentration_qualifier'] }}</td>
                    <td class="p-1 text-right" data-sort="{{ $e['concentration_value'] }}">{{ $e['concentration_display'] }}</td>
                    <td class="p-1 text-center">{{ $e['measured_or_nominal'] }}</td>
                    <td class="p-1 text-center">
                      @if (filled($e['reliability_study']))
                        <a href="#" class="link-lime-text"
                          x-on:click.prevent="popup = {{ \Illuminate\Support\Js::from([
                              'title' => 'Existing Reliability Scores',
                              'type' => 'reliability',
                              'reliability' => $e['reliability_study'],
                              'rationale' => $e['existing_rational_reliability'],
                              'system' => $e['reliability_score'],
                              'affiliation' => $e['institution_study'],
                          ]) }}">{{ $e['reliability_study'] }}</a>
                      @endif
                    </td>
                    <td class="p-1 text-center">
                      @if (filled($e['reference_id']))
                        <a href="#" class="link-lime-text"
                          x-on:click.prevent="popup = {{ \Illuminate\Support\Js::from([
                              'title' => 'Reference',
                              'type' => 'reference',
                              'authors' => $referenceText,
                              'study_title' => $reference['study_title'] ?? '',
                              'source' => $reference['bibliographic_source'] ?? '',
                          ]) }}">{{ $e['reference_id'] }}</a>
                      @endif
                    </td>
                    <td class="p-1 text-center">
                      <input type="text" maxlength="1" data-vote wire:model="votes.{{ $value }}.{{ $id }}"
                        x-on:keyup="checkVote($event.target)" x-on:change="checkVote($event.target)"
                        class="w-8 rounded-sm border-gray-300 p-1 text-center text-sm uppercase focus:border-lime-600 focus:ring-lime-600"
                        aria-label="Vote for {{ $id }}">
                    </td>
                    <td class="p-1 text-center">
                      @foreach ($options as $derId)
                        <span x-show="other === '{{ $derId }}'" x-cloak>{{ $data['otherVotes'][$id][$derId] ?? '' }}</span>
                      @endforeach
                    </td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot>
                <tr>
                  <td colspan="14" class="p-1 text-sm text-gray-700" x-text="footer()">
                    Showing {{ number_format($count, 0, '.', ' ') }} entries
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>

          <div class="mt-3 flex flex-wrap items-center gap-3 print:hidden">
            <button type="button" class="{{ $button }}" wire:click="derive({{ $value }})" wire:loading.attr="disabled"
              wire:target="derive({{ $value }}), deriveWith">Derive PNEC</button>
            <span class="text-sm text-red-700" x-show="voteMessage" x-cloak x-text="voteMessage" role="alert"></span>
            @error('block'.$value)
              <span class="text-sm text-red-700" role="alert">{{ $message }}</span>
            @enderror
          </div>

          @if ($data['derivations'] !== [])
            <div class="mt-6 overflow-x-auto">
              <table class="table-standard">
                <thead>
                  <tr class="bg-gray-600 text-white">
                    @foreach (['#', 'PNEC type', 'Test endpoint', 'Effect value [µg/L]', 'PNEC derivation method', 'AF', 'Justification', 'PNEC value', 'Editor', 'Date', 'PDF'] as $label)
                      <th>{{ $label }}</th>
                    @endforeach
                  </tr>
                </thead>
                <tbody>
                  @foreach ($data['derivations'] as $d)
                    @php
                      $inactive = ! $d['der_active'] || $d['der_color'] === 2;
                      $rowClass = $inactive
                          ? 'cca-pnec-2 bg-gray-200 text-gray-400'
                          : ($d['der_color'] === 1 ? 'cca-pnec-1 bg-lime-50' : 'cca-pnec-0 bg-gray-50');
                    @endphp
                    <tr wire:key="der-{{ $d['der_id'] }}" class="{{ $rowClass }}">
                      <td class="p-1 text-center font-mono">#{{ $d['der_order'] }}</td>
                      <td class="p-1 text-center">{{ $d['pnec_type'] }}</td>
                      <td class="p-1"><span class="italic">{{ $d['scientific_name'] }}</span> | {{ $d['endpoint'] }} | {{ $d['duration'] }} | {{ $d['effect_measurement'] }}</td>
                      <td class="p-1 text-right">{{ $d['effect_value_display'] }}</td>
                      <td class="p-1">{{ $d['derivation_method'] }}</td>
                      <td class="p-1 text-center">{{ $d['af'] }}</td>
                      <td class="p-1">{{ $d['justification'] }}</td>
                      <td class="p-1 text-right">{{ $d['pnec_value_display'] }}</td>
                      <td class="p-1">{{ $d['editor_name'] }}</td>
                      <td class="whitespace-nowrap p-1">{{ $d['date'] }}</td>
                      <td class="p-1 text-center">
                        <a class="link-lime-text" href="{{ route('ecotox.pnecderivation.pdf', $d['der_id']) }}" target="_blank" rel="noopener">PDF</a>
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </section>
    @endforeach
  @endif

  @if ($choiceBlock !== null)
    @php
      $choiceData = $blocks[$choiceBlock] ?? null;
      $choices = $choiceData ? array_filter($choiceData['derivations'], fn (array $r): bool => $r['is_own'] && $r['der_active'] && $r['der_save']) : [];
    @endphp
    <div class="fixed inset-0 z-40 flex items-center justify-center bg-gray-900/50 p-4 print:hidden" wire:key="choice-popup">
      <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
        <div class="mb-4 flex items-start justify-between">
          <h2 class="text-lg font-semibold text-gray-900">{{ $choiceData['block']->label() }}</h2>
          <button type="button" class="text-2xl leading-none text-gray-500 hover:text-gray-800" wire:click="closeChoice">&times;</button>
        </div>
        <p class="mb-2 text-sm text-gray-800">Do you want to change your PNEC derivation</p>
        <div class="mb-4 flex flex-wrap gap-2">
          @foreach ($choices as $row)
            <button type="button" class="{{ $button }}" wire:click="deriveWith({{ $choiceBlock }}, {{ $row['der_id'] }})">Change #{{ $row['der_order'] }}</button>
          @endforeach
        </div>
        <p class="mb-2 text-sm text-gray-800">or do you want to create a new PNEC?</p>
        <button type="button" class="{{ $button }}" wire:click="deriveWith({{ $choiceBlock }}, 0)">New</button>
      </div>
    </div>
  @endif

  @if ($openDerId !== null)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/50 p-4 print:hidden" wire:key="form-overlay-{{ $openDerId }}">
      <div class="my-4 w-full max-w-6xl rounded-lg bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-gray-200 bg-lime-600 px-4 py-2 text-white">
          <h2 class="text-lg font-semibold">PNEC derivation <span class="font-mono">#{{ $openDerId }}</span></h2>
          <button type="button" class="text-2xl leading-none text-white hover:text-gray-200" wire:click="closeForm"
            title="Close and cancel this derivation">&times;</button>
        </div>
        <div class="p-4">
          <livewire:ecotox.pnec-derivation-form :der-id="$openDerId" :key="'pnec-form-'.$openDerId" />
        </div>
      </div>
    </div>
  @endif

  <div x-show="popup" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4 print:hidden"
    x-on:click.self="popup = null" x-on:keydown.escape.window="popup = null">
    <div class="max-h-[90vh] w-full max-w-3xl overflow-auto rounded-lg bg-white p-6 shadow-xl">
      <div class="mb-4 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-gray-900" x-text="popup && popup.title"></h2>
        <button type="button" class="text-2xl leading-none text-gray-500 hover:text-gray-800" x-on:click="popup = null">&times;</button>
      </div>
      <template x-if="popup && popup.type === 'reliability'">
        <table class="table-standard">
          <thead>
            <tr class="bg-gray-600 text-white">
              <th>Reliability Score</th>
              <th>Rationale</th>
              <th>Score System</th>
              <th>Affiliation</th>
            </tr>
          </thead>
          <tbody>
            <tr class="bg-gray-100">
              <td class="p-1 text-center" x-text="popup.reliability"></td>
              <td class="p-1" x-text="popup.rationale"></td>
              <td class="p-1 text-center" x-text="popup.system"></td>
              <td class="p-1 text-center" x-text="popup.affiliation"></td>
            </tr>
          </tbody>
        </table>
      </template>
      <template x-if="popup && popup.type === 'reference'">
        <div class="text-sm text-gray-800">
          <div x-text="popup.authors"></div>
          <div x-text="popup.study_title"></div>
          <div x-text="popup.source"></div>
        </div>
      </template>
    </div>
  </div>

  <x-ecotox-modal :auth-check="auth()->check()" :is-super-admin="auth()->check() && auth()->user()->hasRole('super_admin')" />
</div>
