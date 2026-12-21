<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Processed, switch on".
 */
class ProcessVersionRequest extends SuperAdminVersionActionRequest
{
    protected function windowKey(): string
    {
        return 'process';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'processed_by' => ['bail', 'required', 'integer', $this->userWithRole(['super_admin'])],
            'processed_at' => ['bail', 'required', 'date_format:Y-m-d', $this->notInFuture()],
            'processing_notes' => $this->fieldRules('processing_notes', ['string', 'max:'.self::MAX_NOTES], false, $this->currentVersion()),
        ];
    }
}
