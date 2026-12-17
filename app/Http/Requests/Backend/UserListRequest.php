<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters, sorting and paging of the admin Users list and its AJAX data feed.
 */
class UserListRequest extends FormRequest
{
    public const SORT_COLUMNS = [
        'id', 'first_name', 'last_name', 'email', 'created_at', 'updated_at',
        'roles', 'number_of_api_tokens', 'number_of_logins', 'status',
    ];

    /**
     * On failure the user is sent back to the users list.
     */
    protected $redirectRoute = 'users.index';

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
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'role' => ['nullable', 'string', 'max:100', 'exists:roles,name'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'per_page.max' => 'The per page value cannot be greater than 100.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
            'sort.in' => 'The selected sort column is not valid.',
            'direction.in' => 'The direction must be asc or desc.',
            'role.exists' => 'The selected role does not exist.',
        ];
    }
}
