{{-- The versions as a table. Variables come from _versions. --}}
@use('App\Models\Backend\FileVersion')
  <div class="overflow-x-auto">
    <table class="table-standard w-full min-w-[32rem]">
      <thead>
        <tr class="bg-gray-600 text-white">
          <th scope="col" class="px-2 py-1 text-left">Version</th>
          <th scope="col" class="px-2 py-1 text-left whitespace-nowrap">Received</th>
          <th scope="col" class="px-2 py-1 text-left whitespace-nowrap">Processed</th>
          <th scope="col" class="px-2 py-1 text-center whitespace-nowrap">Actions</th>
        </tr>
      </thead>
      <tbody>
        @forelse($versions as $version)
          @php
            $status = $version->status($datasetHasProcessedVersion);
            $missing = $version->isFileMissing();
            $isCopy = $version->isCopy();
            $locked = $version->is_rejected || $version->is_deleted;
            $sentence = $version->is_first_recorded ? $version->firstRecordedSentence() : null;
            $sender = $version->senderName();
          @endphp
          <tr class="@if($loop->odd) bg-slate-100 @else bg-slate-200 @endif hover:bg-slate-300 transition {{ $version->is_deleted ? 'text-gray-500' : '' }}">
            <td class="px-2 py-1">
              <div class="flex flex-wrap items-center gap-1.5">
                @if($version->version_name)
                  <span class="font-semibold text-gray-900">{{ $version->version_name }}</span>
                @endif
                @if($version->is_first_recorded)
                  <span class="rounded-sm bg-gray-700 px-1.5 py-0.5 text-xs font-bold uppercase tracking-wide text-white">First recorded</span>
                @endif
              </div>
              @if($sentence)
                <p class="mt-1 text-xs text-gray-600">{{ $sentence }}</p>
              @endif
              <div class="break-all text-gray-700">
                {{ $version->file_name ?: $unknown }}
                @if($missing)
                  <span class="ml-1 inline-block whitespace-nowrap rounded-sm bg-red-100 px-1 py-0.5 text-xs font-medium text-red-800">File missing</span>
                @endif
              </div>
              @if($version->is_file_replaced)
                <p class="mt-1 flex items-start gap-1 text-xs text-amber-800">
                  <svg class="h-4 w-4 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" role="img" aria-label="File replaced">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                  </svg>
                  <span>The file of this version was replaced on <span class="font-mono">{{ $version->uploaded_at ? $version->uploaded_at->format('Y-m-d') : $unknown }}</span> by {{ $version->uploader ? $personName($version->uploader) : $unknown }}.</span>
                </p>
              @endif
              <div class="mt-0.5 text-xs text-gray-400">Internal ID: <span class="font-mono">{{ $version->id }}</span></div>
            </td>
            <td class="px-2 py-1 whitespace-nowrap">
              @if($version->received_at)
                <div class="font-mono">{{ $version->received_at->format('Y-m-d') }}</div>
              @else
                <div class="italic text-gray-500">{{ $unknown }}</div>
              @endif
              <div class="text-xs text-gray-600">{{ $sender ?: $unknown }}</div>
            </td>
            <td class="px-2 py-1 whitespace-nowrap">
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-sm px-1 py-0.5 text-xs font-medium {{ $statusClasses[$status] ?? 'bg-gray-200 text-gray-800' }}">{{ $status }}</span>
                @if($isSuper)
                  <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $version->is_processed ? 'true' : 'false' }}"
                    aria-label="Processed, version {{ $version->label() }}"
                    title="{{ $locked ? 'A rejected or deleted version cannot be switched.' : ($version->is_processed ? 'Switch off' : 'Switch on') }}"
                    @disabled($locked)
                    x-on:click="openWin('{{ $version->is_processed ? 'unprocess' : 'process' }}', {{ $version->id }})"
                    class="relative inline-flex h-4 w-7 shrink-0 items-center rounded-full transition focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40 {{ $version->is_processed ? 'bg-green-600' : 'bg-gray-300' }}"
                  >
                    <span class="inline-block h-3 w-3 rounded-full bg-white shadow transition {{ $version->is_processed ? 'translate-x-3.5' : 'translate-x-0.5' }}"></span>
                  </button>
                @endif
              </div>
            </td>
            <td class="px-2 py-1">
              <div class="flex items-center justify-center gap-1">
                <x-files.icon-action icon="view" label="View" x-on:click="openWin('view', {{ $version->id }})" />
                @unless($version->is_deleted)
                  <x-files.icon-action icon="edit" label="Edit" x-on:click="openWin('edit', {{ $version->id }})" />
                @endunless
                @unless($missing)
                  <x-files.icon-action icon="download" label="Download" :href="route('files.versions.download', ['file' => $file->id, 'version' => $version->id])" />
                @endunless
                <x-files.row-menu>
                  @unless($version->isFileFrozen() || $version->is_deleted)
                    <x-files.menu-item x-on:click="openWin('replace', {{ $version->id }})">Replace file</x-files.menu-item>
                  @endunless
                  @if($isCopy && $missing)
                    <x-files.menu-item x-on:click="openWin('attach', {{ $version->id }})">Attach file</x-files.menu-item>
                  @endif
                  <x-files.menu-item x-on:click="openWin('history', {{ $version->id }})">Change history</x-files.menu-item>
                  @if($isSuper)
                    @if($version->is_rejected)
                      <x-files.menu-item x-on:click="openWin('unreject', {{ $version->id }})">Undo rejection</x-files.menu-item>
                    @else
                      <x-files.menu-item x-on:click="openWin('reject', {{ $version->id }})">Reject</x-files.menu-item>
                    @endif
                  @endif
                  @if($version->is_deleted)
                    <x-files.menu-item x-on:click="openWin('restore', {{ $version->id }})">Restore</x-files.menu-item>
                  @elseif(! $version->is_first_recorded)
                    <x-files.menu-item tone="danger" x-on:click="openWin('delete', {{ $version->id }})">Mark as deleted</x-files.menu-item>
                  @endif
                </x-files.row-menu>
              </div>
            </td>
          </tr>
        @empty
          <tr class="bg-slate-100 hover:bg-slate-300 transition">
            <td class="px-2 py-1">
              <div class="break-all text-gray-700">
                {{ $file->original_name ?: $unknown }}
                @if($currentFileMissing)
                  <span class="ml-1 inline-block whitespace-nowrap rounded-sm bg-red-100 px-1 py-0.5 text-xs font-medium text-red-800">File missing</span>
                @endif
              </div>
            </td>
            <td class="px-2 py-1 italic text-gray-500 whitespace-nowrap">{{ $unknown }}</td>
            <td class="px-2 py-1 whitespace-nowrap">
              <span class="inline-flex items-center rounded-sm px-1 py-0.5 text-xs font-medium {{ $statusClasses[FileVersion::STATUS_PROCESSED] }}">{{ FileVersion::STATUS_PROCESSED }}</span>
            </td>
            <td class="px-2 py-1">
              <div class="flex items-center justify-center gap-1">
                <x-files.icon-action icon="view" label="View" x-on:click="openWin('view', 'dataset')" />
                <x-files.icon-action icon="edit" label="Edit" x-on:click="openWin('edit', 'dataset')" />
                @if($currentFileMissing)
                  <x-files.icon-action icon="attach" label="Attach file" x-on:click="openWin('attach', null)" />
                @else
                  <x-files.icon-action icon="download" label="Download" :href="route('files.download', $file)" />
                @endif
              </div>
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
