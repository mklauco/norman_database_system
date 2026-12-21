@props([
    'label',
    'name',
    'id' => null,
    'type' => 'text',
    'editable' => true,
    'value' => null,
    'display' => null,
    'model' => null,
    'required' => false,
    'reqExpr' => null,
    'maxlength' => null,
    'max' => null,
    'rows' => 3,
    'mono' => false,
    'placeholder' => null,
    'accept' => null,
    'hint' => null,
    'bag' => 'default',
    'showErrors' => true,
    'errorsExpr' => null,
])

@php
$fieldId = $id ?? $name;
$errorMessage = ($editable && $showErrors) ? $errors->getBag($bag)->first($name) : null;
$hasValue = $value !== null && $value !== '';
$inputClasses = 'block w-full rounded-md border-gray-300 shadow-xs focus:border-gray-500 focus:ring-gray-500 text-sm'
    .($mono ? ' font-mono' : '');
$hasCounter = $editable && $maxlength && ! in_array($type, ['file', 'select', 'date', 'number'], true);
$isLong = $type === 'textarea';
$counterStart = ($hasCounter && ! $model) ? mb_strlen(str_replace(["\r\n", "\r"], "\n", (string) $value)) : null;
$leftExpr = $hasCounter ? '('.$maxlength.' - '.($model ? "[...String({$model} ?? '')].length" : 'n').')' : null;
$counterText = "(l => String(Math.abs(l)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (l >= 0 ? ' characters left' : ' characters too many, shorten the text'))({$leftExpr})";
$fileCheck = "fileError = (\$event.target.files[0] && \$event.target.files[0].size > 104857600) ? 'The DCT file may not be larger than 100 MB.' : ((\$event.target.files[0] && \$event.target.files[0].size === 0) ? 'The DCT file is empty.' : ''); \$event.target.setCustomValidity(fileError)";
$wrapperData = $counterStart !== null ? '{ n: '.$counterStart.' }' : (($editable && $type === 'file') ? "{ fileError: '' }" : null);
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'min-w-0']) }} @if($wrapperData) x-data="{{ $wrapperData }}" @endif>
  @if($editable)
    <label for="{{ $fieldId }}" class="mb-1 block text-sm font-medium text-gray-700">
      {{ $label }}
      @if($required)
        <span class="text-red-600" aria-hidden="true">*</span>
      @elseif($reqExpr)
        <span class="text-red-600" aria-hidden="true" x-show="{{ $reqExpr }}">*</span>
      @endif
      {{ $labelExtra ?? '' }}
    </label>

    @if($type === 'textarea')
      <textarea
        name="{{ $name }}"
        id="{{ $fieldId }}"
        rows="{{ $rows }}"
        @if($required) required @elseif($reqExpr) x-bind:required="{{ $reqExpr }}" @endif
        @if($placeholder) placeholder="{{ $placeholder }}" @endif
        @if($model) x-model="{{ $model }}" @elseif($counterStart !== null) x-on:input="n = [...$event.target.value].length" @endif
        @if($errorMessage) aria-invalid="true" @endif
        {{ $attributes->except('class') }}
        class="{{ $inputClasses }} {{ $errorMessage ? 'border-red-500' : '' }}"
      >{{ $model ? '' : $value }}</textarea>
    @elseif($type === 'select')
      <select
        name="{{ $name }}"
        id="{{ $fieldId }}"
        @if($required) required @elseif($reqExpr) x-bind:required="{{ $reqExpr }}" @endif
        @if($model) x-model="{{ $model }}" @endif
        @if($errorMessage) aria-invalid="true" @endif
        {{ $attributes->except('class') }}
        class="{{ $inputClasses }} {{ $errorMessage ? 'border-red-500' : '' }}"
      >{{ $slot }}</select>
    @else
      <input
        type="{{ $type }}"
        name="{{ $name }}"
        id="{{ $fieldId }}"
        @if($model) x-model="{{ $model }}" @elseif($type !== 'file') value="{{ $value }}" @endif
        @if(! $model && $counterStart !== null) x-on:input="n = [...$event.target.value].length" @endif
        @if($type === 'file') x-on:change="{{ $fileCheck }}" @endif
        @if($max !== null) max="{{ $max }}" @endif
        @if($accept) accept="{{ $accept }}" @endif
        @if($required) required @elseif($reqExpr) x-bind:required="{{ $reqExpr }}" @endif
        @if($placeholder) placeholder="{{ $placeholder }}" @endif
        @if($errorMessage) aria-invalid="true" @endif
        {{ $attributes->except('class') }}
        class="{{ $type === 'file' ? 'block w-full text-sm text-gray-500 file:mr-4 file:rounded-md file:border-0 file:bg-gray-200 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-gray-800 hover:file:bg-gray-300' : $inputClasses }} {{ $errorMessage ? 'border-red-500' : '' }}"
      >
    @endif

    @if($hasCounter)
      <p
        class="mt-1 text-right text-xs"
        x-bind:class="{{ $leftExpr }} < 0 ? 'font-medium text-red-600' : 'text-gray-500'"
        @unless($isLong) x-show="{{ $leftExpr }} < 50" style="display: none;" @endunless
        aria-live="polite"
        x-text="{{ $counterText }}"
      ></p>
    @endif
    @if($type === 'file')
      <p class="mt-1 text-sm text-red-600" x-show="fileError" x-text="fileError" style="display: none;"></p>
    @endif
    @if($hint)
      <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @if($errorMessage)
      <p class="mt-1 text-sm text-red-600" @if($errorsExpr) x-show="{{ $errorsExpr }}" @endif>{{ $errorMessage }}</p>
    @endif
  @else
    <div class="text-sm font-medium text-gray-500">{{ $label }}</div>
    @if(trim((string) $slot) !== '')
      <div class="text-sm text-gray-900 break-words">{{ $slot }}</div>
    @else
      @php $shown = $display ?? $value; @endphp
      @if($shown !== null && $shown !== '')
        <div class="text-sm text-gray-900 break-words {{ $mono ? 'font-mono' : '' }} {{ $type === 'textarea' ? 'whitespace-pre-wrap' : '' }}">{{ $shown }}</div>
      @else
        <div class="text-sm italic text-gray-500">Unknown</div>
      @endif
    @endif
  @endif
</div>
