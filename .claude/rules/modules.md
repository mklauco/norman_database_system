---
paths:
  - "routes/web.php"
  - "app/Http/Controllers/**"
  - "app/Http/Requests/**"
  - "app/Jobs/**"
  - "resources/views/**"
---
How the search modules are built. For new modules and new pages; do not rebuild existing modules unless I order it. Best examples: Indoor (simple), Literature, Empodat (large data).

- Routes: one group per module, `Route::prefix('<module>')->middleware('module.access:<module>,<module>')`.
- Access: needs a `database_entities` row with that code and a role with the module's name. `is_public` opens the module to everyone; otherwise only that role, `admin` and `super_admin` get in.
- Header: every module page includes `<module>/header.blade.php` in the `header` slot, with Home, Search, Statistics, DCT Download, History of search.
- Search: `filter()` shows the form, `search()` shows the results. Routes `<module>.search.filter` and `<module>.search.search`; the results route has `->middleware('search.page')`.
- Validation: a `Search<Module>Request`. When it fails, the user returns to the filter page (`$redirectRoute`).
- Substances in the filter: the shared `@livewire('shared.substance-picker', ...)`, not a new one.
- Results: `displayOption` 1 = fast preview (`simplePaginate(200)`), otherwise full pagination (`paginate(200)`), both with `withQueryString()`.
- Every search is recorded in `QueryLog`. The export starts from that record, after `QueryLog::isExportableBy()`.
- Export: the start route has `->middleware('export.limit')`, the download route `->middleware('auth')`. Large exports: a job that extends `AbstractCsvExportJob`, which runs on the `exports` queue.
- Models: set `$table` explicitly.
- Look: reuse `table-standard`, `btn-submit`, `btn-clear`, `btn-download`, `form-text`, `form-select` from `resources/css/app.css`.
