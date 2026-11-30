@php
  $subColors = [5 => 'bg-emerald-50', 2 => 'bg-emerald-50', 4 => 'bg-amber-50', 3 => 'bg-rose-50', 1 => 'bg-gray-100'];
  $mainColors = [1 => 'bg-gray-300', 2 => 'bg-emerald-200', 5 => 'bg-emerald-200', 3 => 'bg-rose-200', 4 => 'bg-orange-200'];
  $cellColors = [1 => 'bg-lime-100', 2 => 'bg-orange-100'];
  $scoreOptions = $service->scoreOptions();
  $mainNumbers = array_column($built['mains'], 'number');
  $field = 'block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-lime-600 focus:ring-lime-600';
  $button = 'inline-flex items-center rounded-md bg-lime-600 px-2 py-1 text-xs font-medium text-white hover:bg-lime-700 disabled:cursor-not-allowed disabled:opacity-50';
@endphp

<div x-data="{
  open: [],
  all: @js($mainNumbers),
  toggle(n) { this.open = this.open.includes(n) ? this.open.filter(x => x !== n) : [...this.open, n]; },
}" class="space-y-6">

  <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
    <h1 class="mb-4 text-2xl font-bold text-gray-900">CRED evaluation</h1>
    <dl class="grid grid-cols-1 gap-4 md:grid-cols-3 lg:grid-cols-6">
      <div>
        <dt class="text-xs font-medium text-gray-500">Biotest ID</dt>
        <dd class="font-mono text-sm text-gray-900">{{ $record?->ecotox_id }}</dd>
      </div>
      <div>
        <dt class="text-xs font-medium text-gray-500">Substance</dt>
        <dd class="text-sm text-gray-900">{{ $record?->substance?->name }}</dd>
      </div>
      <div>
        <dt class="text-xs font-medium text-gray-500">Taxonomic group</dt>
        <dd class="text-sm text-gray-900">{{ $record?->taxonomic_group }}</dd>
      </div>
      <div>
        <dt class="text-xs font-medium text-gray-500">Scientific name</dt>
        <dd class="text-sm text-gray-900">{{ $record?->scientific_name }}</dd>
      </div>
      <div>
        <dt class="text-xs font-medium text-gray-500">Endpoint</dt>
        <dd class="text-sm text-gray-900">{{ $record?->endpoint }}</dd>
      </div>
      <div>
        <dt class="text-xs font-medium text-gray-500">Test type</dt>
        <dd class="text-sm text-gray-900">{{ $record?->test_type }}</dd>
      </div>
    </dl>
  </div>

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div class="flex gap-2">
      <button type="button" x-on:click="open = [...all]"
        class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:bg-gray-50">Expand all</button>
      <button type="button" x-on:click="open = []"
        class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:bg-gray-50">Collapse all</button>
    </div>
    <div class="flex items-center gap-2">
      <label for="compare-with" class="text-sm font-medium text-gray-800">Compare with</label>
      <select id="compare-with" wire:model.live="compareWith"
        class="rounded-md border-gray-300 text-sm shadow-xs focus:border-lime-600 focus:ring-lime-600">
        <option value="">---</option>
        @foreach ($candidates as $id => $name)
          <option value="{{ $id }}">{{ $name }}</option>
        @endforeach
      </select>
    </div>
  </div>

  <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-xs">
    <table class="min-w-[1500px] w-full border-collapse text-xs">
      <thead class="bg-gray-100 text-left text-gray-700">
        <tr>
          <th class="px-2 py-2">Number</th>
          <th class="px-2 py-2">Question</th>
          <th class="px-2 py-2">Parameter</th>
          <th class="px-2 py-2">Value</th>
          <th class="px-2 py-2">Edit</th>
          <th class="px-2 py-2 text-right">Screening score</th>
          <th class="px-2 py-2 text-right">Max score</th>
          <th class="px-2 py-2">Comment</th>
          <th class="px-2 py-2">Evaluation</th>
          <th class="px-2 py-2 text-right">Score</th>
          <th class="px-2 py-2">Compare (comment, evaluation, score)</th>
        </tr>
      </thead>

      @foreach ($built['mains'] as $main)
        @php
          $n = $main['number'];
          $other = $compare['mains'][$n] ?? null;
        @endphp
        <tbody wire:key="main-{{ $n }}" class="border-t border-gray-300">
          <tr class="{{ $mainColors[$main['saved']] ?? 'bg-gray-50' }} align-top font-medium">
            <td class="px-2 py-2 font-mono">
              <button type="button" x-on:click="toggle({{ $n }})" class="flex items-center gap-1" :aria-expanded="open.includes({{ $n }})">
                <span x-text="open.includes({{ $n }}) ? '▾' : '▸'"></span>{{ $n }}
              </button>
            </td>
            <td colspan="4" class="cursor-pointer px-2 py-2" x-on:click="toggle({{ $n }})">{{ $main['text'] }}</td>
            <td class="px-2 py-2 text-right">{{ $service->format($main['screening']) }}</td>
            <td class="px-2 py-2 text-right">{{ $service->format($main['effectiveMax']) }}</td>
            <td class="px-2 py-2 font-normal">
              <textarea wire:model="mainComments.{{ $n }}" rows="2" class="{{ $field }}"></textarea>
              <div class="mt-1 flex items-center gap-2">
                <button type="button" wire:click="saveMainComment({{ $n }})" wire:loading.attr="disabled" class="{{ $button }}">Save comment</button>
                @if (!empty($saved['m_'.$n]))
                  <span x-data="{ show: true }" x-init="setTimeout(() => show = false, 2500)" x-show="show" class="text-xs text-emerald-700">Saved</span>
                @endif
              </div>
              @error('m_'.$n)
                <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
              @enderror
            </td>
            <td class="px-2 py-2 font-normal">
              <select wire:key="main-eval-{{ $n }}-{{ $main['saved'] }}-{{ $revision }}"
                wire:change="saveMainEvaluation({{ $n }}, $event.target.value)" class="{{ $field }}">
                <option value="" disabled @selected($main['saved'] === null)>— choose —</option>
                @foreach ($main['options'] as $option)
                  <option value="{{ $option }}" @selected($main['saved'] === $option)>{{ $scoreOptions[$option]['name'] ?? $option }}</option>
                @endforeach
              </select>
              <span wire:loading wire:target="saveMainEvaluation" class="text-xs text-gray-500">Saving…</span>
            </td>
            <td class="px-2 py-2 text-right">{{ $main['score'] !== null ? $service->format($main['score']) : '' }}</td>
            <td class="px-2 py-2 font-normal">
              @if ($other)
                <div class="whitespace-pre-line">{{ $other['comment'] }}</div>
                <div class="font-medium">{{ $other['name'] }}</div>
                <div class="text-right">{{ $service->format($other['score']) }}</div>
              @endif
            </td>
          </tr>

          @foreach ($main['subs'] as $sub)
            @php
              $l = $sub['letter'];
              $rows = max(count($sub['params']), 1);
              $rowColor = $subColors[$sub['saved']] ?? '';
            @endphp
            @for ($i = 0; $i < $rows; $i++)
              @php $p = $sub['params'][$i] ?? null; @endphp
              <tr x-show="open.includes({{ $n }})" wire:key="sub-{{ $l }}-{{ $i }}" class="{{ $rowColor }} align-top border-t border-gray-200">
                @if ($i === 0)
                  <td rowspan="{{ $rows }}" class="px-2 py-2 font-mono">{{ $l }}</td>
                  <td rowspan="{{ $rows }}" class="px-2 py-2">{{ $sub['text'] }}</td>
                @endif
                <td class="px-2 py-2">{{ $p['label'] ?? '' }}</td>
                <td class="px-2 py-2 {{ $cellColors[$p['color'] ?? 0] ?? '' }}">
                  @if ($p && $p['editable'])
                    @if ($p['type'] === 'dropdown')
                      @php $choices = in_array($p['value'], $p['options'], true) || $p['value'] === '' ? $p['options'] : [...$p['options'], $p['value']]; @endphp
                      <select wire:key="val-{{ $p['column'] }}-{{ $p['value'] }}-{{ $revision }}"
                        wire:change="saveValue('{{ $p['column'] }}', $event.target.value)" class="{{ $field }}">
                        <option value="">---</option>
                        @foreach ($choices as $choice)
                          <option value="{{ $choice }}" @selected($choice === $p['value'])>{{ $choice }}</option>
                        @endforeach
                      </select>
                    @else
                      <textarea wire:model="values.{{ $p['column'] }}" rows="2" class="{{ $field }}"></textarea>
                      <button type="button" wire:click="saveValue('{{ $p['column'] }}')" wire:loading.attr="disabled" class="{{ $button }} mt-1">Save</button>
                    @endif
                    @if (!empty($saved['p_'.$p['column']]))
                      <span x-data="{ show: true }" x-init="setTimeout(() => show = false, 2500)" x-show="show" class="text-xs text-emerald-700">Saved</span>
                    @endif
                    @error('p_'.$p['column'])
                      <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                    @enderror
                  @else
                    {{ $p['value'] ?? '' }}
                  @endif
                </td>
                <td class="px-2 py-2">
                  @if ($p && $p['lastEditor'] !== '')
                    <button type="button" wire:click="openHistory('{{ $p['column'] }}')" class="link-lime-text block text-left text-xs">{{ $p['lastEditor'] }}</button>
                  @endif
                </td>
                <td class="px-2 py-2 text-right">{{ $p ? $service->format($p['screening']) : '' }}</td>
                @if ($i === 0)
                  <td rowspan="{{ $rows }}" class="px-2 py-2 text-right">{{ $service->format($sub['max']) }}</td>
                  <td rowspan="{{ $rows }}" class="px-2 py-2">
                    <textarea wire:model="subComments.{{ $l }}" rows="3" class="{{ $field }}"></textarea>
                    <div class="mt-1 flex items-center gap-2">
                      <button type="button" wire:click="saveSubComment('{{ $l }}')" wire:loading.attr="disabled" class="{{ $button }}">Save comment</button>
                      @if (!empty($saved['s_'.$l]))
                        <span x-data="{ show: true }" x-init="setTimeout(() => show = false, 2500)" x-show="show" class="text-xs text-emerald-700">Saved</span>
                      @endif
                    </div>
                    @error('s_'.$l)
                      <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                    @enderror
                  </td>
                  <td rowspan="{{ $rows }}" class="px-2 py-2">
                    <select wire:key="sub-eval-{{ $l }}-{{ $sub['saved'] }}-{{ $revision }}"
                      wire:change="saveSubEvaluation('{{ $l }}', $event.target.value)"
                      class="{{ $field }} {{ $sub['preselected'] ? 'italic text-gray-500' : '' }}">
                      @foreach ($scoreOptions as $value => $option)
                        <option value="{{ $value }}" @selected($sub['shown'] === $value)>{{ $option['name'] }}</option>
                      @endforeach
                    </select>
                    @if ($sub['preselected'])
                      <button type="button" wire:click="saveSubEvaluation('{{ $l }}', '{{ $sub['shown'] }}')" class="{{ $button }} mt-1">Accept suggestion</button>
                    @endif
                    <span wire:loading wire:target="saveSubEvaluation" class="text-xs text-gray-500">Saving…</span>
                  </td>
                  <td rowspan="{{ $rows }}" class="px-2 py-2 text-right">{{ $service->format($sub['score']) }}</td>
                  <td rowspan="{{ $rows }}" class="px-2 py-2"></td>
                @endif
              </tr>
            @endfor
          @endforeach
        </tbody>
      @endforeach
    </table>
  </div>

  <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-x-8 gap-y-1 rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm shadow-lg">
    <span>Total screening: <strong>{{ $service->format($built['totalScreening']) }}</strong> ({{ $service->format($built['screeningPercent']) }} %)</span>
    <span>Total max: <strong>{{ $service->format($built['totalMax']) }}</strong></span>
    <span>Total score: <strong>{{ $service->format($built['totalScore']) }}</strong> ({{ $service->format($built['scorePercent']) }} %)</span>
    @if ($compare)
      <span class="text-gray-700">Other expert: <strong>{{ $service->format($compare['total']) }}</strong> ({{ $service->format($compare['percent']) }} %)</span>
    @endif
    <span class="text-gray-500">Answered {{ $built['savedMains'] }} / {{ count($built['mains']) }}</span>
  </div>

  <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
    <h2 class="mb-4 text-lg font-semibold text-gray-900">Summary evaluation</h2>
    <div class="grid gap-4 md:grid-cols-3">
      <div>
        <label for="summary-evaluation" class="mb-1 block text-sm font-medium text-gray-800">Evaluation</label>
        <select id="summary-evaluation" wire:model="summaryEvaluation" class="{{ $field }}">
          <option value="">— choose —</option>
          @foreach ($summaryOptions as $option)
            <option value="{{ $option }}">{{ $option }} – {{ $service::EVALUATIONS[$option] }}</option>
          @endforeach
        </select>
      </div>
      <div class="md:col-span-2">
        <label for="summary-comment" class="mb-1 block text-sm font-medium text-gray-800">Summary final comment</label>
        <textarea id="summary-comment" wire:model="summaryComment" rows="4" class="{{ $field }}"></textarea>
      </div>
    </div>
    @error('close')
      <p class="mt-2 text-sm text-rose-700">{{ $message }}</p>
    @enderror
    <div class="mt-4 flex items-center gap-3">
      <button type="button" wire:click="closeEvaluation" wire:loading.attr="disabled" @disabled(!$built['allAnswered'])
        class="rounded-md bg-lime-600 px-4 py-2 text-sm font-medium text-white hover:bg-lime-700 disabled:cursor-not-allowed disabled:opacity-50">
        Close / Save evaluation
      </button>
      @unless ($built['allAnswered'])
        <span class="text-sm text-gray-600">Answer all {{ count($built['mains']) }} main questions first.</span>
      @endunless
      @if (!empty($saved['close']))
        <span class="text-sm text-emerald-700">Saved</span>
      @endif
    </div>
  </div>

  <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-xs">
    <h2 class="px-6 pt-4 text-lg font-semibold text-gray-900">Closed evaluations</h2>
    <table class="mt-2 w-full text-sm">
      <thead class="bg-gray-100 text-left text-gray-700">
        <tr>
          <th class="px-4 py-2">Expert</th>
          <th class="px-4 py-2">Evaluation</th>
          <th class="px-4 py-2 text-right">Total Score</th>
          <th class="px-4 py-2 text-right">Score</th>
          <th class="px-4 py-2 text-right">Score [%]</th>
          <th class="px-4 py-2">Comment</th>
          <th class="px-4 py-2">Date</th>
          <th class="px-4 py-2">PDF</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-200">
        @forelse ($closed as $row)
          <tr wire:key="closed-{{ $row['userId'] }}" class="align-top">
            <td class="px-4 py-2">{{ $row['expert'] }}</td>
            <td class="px-4 py-2">{{ $row['evaluation'] }}</td>
            <td class="px-4 py-2 text-right">{{ $service->format($row['total']) }}</td>
            <td class="px-4 py-2 text-right">{{ $service->format($row['score']) }}</td>
            <td class="px-4 py-2 text-right">{{ $service->format($row['percent']) }}</td>
            <td class="px-4 py-2 whitespace-pre-line">{{ $row['comment'] }}</td>
            <td class="px-4 py-2 whitespace-nowrap">{{ $row['date'] }}</td>
            <td class="px-4 py-2">
              <a href="{{ route('ecotox.credevaluation.pdf', ['recordId' => $ecotoxId, 'userId' => $row['userId']]) }}" target="_blank" class="link-lime-text">PDF</a>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="8" class="px-4 py-4 text-gray-500">No closed evaluations yet.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  @if ($history)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4" wire:key="history-modal">
      <div class="max-h-[80vh] w-full max-w-3xl overflow-y-auto rounded-lg bg-white p-6 shadow-xl">
        <div class="mb-4 flex items-start justify-between gap-4">
          <h2 class="text-lg font-semibold text-gray-900">Changes of <span class="font-mono">{{ $historyColumn }}</span></h2>
          <button type="button" wire:click="closeHistory" class="rounded-md border border-gray-300 px-3 py-1 text-sm text-gray-800 hover:bg-gray-50">Close</button>
        </div>
        <p class="mb-3 text-sm text-gray-800">Original: {{ $history['original'] }}</p>
        <table class="w-full text-sm">
          <thead class="bg-gray-100 text-left text-gray-700">
            <tr>
              <th class="px-3 py-2">Name</th>
              <th class="px-3 py-2">Date</th>
              <th class="px-3 py-2">Changed to</th>
              <th class="px-3 py-2">Changed in</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            @foreach ($history['rows'] as $change)
              <tr class="align-top">
                <td class="px-3 py-2">{{ $change['name'] }}</td>
                <td class="px-3 py-2 whitespace-nowrap">{{ $change['date'] }}</td>
                <td class="px-3 py-2">{{ $change['changedTo'] }}</td>
                <td class="px-3 py-2">{{ $change['type'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @endif
</div>
