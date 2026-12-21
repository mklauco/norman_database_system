<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Undo rejection". Only a confirmation, nothing is sent.
 */
class UnrejectVersionRequest extends SuperAdminVersionActionRequest
{
    protected function windowKey(): string
    {
        return 'unreject';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
