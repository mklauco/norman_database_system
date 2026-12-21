<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Models\Backend\Manual;
use App\Services\Backend\ManualPages;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreManualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Manual::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => str_replace(["\r\n", "\r"], "\n", $this->input('content'))]);
        }

        if (is_string($this->input('route_names'))) {
            $decoded = json_decode($this->input('route_names'), true);
            $this->merge(['route_names' => is_array($decoded) ? array_values($decoded) : []]);
        }

        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:manuals,slug'],
            ...$this->commonRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may contain only lowercase letters, digits and hyphens.',
            'roles.required' => 'Choose at least one role.',
            'roles.min' => 'Choose at least one role.',
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function commonRules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:200000'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'in:'.implode(',', array_keys(Manual::ROLES))],
            'route_names' => ['nullable', 'array'],
            'route_names.*' => [
                'string',
                'distinct',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! app(ManualPages::class)->exists((string) $value)) {
                        $fail('This page no longer exists.');
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];
    }
}
