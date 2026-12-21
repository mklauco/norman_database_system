<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Edit": delivery details for admin and super_admin, processing details for super_admin only.
 * A processing field sent by an admin has no rule and is therefore not in validated().
 * For a super_admin, processed by and processed on are required only when the version is switched on and the
 * stored value of that field is already filled, so a copy with empty values can still be saved.
 */
class UpdateFileVersionRequest extends VersionActionRequest
{
    protected function windowKey(): string
    {
        return 'edit';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $version = $this->currentVersion();
        $rules = $this->deliveryRules($version ? $this->requiredDeliveryFor($version) : [], $version);

        if ($this->user()?->hasRole('super_admin')) {
            $processed = $version !== null && $version->is_processed;

            $rules += [
                'processed_by' => $this->fieldRules('processed_by', ['integer', $this->userWithRole(['super_admin'])], $processed && $version->processed_by !== null, $version),
                'processed_at' => $this->fieldRules('processed_at', ['date_format:Y-m-d', $this->notInFuture()], $processed && $version->processed_at !== null, $version),
                'processing_notes' => $this->fieldRules('processing_notes', ['string', 'max:'.self::MAX_NOTES], false, $version),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version_name.required' => 'Type the version name.',
        ];
    }
}
