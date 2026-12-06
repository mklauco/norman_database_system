<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\PasswordExampleService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Refuses the example passwords shown to this session under password fields.
 */
class NotExamplePassword implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && app(PasswordExampleService::class)->wasShown($value)) {
            $fail('This is the example password shown on the page. Please make up your own.');
        }
    }
}
