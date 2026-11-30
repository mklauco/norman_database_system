<div class="px-4 sm:px-6 lg:px-8">
  <span class="mr-12 font-bold text-lime-700">
    Bioactivity
  </span>

  <x-nav-link-header :href="route('bioactivity.home.index')" :active="request()->routeIs('bioactivity.home.index')">
    Home
  </x-nav-link-header>

  @if(request()->routeIs('bioactivity.search.show'))
  <span class="inline-flex py-4 mr-5 items-center border-b-2 border-transparent text-sm font-medium leading-5 text-gray-400 cursor-not-allowed"
        title="You are viewing a record in a new tab. To return to search results, close this tab or use your browser's back button."
        aria-label="Search is disabled on this page">
    Search
  </span>
  @else
  <x-nav-link-header :href="route('bioactivity.search.filter')" :active="request()->routeIs('bioactivity.search.*')">
    Search
  </x-nav-link-header>
  @endif

  <x-nav-link-header :href="route('templates.specific.index', ['code' => 'bioactivity'])" :active="request()->is('backend/templates/entity/bioactivity*')">
    DCT Download
  </x-nav-link-header>
</div>
