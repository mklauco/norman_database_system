<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Number display of the Ecotox pages (W6). Legacy uses two rules, and each page uses the rule legacy uses there:
 * - stored(): the stored value with all its digits, as legacy echoes it from MariaDB (effect values, record details,
 *   the Lowest PNEC list);
 * - legacyRound(): legacy round_sigfigs() (inc/functions.php:1936) where legacy rounds (Quality Target PNEC values,
 *   Lowest PNEC detail, CRED list, PNEC derivation).
 *
 * Both print plain decimals (never E notation), "." as decimal separator and a space as thousands separator;
 * 0 is "0", an empty value stays empty. csv() is stored() without the thousands separator, for exports.
 */
class EcotoxNumberFormat
{
    /**
     * The stored value with all its digits. A numeric string keeps its own digits (e.g. "2.80"); a float is printed
     * with the shortest representation that reads back as the same number. Non-numeric text is returned unchanged.
     */
    public static function stored(mixed $value): string
    {
        $text = self::plain($value);

        return $text === null ? self::text($value) : self::groupThousands($text);
    }

    /**
     * stored() for CSV files: no thousands separator, so spreadsheets read the value as a number.
     */
    public static function csv(mixed $value): string
    {
        return self::plain($value) ?? self::text($value);
    }

    /**
     * Legacy round_sigfigs(): the number of decimals depends on the magnitude (>= 100: none, >= 10: one,
     * >= 0.1: two, >= 0.01: three, then one more per decade down to 13 at 1e-12), trailing zeros removed.
     */
    public static function legacyRound(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '';
        }

        $number = (float) $value;
        $abs = abs($number);

        if ($abs >= 100) {
            $decimals = 0;
        } elseif ($abs >= 10) {
            $decimals = 1;
        } elseif ($abs >= 0.1) {
            $decimals = 2;
        } elseif ($abs >= 0.01) {
            $decimals = 3;
        } elseif ($abs >= 1e-12) {
            $decimals = (int) ceil(-log10($abs) - 1e-9) + 1;
            $decimals = min(13, max(4, $decimals));
        } else {
            return self::groupThousands(self::plain($number) ?? '0');
        }

        $text = number_format(round($number, $decimals), $decimals, '.', ' ');
        if ($decimals > 0) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * The value as a plain decimal without grouping, or null when it is empty or not numeric.
     */
    private static function plain(mixed $value): ?string
    {
        if (is_float($value)) {
            if (! is_finite($value)) {
                return null;
            }
            $repr = var_export($value, true);
        } elseif (is_int($value)) {
            $repr = (string) $value;
        } elseif (is_string($value) && trim($value) !== '' && is_numeric(trim($value))) {
            $repr = trim($value);
        } else {
            return null;
        }

        $negative = str_starts_with($repr, '-');
        $repr = ltrim($repr, '+-');

        if (stripos($repr, 'e') !== false) {
            [$mantissa, $exponent] = explode('e', strtolower($repr));
            [$int, $frac] = array_pad(explode('.', $mantissa), 2, '');
            $digits = $int.$frac;
            $point = strlen($int) + (int) $exponent;
            if ($point <= 0) {
                $repr = '0.'.str_repeat('0', -$point).$digits;
            } elseif ($point >= strlen($digits)) {
                $repr = $digits.str_repeat('0', $point - strlen($digits));
            } else {
                $repr = substr($digits, 0, $point).'.'.substr($digits, $point);
            }
            [$int, $frac] = array_pad(explode('.', $repr), 2, '');
            $frac = rtrim($frac, '0');
            $repr = $frac === '' ? $int : $int.'.'.$frac;
        } elseif (is_float($value)) {
            $repr = str_contains($repr, '.') ? rtrim(rtrim($repr, '0'), '.') : $repr;
        }

        [$int, $frac] = array_pad(explode('.', $repr, 2), 2, null);
        $int = ltrim($int, '0');
        $int = $int === '' ? '0' : $int;
        $repr = $frac === null ? $int : $int.'.'.$frac;

        $isZero = trim(str_replace('.', '', $repr), '0') === '';

        return ($negative && ! $isZero ? '-' : '').$repr;
    }

    private static function groupThousands(string $plain): string
    {
        $negative = str_starts_with($plain, '-');
        [$int, $frac] = array_pad(explode('.', ltrim($plain, '-'), 2), 2, null);
        $int = strrev(implode(' ', str_split(strrev($int), 3)));

        return ($negative ? '-' : '').$int.($frac === null ? '' : '.'.$frac);
    }

    private static function text(mixed $value): string
    {
        return $value === null || is_array($value) || is_object($value) ? '' : trim((string) $value);
    }
}
