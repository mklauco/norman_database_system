@php
  $manualLinks = collect();
  $routeName = \Illuminate\Support\Facades\Route::currentRouteName();
  $user = auth()->user();

  if ($user && $routeName !== null && ! str_starts_with($routeName, 'manuals.') && $user->hasAnyRole(['super_admin', 'admin'])) {
      static $hasManualsTable = null;
      $hasManualsTable ??= \Illuminate\Support\Facades\Schema::hasTable('manuals');

      if ($hasManualsTable) {
          $manualLinks = \App\Models\Backend\Manual::query()
              ->visibleTo($user)
              ->forRoute($routeName)
              ->orderBy('title')
              ->get(['id', 'slug', 'title']);
      }
  }
@endphp
@if ($manualLinks->isNotEmpty())
  <div class="px-4 sm:px-0 pb-2 flex justify-end items-center gap-2 text-sm text-gray-600">
    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
    <span>Manual:</span>
    @foreach ($manualLinks as $manualLink)
      <a href="{{ route('manuals.show', $manualLink) }}" target="_blank" rel="noopener" title="Opens in a new tab" class="link-lime-text text-sm">{{ $manualLink->title }}</a>@if (! $loop->last)<span>,</span>@endif
    @endforeach
  </div>
@endif
