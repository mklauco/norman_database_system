<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Restore". Only a confirmation, nothing is sent.
 */
class RestoreVersionRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'restore';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
