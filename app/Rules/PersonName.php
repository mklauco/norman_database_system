<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Accepts human names only: Unicode letters and combining marks, separated by
 * spaces, apostrophes or hyphens; a part may end with a dot ("J. R."). Rejects
 * digits, domains, URLs, markup and the symbols registration spam bots stuff
 * into name fields. Also rejects the same character repeated more than
 * MAX_REPEAT times in a row. Any alphabet is accepted. MAX_LENGTH is enforced
 * by ProfileUpdateRequest::personNameRules().
 */
class PersonName implements ValidationRule
{
    public const MAX_LENGTH = 32;

    public const MAX_REPEAT = 4;

    private const PATTERN = "/^\p{L}[\p{L}\p{M}]*\.?(?:[ '’\-]\p{L}[\p{L}\p{M}]*\.?)*$/u";

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            $fail('The :attribute may only contain letters, spaces, apostrophes, hyphens and dots.');

            return;
        }

        if (preg_match('/(.)\1{'.self::MAX_REPEAT.',}/su', $value) === 1) {
            $fail('The :attribute may not repeat the same character more than '.self::MAX_REPEAT.' times in a row.');
        }
    }
}
