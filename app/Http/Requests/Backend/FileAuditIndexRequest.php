<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;

class FileAuditIndexRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the unfiltered audit log.
     */
    protected $redirectRoute = 'files.audits.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * user_id 0 selects changes made by seeders and commands.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'regex:/^(0|[1-9][0-9]{0,9})$/'],
            'file_id' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/'],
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
            'file_id.regex' => 'The file id must be a positive whole number.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
        ];
    }
}
