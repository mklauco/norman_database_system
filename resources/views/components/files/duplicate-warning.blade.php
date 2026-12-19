@props([
    'ids' => [],
    'message' => null,
    'condition' => null,
])

@if(count($ids) > 0)
  @if($condition)
    <template x-if="{{ $condition }}">
  @endif
  <div class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
    <p class="font-medium">{{ $message ?: 'This file is already stored in another dataset.' }}</p>
    <ul class="mt-1 list-disc list-inside">
      @foreach($ids as $datasetId)
        <li>Dataset <a href="{{ route('files.show', $datasetId) }}" target="_blank" rel="noopener" class="link-lime-text font-mono">{{ $datasetId }}</a></li>
      @endforeach
    </ul>
    <p class="mt-2">Choose the file again and tick the box to upload it anyway.</p>
    <label class="mt-2 flex items-center gap-2 font-medium">
      <input type="checkbox" name="confirm_duplicate" value="1" class="rounded-sm border-gray-300 text-lime-600 focus:ring-lime-500">
      Upload it anyway
    </label>
  </div>
  @if($condition)
    </template>
  @endif
@endif
