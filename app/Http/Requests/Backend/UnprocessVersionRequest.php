<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Processed, switch off". Only a confirmation, nothing is sent.
 */
class UnprocessVersionRequest extends SuperAdminVersionActionRequest
{
    protected function windowKey(): string
    {
        return 'unprocess';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
