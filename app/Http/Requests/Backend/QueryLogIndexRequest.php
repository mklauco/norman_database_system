<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use App\Models\DatabaseEntity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QueryLogIndexRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the unfiltered query log.
     */
    protected $redirectRoute = 'querylog.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $codes = DatabaseEntity::query()
            ->where('show_in_dashboard', true)
            ->pluck('code')
            ->filter()
            ->map(fn (mixed $code): string => (string) $code)
            ->all();

        return [
            'module' => ['nullable', 'string', Rule::in($codes)],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'module.in' => 'The selected module is not valid.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
        ];
    }
}
