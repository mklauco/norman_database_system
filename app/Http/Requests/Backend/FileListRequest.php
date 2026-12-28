<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters, sorting and paging of the admin Files list, its AJAX data feed and its CSV/Markdown exports.
 */
class FileListRequest extends FormRequest
{
    public const VERSION_FILTER_NEW_NOT_PROCESSED = 'new_not_processed';

    public const SORT_COLUMNS = [
        'id', 'name', 'original_name', 'file_size', 'uploaded_at', 'created_at', 'updated_at',
        'doi', 'project', 'database', 'main_id_from', 'main_id_to', 'number_of_records',
        'is_protected', 'is_deleted', 'uploaded_by',
    ];

    /**
     * On failure the user is sent back to the (unfiltered) list.
     */
    protected $redirectRoute = 'files.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'database_entity_id' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/', 'exists:database_entities,id'],
            'project_id' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/', 'exists:projects,id'],
            'version_filter' => ['nullable', Rule::in([self::VERSION_FILTER_NEW_NOT_PROCESSED])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'per_page.max' => 'The per page value cannot be greater than 100.',
            'page.max' => 'The page cannot be greater than '.LimitSearchPage::DEFAULT_MAX_PAGE.'.',
            'sort.in' => 'The selected sort column is not valid.',
            'direction.in' => 'The direction must be asc or desc.',
            'database_entity_id.regex' => 'The database entity must be a valid id.',
            'database_entity_id.exists' => 'The selected database entity does not exist.',
            'project_id.regex' => 'The project must be a valid id.',
            'project_id.exists' => 'The selected project does not exist.',
            'version_filter.in' => 'The selected version filter is not valid.',
        ];
    }
}
