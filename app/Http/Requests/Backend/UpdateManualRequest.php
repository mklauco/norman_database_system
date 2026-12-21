<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

class UpdateManualRequest extends StoreManualRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('manual')) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            ...$this->commonRules(),
        ];
    }
}
