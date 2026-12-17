<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;

class ExportDownloadIndexRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the unfiltered list.
     */
    protected $redirectRoute = 'export_downloads.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/', 'exists:users,id'],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.regex' => 'The user must be a valid id.',
            'user_id.exists' => 'The selected user does not exist.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
        ];
    }
}
