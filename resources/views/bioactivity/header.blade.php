<div class="px-4 sm:px-6 lg:px-8">
  <span class="mr-12 font-bold text-lime-700">
    Bioactivity
  </span>

  <x-nav-link-header :href="route('bioactivity.home.index')" :active="request()->routeIs('bioactivity.home.index')">
    Home
  </x-nav-link-header>

  <x-nav-link-header :href="route('bioactivity.search.filter')" :active="request()->routeIs('bioactivity.search.*')">
    Search
  </x-nav-link-header>

  <x-nav-link-header :href="route('templates.specific.index', ['code' => 'bioactivity'])" :active="request()->is('backend/templates/entity/bioactivity*')">
    DCT Download
  </x-nav-link-header>
</div>
