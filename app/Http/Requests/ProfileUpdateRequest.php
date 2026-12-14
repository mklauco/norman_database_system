<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\PersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Username rules shared by the profile and admin user forms. A stored legacy value is accepted unchanged.
     *
     * @return array<int, \Closure|\Illuminate\Validation\Rules\Unique|string>
     */
    public static function usernameRules(?User $user = null): array
    {
        $message = 'The username may contain only letters, digits and underscores (max 32).';

        return [
            'nullable',
            'string',
            function (string $attribute, mixed $value, \Closure $fail) use ($user, $message): void {
                if ($user !== null && $user->username !== null && $value === $user->username) {
                    return;
                }
                if (! is_string($value) || ! preg_match('/^[A-Za-z0-9_]+$/', $value) || strlen($value) > 32) {
                    $fail($message);
                }
            },
            Rule::unique(User::class, 'username')->ignore($user?->id),
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100', new PersonName],
            'last_name' => ['required', 'string', 'max:100', new PersonName],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'indisposable', Rule::unique(User::class)->ignore($this->user()->id)],
            'username' => self::usernameRules($this->user()),
            'salutation' => ['nullable', 'string', 'max:10'],
            'organisation_id' => ['nullable', 'integer', 'exists:list_data_source_organisations,id'],
            'country_id' => ['nullable', 'integer', 'exists:list_countries,id'],
        ];
    }
}
