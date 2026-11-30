<div x-data="{
    show: false,
    loading: false,
    error: false,
    title: '',
    rows: [],
    urls: {
      pnec: @js(route('ecotox.quality.record.pnec', ['normanPnecId' => '__ID__'])),
      biotest: @js(route('ecotox.quality.record.biotest', ['ecotoxId' => '__ID__'])),
    },
    close() { this.show = false; },
    async open(type, id) {
      const template = this.urls[type];
      if (!template) { return; }
      this.show = true;
      this.loading = true;
      this.error = false;
      this.title = '';
      this.rows = [];
      try {
        const response = await fetch(template.replace('__ID__', encodeURIComponent(id)), { headers: { 'Accept': 'application/json' } });
        if (!response.ok) { throw new Error('not found'); }
        const data = await response.json();
        this.title = data.title;
        this.rows = data.rows;
      } catch (e) {
        this.error = true;
      } finally {
        this.loading = false;
      }
    },
  }"
  x-on:quality-record.window="open($event.detail.type, $event.detail.id)"
  x-on:keydown.escape.window="close()">
  <div x-show="show" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4 print:hidden"
    x-on:click.self="close()">
    <div class="max-h-[90vh] w-full max-w-5xl overflow-auto rounded-lg bg-white p-6 shadow-xl">
      <div class="mb-4 flex items-center justify-between gap-4">
        <h2 class="text-lg font-semibold text-gray-900" x-text="title"></h2>
        <button type="button" class="text-2xl leading-none text-gray-500 hover:text-gray-800" aria-label="Close"
          x-on:click="close()">&times;</button>
      </div>
      <p x-show="loading" class="text-sm text-gray-600">Loading...</p>
      <p x-show="error" x-cloak class="text-sm text-red-700">Record not found.</p>
      <table x-show="!loading && !error" class="table-standard w-full text-sm">
        <thead>
          <tr class="bg-gray-600 text-white">
            <th>Parameter</th>
            <th>Original database entry</th>
            <th>Group</th>
            <th>Final database entry</th>
          </tr>
        </thead>
        <tbody>
          <template x-for="(row, index) in rows" :key="index">
            <tr class="odd:bg-gray-100">
              <td class="p-1 font-medium" x-bind:title="row.description" x-text="row.parameter"></td>
              <td class="p-1 break-words">
                <template x-if="row.original_url"><a :href="row.original_url" target="_blank" class="link-lime-text" x-text="row.original"></a></template>
                <template x-if="!row.original_url"><span x-text="row.original"></span></template>
              </td>
              <td class="p-1" x-text="row.group"></td>
              <td class="p-1 break-words">
                <template x-if="row.final_url"><a :href="row.final_url" target="_blank" class="link-lime-text" x-text="row.final"></a></template>
                <template x-if="!row.final_url"><span x-text="row.final"></span></template>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>
</div>
