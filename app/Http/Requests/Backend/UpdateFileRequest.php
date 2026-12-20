<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Enums\DctMatrix;
use App\Models\Backend\File;
use Illuminate\Validation\Rule;

/**
 * Edit page of a dataset. The file is not changed here: a different file is always a new version.
 *
 * The Dataset fields can be changed by admin and super_admin. The Administration fields (counts and ids of
 * the loaded records, internal note) only by super_admin: for anybody else they have no rules, so they are never in
 * the validated data. `list_type` and `matrice_dct` are set through `matrix`.
 */
class UpdateFileRequest extends DctFormRequest
{
    /**
     * @var list<string>
     */
    public const ADMINISTRATION_FIELDS = [
        'list_type',
        'matrice_dct',
        'number_of_records',
        'count_shown',
        'analysis_number',
        'source_number',
        'method_number',
        'main_id_from',
        'main_id_to',
        'source_id_from',
        'source_id_to',
        'method_id_from',
        'method_id_to',
        'note',
        'processing_notes',
    ];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = $this->datasetRules($this->dataset()) + [
            'is_deleted' => ['nullable', 'in:0,1'],
            'matrix' => ['nullable', Rule::in(['keep', ...array_keys(DctMatrix::options())])],
            'count_shown' => ['nullable', 'integer', 'min:0'],
        ];

        return $this->isSuperAdmin() ? $rules : array_diff_key($rules, array_flip(self::ADMINISTRATION_FIELDS));
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->isSuperAdmin() ? $this->idRangeChecks($this->dataset()) : [];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->datasetMessages() + [
            'matrix.in' => 'Choose a matrix from the list.',
        ];
    }

    private function isSuperAdmin(): bool
    {
        return $this->user()?->hasRole('super_admin') ?? false;
    }

    private function dataset(): ?File
    {
        $file = $this->route('file');

        return $file instanceof File ? $file : null;
    }
}
