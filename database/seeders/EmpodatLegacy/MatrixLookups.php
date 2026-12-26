<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Value conversions of the matrix columns whose legacy value differs from what
 * PG stores. Used by the matrix import Steps and by the backfill.
 */
final class MatrixLookups
{
    /** Legacy dpms_id => packing material text. */
    private const PACKING_MATERIALS = [
        2 => 'Aluminum foil',
        3 => 'Glass bottles',
    ];

    /** @var array<string, array<string, int>> list table => lowercased name => id */
    private static array $lists = [];

    public static function seaRegionId(mixed $name): ?int
    {
        return self::listId('list_sea_regions', $name);
    }

    public static function oceanCategoryId(mixed $name): ?int
    {
        return self::listId('list_ocean_categories', $name);
    }

    public static function packingMaterial(mixed $dpmsId): ?string
    {
        if ($dpmsId === null || (int) $dpmsId === 0) {
            return null;
        }

        return self::PACKING_MATERIALS[(int) $dpmsId]
            ?? throw new RuntimeException('Unknown legacy dpms_id "'.$dpmsId.'": no packing material is defined for it.');
    }

    public static function textOrNull(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function listId(string $table, mixed $name): ?int
    {
        $text = trim((string) ($name ?? ''));
        if ($text === '') {
            return null;
        }

        if (! isset(self::$lists[$table])) {
            foreach (DB::connection()->table($table)->get(['id', 'name']) as $row) {
                self::$lists[$table][mb_strtolower(trim((string) $row->name))] = (int) $row->id;
            }
        }

        return self::$lists[$table][mb_strtolower($text)]
            ?? throw new RuntimeException('Name "'.$text.'" is not in the list '.$table.'.');
    }
}
