<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Mark as deleted". Only a confirmation, nothing is sent.
 */
class DeleteVersionRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'delete';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
