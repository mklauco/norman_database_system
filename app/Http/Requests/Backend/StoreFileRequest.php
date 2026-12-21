<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Enums\DctMatrix;
use Illuminate\Validation\Rule;

/**
 * "Upload New File": the dataset, its first file and the delivery details.
 */
class StoreFileRequest extends DctFormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $dataset = $this->datasetRules() + [
            'matrix' => ['nullable', Rule::in(array_keys(DctMatrix::options()))],
        ];

        if (! $this->isSuperAdmin()) {
            $dataset = array_diff_key($dataset, array_flip(UpdateFileRequest::ADMINISTRATION_FIELDS));
        }

        return $dataset
            + $this->deliveryRules(['sender_last_name', 'received_by', 'received_at'])
            + $this->uploadRules();
    }

    private function isSuperAdmin(): bool
    {
        return $this->user()?->hasRole('super_admin') ?? false;
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->isSuperAdmin() ? $this->idRangeChecks() : [];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->datasetMessages() + $this->uploadMessages() + [
            'matrix.in' => 'Choose a matrix from the list.',
        ];
    }
}
