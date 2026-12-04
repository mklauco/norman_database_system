<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white overflow-visible shadow-lg rounded-0">
        <form id="searchBioactivity" name="searchBioactivity" action="{{ route('bioactivity.search.results') }}" method="POST">
          @csrf
          <div class="p-4 text-gray-900 grid grid-cols-1 gap-4">

            @if ($errors->any())
              <div class="border border-red-400 bg-red-50 p-4" role="alert">
                <ul class="list-disc list-inside">
                  @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                  @endforeach
                </ul>
              </div>
            @endif

            <div id="searchOptions">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Search options:</div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                  <label class="inline-flex items-center">
                    <input type="radio" class="form-radio text-sky-600" name="criteria" value="AND" @checked(old('criteria', $request->input('criteria', 'AND')) === 'AND')>
                    <span class="ml-2">All the selected criteria must comply</span>
                  </label>
                  <label class="inline-flex items-center">
                    <input type="radio" class="form-radio text-sky-600" name="criteria" value="OR" @checked(old('criteria', $request->input('criteria')) === 'OR')>
                    <span class="ml-2">At least one of the selected criteria must comply</span>
                  </label>
                </div>
              </div>
            </div>

            <div id="searchBatch">
              <div class="bg-gray-100 p-2">
                <label for="batch" class="block font-bold mb-2">Chemical Batch search:</label>
                <textarea id="batch" name="batch" rows="3" class="form-text w-full" placeholder="Enter CAS number, SMILES, or InChIKey, one per line (maximum 10 000)">{{ old('batch', $request->input('batch')) }}</textarea>
              </div>
            </div>

            <div id="searchSubstances">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Chemical compound:</div>
                @livewire('shared.substance-picker', ['multiple' => true, 'scope' => 'all', 'existingSubstances' => old('compounds', $request->input('compounds', []))])
              </div>
            </div>

            <div id="searchEndpoints">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Activity measure:</div>
                <x-multiselect name="endpoints" label="Activity measure" :options="$endpoints->pluck('name', 'id')->all()" :selected="array_map('intval', (array) old('endpoints', $request->input('endpoints', [])))" />
              </div>
            </div>

            <div id="searchAdverseEffects">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Chemical Adverse effect:</div>
                <x-multiselect name="adverse_effects" label="Chemical adverse effect" :options="collect($adverseEffects)->mapWithKeys(fn ($effect) => [$effect => $effect])->all()" :selected="(array) old('adverse_effects', $request->input('adverse_effects', []))" />
              </div>
            </div>

            <div id="searchEffectTypes">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Bioassay EffectType:</div>
                <x-multiselect name="effect_types" label="Bioassay effect type" :options="collect($effectTypes)->mapWithKeys(fn ($type) => [$type => $type])->all()" :selected="(array) old('effect_types', $request->input('effect_types', []))" />
              </div>
            </div>

            <div id="searchAssays">
              <div class="bg-gray-100 p-2">
                <div class="font-bold mb-2">Bioassay Name:</div>
                @php
                  $assayOptions = $assays->pluck('name', 'id')->all();
                  foreach ($otherAssays as $otherAssay) {
                      $assayOptions['other:'.$otherAssay] = $otherAssay.' (other)';
                  }
                @endphp
                <x-multiselect name="assays" label="Bioassay name" :options="$assayOptions" :selected="array_map('strval', (array) old('assays', $request->input('assays', [])))" />
              </div>
            </div>

            <div class="flex justify-end m-2">
              <a href="{{ route('bioactivity.search.filter') }}" class="btn-clear mx-2">Reset</a>
              <button type="submit" class="btn-submit">Search</button>
            </div>

            <ul class="list-disc list-inside text-gray-700 text-sm">
              <li>All search criteria are optional. If no criteria are selected, the entire database will be displayed.</li>
            </ul>
          </div>
        </form>
      </div>
    </div>
  </div>
</x-app-layout>
