<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Reject": the reason is required.
 */
class RejectVersionRequest extends SuperAdminVersionActionRequest
{
    protected function windowKey(): string
    {
        return 'reject';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['bail', 'required', 'string', 'max:'.self::MAX_NOTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason.required' => 'Write the reason why the version will not be used.',
        ];
    }
}
