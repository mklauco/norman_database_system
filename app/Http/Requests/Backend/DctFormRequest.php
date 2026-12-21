<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

use App\Models\Backend\File;
use App\Models\Backend\FileVersion;
use App\Models\User;
use App\Rules\DctUploadedFile;
use App\Services\Backend\FileVersionService;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Shared rules of the dataset and version forms (specification section 6).
 *
 * Limits of a field (length, format, range, role of a user) are skipped when the field still holds the stored
 * value, so that an old value never blocks saving.
 */
abstract class DctFormRequest extends FormRequest
{
    public const MAX_UPLOAD_KB = 102400;

    public const MAX_EMAIL_TEXT = 10000;

    public const MAX_NOTES = 2000;

    private const INT_MAX = 2147483647;

    private const BIGINT_MAX = '9223372036854775807';

    /**
     * Text fields with line breaks. Browsers send CRLF, the counter of the page and the length rules count LF.
     *
     * @var list<string>
     */
    private const LONG_TEXT_FIELDS = [
        'email_text',
        'change_notes',
        'processing_notes',
        'rejection_reason',
        'description',
        'note',
    ];

    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalised = [];

        foreach (self::LONG_TEXT_FIELDS as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $normalised[$field] = FileVersionService::normaliseLineBreaks($value);
            }
        }

        if ($normalised !== []) {
            $this->merge($normalised);
        }
    }

    /**
     * The upload fields: one DCT file and the confirmation of a file that already exists in another dataset.
     *
     * @return array<string, list<mixed>>
     */
    protected function uploadRules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'max:'.self::MAX_UPLOAD_KB, new DctUploadedFile],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function uploadMessages(): array
    {
        return [
            'file.required' => 'Choose the DCT file.',
            'file.file' => 'The DCT file could not be uploaded. Choose the file again.',
            'file.uploaded' => 'The DCT file could not be uploaded. It may be larger than the server allows. Choose the file again.',
            'file.max' => 'The DCT file may not be larger than 100 MB.',
        ];
    }

    /**
     * Delivery details of a version. $required lists the fields that must be filled, all others are optional.
     *
     * @param  list<string>  $required
     * @return array<string, list<mixed>>
     */
    protected function deliveryRules(array $required, ?FileVersion $current = null): array
    {
        $rules = [];

        foreach ([
            'version_name' => ['string', 'max:255'],
            'sender_first_name' => ['string', 'max:255'],
            'sender_last_name' => ['string', 'max:255'],
            'sender_organisation' => ['string', 'max:255'],
            'sender_email' => ['email', 'max:255'],
            'received_by' => ['integer', $this->userWithRole(['admin', 'super_admin'])],
            'received_at' => ['date_format:Y-m-d', $this->notInFuture()],
            'email_text' => ['string', 'max:'.self::MAX_EMAIL_TEXT],
            'change_notes' => ['string', 'max:'.self::MAX_NOTES],
        ] as $field => $limits) {
            $rules[$field] = $this->fieldRules($field, $limits, in_array($field, $required, true), $current);
        }

        return $rules;
    }

    /**
     * The delivery fields that are required, depending on how the version was created.
     *
     * @return list<string>
     */
    protected function requiredDeliveryFor(FileVersion $version): array
    {
        if ($version->isCopy()) {
            return [];
        }

        if ($version->is_older_version) {
            return ['version_name'];
        }

        $delivery = ['sender_last_name', 'received_by', 'received_at'];

        return $version->is_first_recorded ? $delivery : ['version_name', ...$delivery];
    }

    /**
     * Fields of the dataset itself, all optional.
     *
     * @return array<string, list<mixed>>
     */
    protected function datasetRules(?File $current = null): array
    {
        $count = ['integer', 'min:0', 'max:'.self::INT_MAX];
        $number = ['integer', 'min:0', 'max:'.self::BIGINT_MAX];

        $rules = [
            'name' => ['string', 'max:255'],
            'list_type' => ['string', 'max:255'],
            'description' => ['string', 'max:'.self::MAX_NOTES],
            'processing_notes' => ['string', 'max:'.self::MAX_NOTES],
            'note' => ['string', 'max:'.self::MAX_NOTES],
            'doi' => ['string', 'max:255', 'regex:/^10\.[0-9]{4,9}\/[^\s]+$/Du'],
            'number_of_records' => $count,
            'analysis_number' => $number,
            'source_number' => $number,
            'method_number' => $number,
            'main_id_from' => $number,
            'main_id_to' => $number,
            'source_id_from' => $number,
            'source_id_to' => $number,
            'method_id_from' => $number,
            'method_id_to' => $number,
            'matrice_dct' => $number,
        ];

        $fields = [];

        foreach ($rules as $field => $limits) {
            $fields[$field] = $this->fieldRules($field, $limits, false, $current);
        }

        return $fields + [
            'template_id' => ['nullable', 'integer', 'exists:templates,id'],
            'database_entity_id' => ['nullable', 'integer', 'exists:database_entities,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'uploaded_by' => ['nullable', 'integer', 'exists:users,id'],
            'is_protected' => ['nullable', 'in:0,1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function datasetMessages(): array
    {
        return [
            'doi.regex' => 'The DOI must start with 10., then 4 to 9 digits, a slash and text without spaces (for example 10.1234/abc.5).',
            'is_protected.in' => 'Choose Protected or Unprotected.',
            'is_deleted.in' => 'Choose Active or Deleted.',
        ];
    }

    /**
     * "From" must not be higher than "To", checked only when one of the two was changed.
     *
     * @return list<Closure(Validator): void>
     */
    protected function idRangeChecks(?File $current = null): array
    {
        return [function (Validator $validator) use ($current): void {
            foreach (['main_id', 'source_id', 'method_id'] as $prefix) {
                $from = $prefix.'_from';
                $to = $prefix.'_to';

                if ($validator->errors()->hasAny([$from, $to])) {
                    continue;
                }

                $fromValue = $this->input($from);
                $toValue = $this->input($to);

                if ($fromValue === null || $toValue === null || $fromValue === '' || $toValue === '') {
                    continue;
                }

                if ($current !== null && $this->isUnchanged($from, $current) && $this->isUnchanged($to, $current)) {
                    continue;
                }

                if ((int) $fromValue > (int) $toValue) {
                    $validator->errors()->add($to, 'The "From" ID must not be higher than the "To" ID.');
                }
            }
        }];
    }

    /**
     * @param  list<mixed>  $limits
     * @return list<mixed>
     */
    protected function fieldRules(string $field, array $limits, bool $required, ?Model $current): array
    {
        $base = $required ? ['required'] : ['nullable'];

        if ($current !== null && $this->isUnchanged($field, $current)) {
            return $base;
        }

        return ['bail', ...$base, ...$limits];
    }

    protected function isUnchanged(string $field, Model $current): bool
    {
        return FileVersionService::comparable($this->input($field)) === FileVersionService::comparable($current->getAttribute($field));
    }

    /**
     * @param  list<string>  $roles
     * @return Closure(string, mixed, Closure): void
     */
    protected function userWithRole(array $roles): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($roles): void {
            $id = filter_var($value, FILTER_VALIDATE_INT);

            if ($id === false || ! User::query()->whereKey($id)->role($roles)->exists()) {
                $fail('The selected :attribute is not valid.');
            }
        };
    }

    /**
     * @return Closure(string, mixed, Closure): void
     */
    protected function notInFuture(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $date = Carbon::createFromFormat('!Y-m-d', (string) $value, FileVersionService::TIMEZONE);

            if ($date === false || $date->greaterThan(FileVersionService::today())) {
                $fail('The :attribute must not be in the future.');
            }
        };
    }
}
