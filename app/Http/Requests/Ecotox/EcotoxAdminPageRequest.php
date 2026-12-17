<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use App\Http\Controllers\Ecotox\EcotoxLowestPnecAdminController;
use App\Http\Middleware\LimitSearchPage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * The `page` (and for the multiple list the `matrix` and the `q` all-rows switch) of the paginated Lowest PNEC admin lists. A page that is not a positive
 * whole number or lies beyond the browsable limit sends the user back to the first page with the error shown in the
 * red box, instead of a database offset of billions of rows.
 */
class EcotoxAdminPageRequest extends FormRequest
{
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
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
            'matrix' => ['nullable', 'integer', Rule::in(array_keys(EcotoxLowestPnecAdminController::MATRICES))],
            'q' => ['nullable', 'in:0,1'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            redirect()->to($this->fullUrlWithQuery(['page' => null, 'matrix' => null, 'q' => null]))->withErrors($validator)
        );
    }
}
