<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Models\Backend\FileVersion;
use App\Services\Backend\FileVersionService;
use Illuminate\Contracts\Validation\Validator;

/**
 * A form in a window of the versions table. On failure the user returns to the dataset page, the window
 * reopens (session version_window) and the messages are in the error bag "version".
 */
abstract class VersionActionRequest extends DctFormRequest
{
    protected $errorBag = 'version';

    /**
     * Window key, see the versions table of the dataset page.
     */
    abstract protected function windowKey(): string;

    protected function getRedirectUrl(): string
    {
        return FileVersionService::returnUrl($this->route('file'), $this->input('return_to'));
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->session()->flash('version_window', [
            'key' => $this->windowKey(),
            'version_id' => $this->windowVersionId(),
        ]);

        parent::failedValidation($validator);
    }

    /**
     * The version the window belongs to, so that the window reopens for the same version.
     */
    protected function windowVersionId(): ?int
    {
        return $this->currentVersion()?->id;
    }

    protected function currentVersion(): ?FileVersion
    {
        $version = $this->route('version');

        return $version instanceof FileVersion ? $version : null;
    }
}
