<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Replace file": the version takes a new file, the old one stays on the disk.
 */
class ReplaceVersionFileRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'replace';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->uploadRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->uploadMessages();
    }
}
