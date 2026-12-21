<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEXT_ID = 100001;

    /**
     * New files uploaded through "Upload New File" get their id from 100001 up.
     * The table is locked against parallel inserts, so no id can be handed out
     * between the checks and the move. On an empty database the sequence has
     * never been used and is moved the same way.
     *
     * @throws RuntimeException when an id of 100001 or higher exists, or the sequence is already there
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE files IN SHARE ROW EXCLUSIVE MODE');

            $sequence = DB::selectOne("SELECT pg_get_serial_sequence('files', 'id') AS seq")->seq;

            if ($sequence === null) {
                throw new RuntimeException('The column files.id has no sequence. Nothing was changed.');
            }

            $maxId = DB::selectOne('SELECT MAX(id) AS max_id FROM files')->max_id;

            if ($maxId !== null && (int) $maxId >= self::NEXT_ID) {
                throw new RuntimeException(
                    "files.id {$maxId} already exists, which is ".self::NEXT_ID.' or higher. Nothing was changed.'
                );
            }

            $lastValue = (int) DB::selectOne("SELECT last_value FROM {$sequence}")->last_value;

            if ($lastValue >= self::NEXT_ID) {
                throw new RuntimeException(
                    "The sequence {$sequence} already stands at {$lastValue}, which is ".self::NEXT_ID.' or higher. Nothing was changed.'
                );
            }

            DB::select("SELECT setval('{$sequence}', ".(self::NEXT_ID - 1).', true)');
        });
    }

    /**
     * Nothing to undo: the sequence must never go back, or an id could be handed out twice.
     */
    public function down(): void
    {
        //
    }
};
