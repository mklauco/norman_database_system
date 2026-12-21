<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full px-4 sm:px-6 lg:px-8">
      <div class="bg-white overflow-hidden shadow-xs sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <div class="mb-6 flex justify-between items-center gap-4">
            <div>
              <h2 class="text-xl font-semibold text-gray-800">Manuals</h2>
              <p class="text-sm text-gray-600 mt-1">Instructions for the pages of the NDS administration.</p>
            </div>
            @can('create', \App\Models\Backend\Manual::class)
              <a href="{{ route('manuals.create') }}" class="btn-submit whitespace-nowrap">New manual</a>
            @endcan
          </div>

          @php($isSuper = auth()->user()->hasRole('super_admin'))
          @if ($manuals->isEmpty())
            <div class="bg-gray-100 p-4 rounded-sm text-center">
              <p>No manuals yet.</p>
            </div>
          @else
            <div class="overflow-x-auto">
              <table class="table-standard w-full">
                <thead>
                  <tr class="bg-gray-600 text-white">
                    <th class="py-2 px-4 text-left">Title</th>
                    <th class="py-2 px-4 text-left">Pages</th>
                    <th class="py-2 px-4 text-left">Visible for</th>
                    @if ($isSuper)
                      <th class="py-2 px-4 text-left">State</th>
                    @endif
                    <th class="py-2 px-4 text-left">Last changed</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($manuals as $manual)
                    <tr class="{{ $loop->odd ? 'bg-slate-100' : 'bg-slate-200' }} hover:bg-slate-300 transition">
                      <td class="py-2 px-4">
                        <a href="{{ route('manuals.show', $manual) }}" class="link-lime-text font-medium">{{ $manual->title }}</a>
                        @if ($manual->description)
                          <div class="text-xs text-gray-500">{{ $manual->description }}</div>
                        @endif
                      </td>
                      <td class="py-2 px-4">
                        @foreach ($pages->resolve($manual->route_names ?? []) as $page)
                          <div>
                            @if ($page['url'])
                              <a href="{{ $page['url'] }}" class="link-lime-text font-mono text-xs">{{ $page['uri'] }}</a>
                            @else
                              <span class="font-mono text-xs">{{ $page['uri'] }}</span>
                            @endif
                          </div>
                        @endforeach
                      </td>
                      <td class="py-2 px-4">
                        {{ collect($manual->roles ?? [])->map(fn ($role) => \App\Models\Backend\Manual::ROLES[$role] ?? $role)->implode(', ') }}
                      </td>
                      @if ($isSuper)
                        <td class="py-2 px-4">
                          @if ($manual->is_active)
                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">Active</span>
                          @else
                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">Inactive</span>
                          @endif
                        </td>
                      @endif
                      <td class="py-2 px-4 whitespace-nowrap">
                        <span class="font-mono">{{ $manual->updated_at?->format('Y-m-d H:i') }}</span>
                        @if ($manual->updater)
                          <div class="text-gray-600">{{ $manual->updater->full_name }}</div>
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
