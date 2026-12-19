<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Models\Backend\File;

/**
 * Edit page of a dataset. The file is not changed here: a different file is always a new version.
 */
class UpdateFileRequest extends DctFormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->datasetRules($this->dataset()) + ['is_deleted' => ['nullable', 'in:0,1']];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->idRangeChecks($this->dataset());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->datasetMessages();
    }

    private function dataset(): ?File
    {
        $file = $this->route('file');

        return $file instanceof File ? $file : null;
    }
}
