<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Backend\File;
use App\Services\Backend\RescanTargets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Counts the records of a dataset again in the table of its database (see RescanTargets).
 * Table and column names come only from RescanTargets, values are always bound.
 */
class FileRescanService
{
    private const INT_MAX = 2147483647;

    /**
     * @return array{success: bool, message: string}
     */
    public function rescan(File $file): array
    {
        $target = RescanTargets::find($file->databaseEntity?->code);

        if ($target === null) {
            return [
                'success' => false,
                'message' => 'This database has no table of records, so there is nothing to count.',
            ];
        }

        try {
            return $this->scan($file, $target);
        } catch (Throwable $exception) {
            report($exception);

            return [
                'success' => false,
                'message' => 'The records could not be counted. Nothing was changed. Try again or tell the administrator.',
            ];
        }
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function scan(File $file, RescanTargets $target): array
    {
        $where = 'file_id = ?';
        $bindings = [$file->id];

        $main = DB::selectOne(
            "select min(id) as first_id, max(id) as last_id, count(*) as total from {$target->table} where {$where}",
            $bindings,
        );
        $records = (int) $main->total;

        if ($records === 0) {
            return [
                'success' => false,
                'message' => 'No records of this dataset were found in '.$target->table.'. Nothing was changed.',
            ];
        }

        $records = min($records, self::INT_MAX);
        $changes = [
            'number_of_records' => $records,
            'analysis_number' => $records,
            'main_id_from' => $main->first_id,
            'main_id_to' => $main->last_id,
        ];

        $sources = null;
        $methods = null;

        if ($target->sourceBy === 'column') {
            $sources = $this->distinctStats($target->table, $target->sourceColumn, $where, $bindings);
        } elseif ($target->sourceBy === 'file') {
            $sources = $this->fileStats($target->sourceTable, $file->id);
        }

        if ($target->methodBy === 'column') {
            $methods = $this->distinctStats($target->table, $target->methodColumn, $where, $bindings);
        }

        foreach (['source' => $sources, 'method' => $methods] as $prefix => $stats) {
            if ($stats !== null) {
                $changes[$prefix.'_id_from'] = $stats['first'];
                $changes[$prefix.'_id_to'] = $stats['last'];
                $changes[$prefix.'_number'] = $stats['count'];
            }
        }

        $file->update($changes);

        $parts = [$this->number($records).' '.Str::plural('record', $records)];

        if ($sources !== null) {
            $parts[] = $this->number($sources['count']).' data '.Str::plural('source', $sources['count']);
        }

        if ($methods !== null) {
            $parts[] = $this->number($methods['count']).' analytical '.Str::plural('method', $methods['count']);
        }

        return [
            'success' => true,
            'message' => 'Rescanned '.$target->table.': '.implode(', ', $parts).'.',
        ];
    }

    /**
     * First id, last id and number of the distinct non-empty values of a column.
     *
     * @param  list<mixed>  $bindings
     * @return array{first: ?int, last: ?int, count: int}
     */
    private function distinctStats(string $table, string $column, string $where, array $bindings): array
    {
        $row = DB::selectOne(
            "select min(value) as first_id, max(value) as last_id, count(*) as total from (select distinct {$column} as value from {$table} where {$where} and {$column} is not null) as distinct_values",
            $bindings,
        );

        return ['first' => $row->first_id, 'last' => $row->last_id, 'count' => (int) $row->total];
    }

    /**
     * First id, last id and number of the rows of a source table that carry the id of the dataset.
     *
     * @return array{first: ?int, last: ?int, count: int}
     */
    private function fileStats(string $table, int $fileId): array
    {
        $row = DB::selectOne(
            "select min(id) as first_id, max(id) as last_id, count(*) as total from {$table} where file_id = ?",
            [$fileId],
        );

        return ['first' => $row->first_id, 'last' => $row->last_id, 'count' => (int) $row->total];
    }

    private function number(int $value): string
    {
        return number_format($value, 0, '.', ' ');
    }
}
