<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection in CSV/XLSX exports.
 *
 * Excel and LibreOffice evaluate a cell that starts with = + - @ tab or
 * carriage return as a formula. Text that a visitor or a registered user can
 * enter must pass through this class before it is written to an export.
 */
final class SpreadsheetCell
{
    private const TRIGGER_CHARACTERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Prefix a single quote to strings that a spreadsheet would read as a formula.
     * Plain numbers written as strings (-5, -0.3, +1.2e-3) stay unchanged.
     */
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (! in_array($value[0], self::TRIGGER_CHARACTERS, true)) {
            return $value;
        }

        if (is_numeric(trim($value))) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * Apply safe() to every value of a row, keeping the keys.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(static fn (mixed $value): mixed => self::safe($value), $row);
    }

    /**
     * Apply row() to every row.
     *
     * @param  iterable<array<array-key, mixed>>  $rows
     * @return list<array<array-key, mixed>>
     */
    public static function rows(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = self::row($row);
        }

        return $out;
    }
}
