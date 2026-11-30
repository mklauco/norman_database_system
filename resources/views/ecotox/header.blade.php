<div class="px-4 sm:px-6 lg:px-8">
  <span class="mr-12 font-bold text-lime-700">
    Ecotoxicology Database
  </span>

  <x-nav-link-header :href="route('ecotoxhome.index')" :active="request()->routeIs('ecotoxhome.*')">
    Home
  </x-nav-link-header>

  <x-nav-link-header :href="route('ecotox.data.search.filter')" :active="request()->routeIs('ecotox.data.*')">
    Search Ecotox data
  </x-nav-link-header>

  @role('super_admin|admin|ecotox')
  <x-nav-link-header :href="route('ecotox.credevaluation.search.filter')" :active="request()->routeIs('ecotox.credevaluation.*')">
    CRED Evaluation
  </x-nav-link-header>

  <x-nav-link-header :href="route('ecotox.pnecderivation.index')" :active="request()->routeIs('ecotox.pnecderivation.*')">
    PNEC Derivation
  </x-nav-link-header>
  @endrole

  <x-nav-link-header :href="route('ecotox.quality.search.filter')" :active="request()->routeIs('ecotox.quality.*')">
    Search Quality Target
  </x-nav-link-header>

  <x-nav-link-header :href="route('ecotox.lowestpnec.index')" :active="request()->routeIs('ecotox.lowestpnec.*')">
    Lowest PNECs
  </x-nav-link-header>

  <x-nav-link-header :href="route('templates.specific.index', ['code' => 'ecotox'])" :active="request()->routeIs('templates.specific.index') && request()->route('code') === 'ecotox'">
    DCT Download
  </x-nav-link-header>

  @role('super_admin|admin')
  <x-nav-link-header :href="route('ecotox.admin.multiple')" :active="request()->routeIs('ecotox.admin.*')">
    Admin
  </x-nav-link-header>
  @endrole

  @role('super_admin')
  <x-nav-link-header :href="route('querylog.index', ['module' => 'ecotox'])" :active="request()->routeIs('querylog.*')">
    History of search
  </x-nav-link-header>
  @endrole

  @auth
  <x-nav-link-header :href="route('export_downloads.index', ['user_id' => auth()->id()])" :active="request()->routeIs('export_downloads.*')">
    My Downloads
  </x-nav-link-header>
  @endauth
</div>
