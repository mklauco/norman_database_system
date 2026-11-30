{{-- A record value that may be an uploaded file: its original name as a link (or plain for users who may not download), else the text. --}}
@if (! empty($file))
  @if ($file['url'] !== null)
    <a href="{{ $file['url'] }}" target="_blank" class="link-lime-text">{{ $file['name'] }}</a>
  @else
    {{ $file['name'] }}
  @endif
@else
  {{ $text ?? '' }}
@endif
