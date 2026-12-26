<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FOREIGN_KEYS = [
        'dtiel_id' => 'list_tissues',
        'dht_id' => 'list_habitat_types',
        'dspc_id' => 'list_species',
        'dcla_id' => 'list_classes',
    ];

    /**
     * Entries that only exist under these ids after the lists were renumbered:
     * list => [id, name].
     */
    private const RENUMBERED_ENTRIES = [
        'list_tissues' => [17, 'Mixed species leaves'],
        'list_habitat_types' => [4, 'Arable'],
        'list_species' => [2, 'Barn owl'],
    ];

    private const REQUIRED_SEEDERS = 'Run these seeders first: TissueListRenumberSeeder, HabitatTypeListRenumberSeeder, SpeciesListMergeSeeder, EmpodatMissingListEntriesSeeder.';

    public function up(): void
    {
        $this->assertDataCanBeLinked();

        Schema::table('empodat_matrix_biota', function (Blueprint $table): void {
            foreach (self::FOREIGN_KEYS as $column => $list) {
                $table->foreign($column)->references('id')->on($list)->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('empodat_matrix_biota', function (Blueprint $table): void {
            foreach (array_keys(self::FOREIGN_KEYS) as $column) {
                $table->dropForeign([$column]);
            }
        });
    }

    /**
     * A fresh database has no biota records and nothing to check.
     */
    private function assertDataCanBeLinked(): void
    {
        if (! DB::table('empodat_matrix_biota')->exists()) {
            return;
        }

        $problems = [];

        foreach (self::RENUMBERED_ENTRIES as $list => [$id, $name]) {
            if (DB::table($list)->where('id', $id)->value('name') !== $name) {
                $problems[] = "{$list} id {$id} is not '{$name}', so the list has not been renumbered.";
            }
        }

        foreach (self::FOREIGN_KEYS as $column => $list) {
            $count = DB::table('empodat_matrix_biota as biota')
                ->whereNotNull("biota.{$column}")
                ->where(function ($query) use ($column, $list): void {
                    $query->where("biota.{$column}", 0)
                        ->orWhereNotExists(function ($exists) use ($column, $list): void {
                            $exists->selectRaw('1')
                                ->from("{$list} as list")
                                ->whereColumn('list.id', "biota.{$column}");
                        });
                })
                ->count();

            if ($count > 0) {
                $problems[] = "empodat_matrix_biota.{$column}: {$count} records have a value that does not exist in {$list}.";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                'Foreign keys on empodat_matrix_biota were not added. '.implode(' ', $problems).' '.self::REQUIRED_SEEDERS
            );
        }
    }
};
