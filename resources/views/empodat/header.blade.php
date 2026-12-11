<div class="px-4 sm:px-6 lg:px-8">
  <span class="mr-12 font-bold text-lime-700">
    Chemical Occurrence Data
  </span>

  <x-nav-link-header :href="route('codhome.index')" :active="request()->is('*home*')">
    Home
  </x-nav-link-header>

  <x-nav-link-header :href="route('codsearch.filter')" :active="request()->is('*search*')">
    Search
  </x-nav-link-header>

  <x-nav-link-header :href="route('empodat.templates', ['code' => 'empodat'])" :active="request()->is('empodat/templates/entity/empodat*')">
    DCT Download
  </x-nav-link-header>

  <x-nav-link-header :href="route('empodat.statistics.index')" :active="request()->is('empodat/statistics*')">
    Statistics
  </x-nav-link-header>



  @hasanyrole('super_admin|admin')
  <x-nav-link-header :href="route('backend.empodat.stations.index')" :active="request()->is('empodat/stations*')">
    Stations
  </x-nav-link-header>
  @endhasanyrole

  @role('super_admin')

  <x-nav-link-header :href="route('querylog.index', ['module' => 'empodat'])" :active="request()->is('*querylog*')">
    History of search
  </x-nav-link-header>
  @endrole

  @auth
  <x-nav-link-header :href="route('export_downloads.index', ['user_id' => auth()->id()])" :active="request()->is('*export-downloads*')">
    My Downloads
  </x-nav-link-header>
  @endauth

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