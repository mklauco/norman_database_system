<div class="mb-6 flex flex-wrap items-center gap-4 border-b border-gray-200 pb-3 text-sm">
  <span class="font-semibold text-gray-800">Lowest PNEC admin</span>
  <a href="{{ route('ecotox.admin.multiple') }}" class="{{ request()->routeIs('ecotox.admin.multiple*') ? 'font-semibold text-lime-700 underline' : 'link-lime-text' }}">List of multiple lowest PNEC</a>
  <a href="{{ route('ecotox.admin.summary') }}" class="{{ request()->routeIs('ecotox.admin.summary') ? 'font-semibold text-lime-700 underline' : 'link-lime-text' }}">List of lowest PNEC - summary</a>
  @role('super_admin')
  <a href="{{ route('ecotox.admin.verified') }}" class="{{ request()->routeIs('ecotox.admin.verified*') ? 'font-semibold text-lime-700 underline' : 'link-lime-text' }}">Verified Lowest PNEC - Settings</a>
  @endrole
</div>
@foreach (['success' => 'bg-lime-100 border-lime-400 text-lime-800', 'error' => 'bg-red-100 border-red-400 text-red-700'] as $key => $classes)
  @if (session()->has($key))
    <div class="mb-4 rounded-sm border px-4 py-3 text-sm {{ $classes }}" role="alert">{{ session($key) }}</div>
  @endif
@endforeach
