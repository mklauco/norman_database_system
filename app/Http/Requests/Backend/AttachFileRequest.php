<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Models\Backend\File;
use App\Services\Backend\FileVersionService;

/**
 * Window "Attach file": fills the missing file of the first recorded version of an existing dataset.
 */
class AttachFileRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'attach';
    }

    /**
     * The window of a copy belongs to the first recorded version, the dataset row has none.
     */
    protected function windowVersionId(): ?int
    {
        $file = $this->route('file');

        return $file instanceof File ? FileVersionService::firstRecordedId($file->id) : null;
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
