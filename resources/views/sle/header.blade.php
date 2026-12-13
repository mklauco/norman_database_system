<div class="px-4 sm:px-6 lg:px-8">
  <span class="mr-12 font-bold text-lime-700">
    NORMAN Suspect List Exchange
  </span>

  <x-nav-link-header :href="route('slehome.index')" :active="request()->is('*slehome*')">
    Home
  </x-nav-link-header>

  <x-nav-link-header :href="route('sle.sources.index')" :active="request()->is('*sources*') && !request()->is('*database*')">
    Sources
  </x-nav-link-header>

  @role('admin|super_admin')
  <x-nav-link-header :href="route('sle.sources.database')" :active="request()->is('*database*')">
    Database Management
  </x-nav-link-header>
  @endrole

  {{-- <x-nav-link-header :href="route('codsearch.filter')" :active="request()->is('*codsearch*')">
    Search
  </x-nav-link-header> --}}

  {{-- <x-nav-link-header :href="route('dctitems.index')" :active="request()->is('*dctitems*')">
    DCT Download
  </x-nav-link-header> --}}

  @role('super_admin')
  {{-- <x-nav-link-header :href="route('querylog.index')" :active="request()->is('*querylog*')">
    History of search
  </x-nav-link-header> --}}
  @else
  {{-- <x-nav-link-header>
    History of search <i class="fas fa-lock ml-2"></i>
  </x-nav-link-header> --}}
  @endrole

  {{-- @if(request()->is('*filter') == true)
  <x-nav-link-header :href="route('substances.index')" :active="request()->is('*search')">
    Full View
  </x-nav-link-header>
  @else
  <x-nav-link-header :href="request()->fullUrl()" :active="request()->is('*search')">
    Current View
  </x-nav-link-header>
  @endif   --}}

  {{-- <x-nav-link-header :href="route('duplicates.index')" :active="request()->is('*duplicates*')">
    Duplicates
  </x-nav-link-header>

  @if(request()->routeIs('substances.show') == true)
  <x-nav-link-header :href="route('substances.show', $substance->id)" :active="request()->routeIs('substances.show')">
    Showing Specific Substance
  </x-nav-link-header>
  @endif --}}
</div>