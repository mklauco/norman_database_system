# Scope
- A question gets an answer. Read-only investigation is allowed; edits are not.
- An order covers the named work only. Approval covers the last agreed plan only.
- Anything outside the plan (source, tool, server, wider check): stop, ask, give the reason.
- Other problems found: report in one sentence. Do not investigate or fix.
- Every agent brief contains: my order verbatim, allowed sources, "do nothing else".
- If you did something I did not order, say so in the first sentence.
- If approved sources cannot decide something, write "not decided". Do not guess.

# Stack
Laravel 12, PHP 8.4, PostgreSQL 16+, Livewire 3, Tailwind 4, Spatie/Permission, PHPUnit.

# Commands
- No Sail. Run `php`, `php artisan`, `composer`, `npm` directly.
- I run migrations and seeders myself. Never run them, in any form. Seeders run only when new data arrives.
- `migrate:fresh` is absolutely forbidden, on the dev database too.
- Before giving commands for files on production, read `.claude/ops-internal.md`.
- One test: `php artisan test --filter=testName`
- Format: `vendor/bin/pint --dirty`

# Conventions
- `declare(strict_types=1);`, FormRequests, Services in `app/Services/`, Actions in `app/Actions/`.
- Files, relative paths only:
  - Uploaded dataset files: `Storage::disk('public')`.
  - Exports: never on the public disk. Default (private) disk, under `exports/<module>`.
  - DCT templates: only through `TemplateVersionService`, which keeps new files private.

# Formatting
- Decimal ".", thousands " " (space). ID columns use `font-mono`.

# Load on my MacBook
- Parallel agents are welcome, no need to ask. What they run must not block the CPUs.
- Ask before heavy work: more than one CPU-heavy process or thread at a time, a full scan of a large table,
  a job over 2 minutes, or copying more than 100 MB. Say what runs and for how long.
- Allowed without asking: one CPU-heavy process at a time with `nice -n 19`; one small query
  at a time with `max_parallel_workers_per_gather=0`.
- These limits apply to all agents together.
