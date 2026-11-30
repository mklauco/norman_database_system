<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Search fields of the Lowest PNEC CSV export (`ecotox.lowestpnec.csv.export`): three plain-text fields and the data type.
 * Bad input goes back to the list with a message instead of a server error (W8).
 */
class LowestPnecSearchRequest extends FormRequest
{
    public const MESSAGE = 'Please check the search fields: SusDat ID, substance name and CAS number are plain text, the data type is experimental or predicted.';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'exp_pred' => ['nullable', 'in:1,2'],
            'sus_id' => ['nullable', 'string', 'max:255'],
            'substance_name' => ['nullable', 'string', 'max:255'],
            'cas_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(redirect()->route('ecotox.lowestpnec.index')->with('info', self::MESSAGE));
    }
}
