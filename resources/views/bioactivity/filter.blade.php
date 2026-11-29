<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg p-6 text-gray-900">
        <h1 class="text-xl font-semibold mb-4">NORMAN Bioactivity Database</h1>
        @if ($errors->any())
          <div class="border border-red-400 bg-red-50 p-4 mb-4" role="alert">
            <ul class="list-disc list-inside">
              @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        @endif
        <form action="{{ route('bioactivity.search.results') }}" method="POST">
          @csrf
          <fieldset class="border-b border-lime-400 pb-4">
            <legend class="text-lg font-semibold">Search options</legend>
            <div class="flex flex-wrap gap-6 mt-3">
              <label class="inline-flex items-center gap-2">
                <input type="radio" name="criteria" value="AND" @checked(old('criteria', $request->input('criteria', 'AND')) === 'AND')>
                All the selected criteria must comply
              </label>
              <label class="inline-flex items-center gap-2">
                <input type="radio" name="criteria" value="OR" @checked(old('criteria', $request->input('criteria')) === 'OR')>
                At least one of the selected criteria must comply
              </label>
            </div>
          </fieldset>

          <p class="bg-lime-50 p-3 my-4 text-sm">If no criteria are selected, the entire database will be displayed.</p>
          <label for="batch" class="block font-semibold mb-2">Chemical Batch search</label>
          <textarea id="batch" name="batch" rows="3" class="w-full border-gray-300 rounded-sm" placeholder="Enter CAS number, SMILES, or InChIKey, one per line (maximum 10 000)">{{ old('batch', $request->input('batch')) }}</textarea>

          <h2 class="text-lg font-semibold border-b border-lime-400 mt-6 mb-4 pb-2">Search criteria</h2>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <label for="compounds" class="block font-semibold mb-2">Chemical compound</label>
              <select id="compounds" name="compounds[]" multiple size="6" class="w-full border-gray-300 rounded-sm">
                @foreach ($substances as $substance)
                  <option value="{{ $substance->id }}" @selected(in_array((string) $substance->id, array_map('strval', (array) old('compounds', $request->input('compounds', []))), true))>{{ $substance->name }}{{ $substance->cas_number ? ' ('.$substance->cas_number.')' : '' }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="endpoints" class="block font-semibold mb-2">Activity measure</label>
              <select id="endpoints" name="endpoints[]" multiple size="6" class="w-full border-gray-300 rounded-sm">
                @foreach ($endpoints as $endpoint)
                  <option value="{{ $endpoint->id }}" @selected(in_array((string) $endpoint->id, array_map('strval', (array) old('endpoints', $request->input('endpoints', []))), true))>{{ $endpoint->name }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="adverse_effects" class="block font-semibold mb-2">Chemical Adverse effect</label>
              <select id="adverse_effects" name="adverse_effects[]" multiple size="6" class="w-full border-gray-300 rounded-sm">
                @foreach ($adverseEffects as $effect)
                  <option value="{{ $effect }}" @selected(in_array($effect, (array) old('adverse_effects', $request->input('adverse_effects', [])), true))>{{ $effect }}</option>
                @endforeach
              </select>
            </div>
            <div class="md:col-start-2">
              <label for="effect_types" class="block font-semibold mb-2">Bioassay EffectType</label>
              <select id="effect_types" name="effect_types[]" multiple size="6" class="w-full border-gray-300 rounded-sm">
                @foreach ($effectTypes as $effectType)
                  <option value="{{ $effectType }}" @selected(in_array($effectType, (array) old('effect_types', $request->input('effect_types', [])), true))>{{ $effectType }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="assays" class="block font-semibold mb-2">Bioassay Name</label>
              <select id="assays" name="assays[]" multiple size="6" class="w-full border-gray-300 rounded-sm">
                @foreach ($assays as $assay)
                  <option value="{{ $assay->id }}" @selected(in_array((string) $assay->id, array_map('strval', (array) old('assays', $request->input('assays', []))), true))>{{ $assay->name }}</option>
                @endforeach
                @foreach ($otherAssays as $assay)
                  <option value="other:{{ $assay }}" @selected(in_array('other:'.$assay, (array) old('assays', $request->input('assays', [])), true))>{{ $assay }} (other)</option>
                @endforeach
              </select>
            </div>
          </div>
          <p class="text-sm text-gray-600 mt-3">Hold Ctrl or Command to select multiple options.</p>
          <div class="flex justify-end gap-3 mt-6">
            <a href="{{ route('bioactivity.search.filter') }}" class="btn-clear">Reset</a>
            <button type="submit" class="btn-submit">Search</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</x-app-layout>
