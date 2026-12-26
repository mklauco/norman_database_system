<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Adds list entries of the legacy database which are missing in list_classes
 * and list_sampling_techniques.
 *
 * An entry which already has the expected name is skipped, an id with another
 * name stops the run, so the seeder can be run repeatedly. No connection to the
 * legacy database is needed.
 *
 * Production:
 * docker exec nds-app php artisan db:seed --class='Database\Seeders\EmpodatLegacy\EmpodatMissingListEntriesSeeder' --force
 */
final class EmpodatMissingListEntriesSeeder extends Seeder
{
    /** table => [id => name] */
    private const ENTRIES = [
        'list_classes' => [
            11 => 'Malacostraca',
        ],
        'list_sampling_techniques' => [
            10 => 'Grab Sampling',
            11 => 'Sedimentation',
            12 => 'Manual Scoop / Hand Sampling',
            13 => 'Push / Manual Core Sampling',
            14 => 'Gravity Coring',
            15 => 'Freeze-Core Sampling',
        ],
    ];

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        DB::disableQueryLog();

        DB::transaction(function (): void {
            foreach (self::ENTRIES as $table => $entries) {
                $added = $this->addMissing($table, $entries);
                $this->resetSequence($table);

                $this->command->info("{$table}: {$added} rows added");
            }
        });
    }

    /**
     * @param  array<int, string>  $entries  id => name
     */
    private function addMissing(string $table, array $entries): int
    {
        $existing = DB::table($table)->whereIn('id', array_keys($entries))->pluck('name', 'id')->all();
        $now = now();
        $insert = [];

        foreach ($entries as $id => $name) {
            if (! array_key_exists($id, $existing)) {
                $insert[] = ['id' => $id, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
            } elseif ($existing[$id] !== $name) {
                throw new RuntimeException("{$table}: id {$id} is \"{$existing[$id]}\", expected \"{$name}\". Nothing was written.");
            }
        }

        if ($insert !== []) {
            DB::table($table)->insert($insert);
        }

        return count($insert);
    }

    private function resetSequence(string $table): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))");
    }
}
