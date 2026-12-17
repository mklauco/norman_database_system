<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;

class UserLoginRetentionSearchRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'backend.user-login-retention.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $dateFrom = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'];

        if ($this->filled('date_to')) {
            $dateFrom[] = 'before_or_equal:date_to';
        }

        return [
            'user_id' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/', 'exists:users,id'],
            'date_from' => $dateFrom,
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'per_page' => ['nullable', 'in:10,25,50,100'],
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
            'date_from.date_format' => 'The from date must be in the format YYYY-MM-DD.',
            'date_to.date_format' => 'The to date must be in the format YYYY-MM-DD.',
            'date_from.before_or_equal' => 'The from date cannot be after the to date.',
            'date_from.after_or_equal' => 'The from date cannot be before 2000-01-01.',
            'date_to.after_or_equal' => 'The to date cannot be before 2000-01-01.',
            'per_page.in' => 'The per page value must be 10, 25, 50 or 100.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
        ];
    }
}
