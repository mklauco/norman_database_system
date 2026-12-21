<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Add version": a new version, or an older version that is not in the database.
 */
class StoreFileVersionRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'add';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $older = $this->boolean('is_older_version');
        $required = $older
            ? ['version_name']
            : ['version_name', 'sender_last_name', 'received_by', 'received_at'];

        return ['is_older_version' => ['nullable', 'boolean']]
            + $this->deliveryRules($required)
            + $this->uploadRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->uploadMessages() + [
            'version_name.required' => 'Type the version name.',
        ];
    }
}
