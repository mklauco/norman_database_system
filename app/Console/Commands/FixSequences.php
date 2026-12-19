<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixSequences extends Command
{
    protected $signature = 'db:fix-sequences';

    protected $description = 'Reset every PostgreSQL auto-increment sequence to the current MAX(id); for files only ids from 100001 up count, and the sequence never goes below 100000';

    /**
     * Tables whose ids below a fixed start were assigned by hand and never
     * advanced the sequence. Each entry maps a table name to the lowest value
     * its sequence may be set to: only ids above it are looked at, and with
     * no such id the sequence is set to the value itself.
     *
     * `files`: "Upload New File" (app/Http/Controllers/Backend/FileController.php
     * ::store()) takes the next number from 100001 up. Ids below that were
     * assigned by hand or by seeders (legacy ids, Ecotox 8000-8999, ARBG
     * 3000-3029, Literature 9000-9003, EMPODAT Suspect 10001-10021) and are
     * ignored, so that the sequence is never moved back into them.
     *
     * @var array<string, int>
     */
    private const SEQUENCE_FLOORS = [
        'files' => 100000,
    ];

    public function handle(): int
    {
        $tables = DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND column_name = 'id'
              AND column_default LIKE 'nextval%'
            ORDER BY table_name
        ");

        if (empty($tables)) {
            $this->info('No tables with auto-increment id columns found.');

            return self::SUCCESS;
        }

        $fixed = 0;

        foreach ($tables as $table) {
            $name = $table->table_name;

            if ($this->fixTable($name, self::SEQUENCE_FLOORS[$name] ?? null)) {
                $fixed++;
            }
        }

        $this->newLine();
        $this->info("Done. Fixed {$fixed} sequence(s).");

        return self::SUCCESS;
    }

    /**
     * Reset a table's sequence to its MAX(id). With a floor, only ids above
     * the floor are looked at and the sequence is set to at least the floor.
     *
     * @return bool true when the sequence was set, false when skipped (empty
     *              table without a floor, or no sequence)
     */
    private function fixTable(string $name, ?int $floor): bool
    {
        $maxId = $floor === null
            ? DB::selectOne("SELECT MAX(id) AS max_id FROM \"{$name}\"")->max_id
            : DB::selectOne("SELECT MAX(id) AS max_id FROM \"{$name}\" WHERE id > ?", [$floor])->max_id;

        if ($maxId === null && $floor === null) {
            $this->line("  {$name}: empty table, skipped");

            return false;
        }

        $sequence = $this->resolveSequence($name);

        if ($sequence === null) {
            return false;
        }

        $value = $maxId ?? $floor;

        DB::statement("SELECT setval('{$sequence}', {$value})");
        $this->info($floor === null
            ? "  {$name}: sequence reset to {$value}"
            : "  {$name}: ids up to {$floor} ignored, sequence reset to {$value}");

        return true;
    }

    /**
     * Resolve the sequence backing a table's `id` column, warning and
     * returning null when none is found.
     */
    private function resolveSequence(string $name): ?string
    {
        $sequence = DB::selectOne("SELECT pg_get_serial_sequence('{$name}', 'id') AS seq")->seq;

        if ($sequence === null) {
            $this->warn("  {$name}: no sequence found, skipped");

            return null;
        }

        return $sequence;
    }
}
