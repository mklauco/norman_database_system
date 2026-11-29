<?php

declare(strict_types=1);

namespace App\Support;

class EcotoxNumberFormat
{
    /**
     * Legacy rounding of effect values: number of decimals depends on magnitude, trailing zeros removed,
     * thousands separated by a space.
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
            $text = rtrim(rtrim(sprintf('%.20F', $number), '0'), '.');

            return $text === '' || $text === '-' ? '0' : $text;
        }

        $text = number_format(round($number, $decimals), $decimals, '.', ' ');
        if ($decimals > 0) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }
}
