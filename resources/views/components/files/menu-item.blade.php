@props(['tone' => 'default'])

<button
  type="button"
  role="menuitem"
  {{ $attributes->merge(['class' => 'block w-full px-4 py-2 text-left text-sm hover:bg-gray-100 focus:bg-gray-100 focus:outline-hidden '.($tone === 'danger' ? 'text-red-700' : 'text-gray-700')]) }}
>{{ $slot }}</button>
