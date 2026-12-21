{{-- $manual, $allPages, $isCreate, $cancelUrl --}}
@php
  $selectedPages = old('route_names', $manual->route_names ?? []);
  if (is_string($selectedPages)) {
    $selectedPages = json_decode($selectedPages, true);
  }
  $selectedPages = is_array($selectedPages) ? $selectedPages : [];
  $pageOptions = [];
  foreach ($allPages as $page) {
    $pageOptions[$page['name']] = $page['uri'].'  ('.$page['name'].')';
  }
  $selectedRoles = old('roles', $manual->roles ?? []);
  $isActive = old('is_active', $manual->is_active ?? true);
@endphp

@if ($errors->any())
  <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-sm" role="alert">
    <ul class="list-disc pl-5">
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif

<div class="bg-white shadow-xs sm:rounded-lg p-6 space-y-4"
  x-data="{
    title: @js(old('title', $manual->title ?? '')),
    slug: @js(old('slug', $manual->slug ?? '')),
    slugEdited: {{ $isCreate && old('slug') ? 'true' : 'false' }},
    makeSlug(value) { return value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 150); },
    updateSlug() { if (! this.slugEdited) { this.slug = this.makeSlug(this.title); } }
  }">
  <h3 class="text-lg font-semibold text-gray-800">Basic information</h3>

  <div>
    <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Title</label>
    <input type="text" name="title" id="title" x-model="title" x-on:input="updateSlug()" required maxlength="255"
      class="block w-full rounded-md border-gray-300 shadow-xs focus:border-slate-500 focus:ring-slate-500 sm:text-sm @error('title') border-red-500 @enderror">
    @error('title') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
  </div>

  <div>
    <label for="slug" class="block text-sm font-medium text-gray-700 mb-1">Slug</label>
    @if ($isCreate)
      <input type="text" name="slug" id="slug" x-model="slug" x-on:input="slugEdited = true" required maxlength="150"
        class="block w-full rounded-md border-gray-300 shadow-xs font-mono focus:border-slate-500 focus:ring-slate-500 sm:text-sm @error('slug') border-red-500 @enderror">
      <p class="mt-1 text-xs text-gray-500">Address: <span class="font-mono">/backend/manuals/<span x-text="slug"></span></span></p>
      @error('slug') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    @else
      <p class="text-sm text-gray-700">Address: <span class="font-mono">/backend/manuals/{{ $manual->slug }}</span></p>
    @endif
  </div>

  <div>
    <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
    <input type="text" name="description" id="description" value="{{ old('description', $manual->description) }}" maxlength="500"
      class="block w-full rounded-md border-gray-300 shadow-xs focus:border-slate-500 focus:ring-slate-500 sm:text-sm @error('description') border-red-500 @enderror">
    @error('description') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
  </div>

  <div>
    <span class="block text-sm font-medium text-gray-700 mb-1">Visible for</span>
    <div class="flex flex-wrap gap-6">
      @foreach (\App\Models\Backend\Manual::ROLES as $role => $label)
        <label class="inline-flex items-center gap-2 text-sm">
          <input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $selectedRoles, true)) class="rounded-sm border-gray-300 text-lime-600 focus:ring-lime-500">
          {{ $label }}
        </label>
      @endforeach
    </div>
    @error('roles') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
  </div>

  <label class="inline-flex items-center gap-2 text-sm">
    <input type="checkbox" name="is_active" value="1" @checked($isActive) class="rounded-sm border-gray-300 text-lime-600 focus:ring-lime-500">
    Active
  </label>
</div>

<div class="bg-white shadow-xs sm:rounded-lg p-6 space-y-3">
  <h3 class="text-lg font-semibold text-gray-800">Pages this manual is about</h3>
  <p class="text-sm text-gray-600">Each chosen page shows a link to this manual.</p>

  <x-multiselect name="route_names" :options="$pageOptions" :selected="$selectedPages" placeholder="Type part of the address, e.g. files" label="Pages this manual is about" />
  @error('route_names') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
  @foreach ($errors->get('route_names.*') as $messages)
    @foreach ($messages as $message)
      <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @endforeach
  @endforeach
</div>

<div class="bg-white shadow-xs sm:rounded-lg p-6 space-y-3"
  x-data="{
    tab: 'write',
    content: @js(old('content', $manual->content ?? '')),
    html: '',
    loading: false,
    async showPreview() {
      this.tab = 'preview';
      this.loading = true;
      try {
        const response = await fetch(@js(route('manuals.preview')), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
          body: JSON.stringify({ content: this.content }),
        });
        this.html = response.ok ? (await response.json()).html : '<p>The preview could not be created.</p>';
      } catch (e) {
        this.html = '<p>The preview could not be created.</p>';
      }
      this.loading = false;
    }
  }">
  <h3 class="text-lg font-semibold text-gray-800">Content</h3>
  <div class="flex gap-4 border-b border-gray-200">
    <button type="button" class="px-3 py-2 text-sm cursor-pointer" :class="tab === 'write' ? 'border-b-2 border-lime-600 font-semibold text-gray-900' : 'text-gray-600'" x-on:click="tab = 'write'">Write</button>
    <button type="button" class="px-3 py-2 text-sm cursor-pointer" :class="tab === 'preview' ? 'border-b-2 border-lime-600 font-semibold text-gray-900' : 'text-gray-600'" x-on:click="showPreview()">Preview</button>
  </div>
  <div x-show="tab === 'write'">
    <textarea name="content" id="content" rows="28" x-model="content" required
      class="block w-full rounded-md border-gray-300 shadow-xs font-mono text-sm focus:border-slate-500 focus:ring-slate-500 @error('content') border-red-500 @enderror"></textarea>
    <p class="mt-1 text-xs text-gray-500">Markdown. Bare web addresses become links; tables are supported.</p>
    @error('content') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
  </div>
  <div x-show="tab === 'preview'" x-cloak>
    <p x-show="loading" class="text-sm text-gray-500">Loading preview...</p>
    <x-manual-article x-show="! loading" x-html="html" class="border border-gray-200 rounded-md p-4" />
  </div>
</div>

<div class="flex justify-end gap-3">
  <a href="{{ $cancelUrl }}" class="btn-clear">Cancel</a>
  <button type="submit" class="btn-submit cursor-pointer">Save manual</button>
</div>
