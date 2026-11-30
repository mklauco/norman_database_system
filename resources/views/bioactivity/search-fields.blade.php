@foreach ($filters as $key => $value)
  @if (is_array($value))
    @foreach ($value as $item)
      <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
    @endforeach
  @elseif ($value !== null)
    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
  @endif
@endforeach
