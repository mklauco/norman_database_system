<?php

declare(strict_types=1);

namespace App\Livewire\Ecotox;

use App\Models\Ecotox\EcotoxFile;
use App\Models\User;
use App\Services\Ecotox\PnecDerivationFormService;
use App\Services\Ecotox\PnecDerivationWriteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The derivation form of the PNEC derivation tool (legacy modal of ajaxPnecDerivation.php case 9 with its dependent
 * fields, the dossier upload and the "Save" / "Cancel" buttons). Renders content only; the parent page owns the overlay
 * and listens for `pnec-derivation-closed` with the argument `status` ('saved', 'cancelled' or 'duplicate-cancelled').
 *
 * @phpstan-import-type FormField from PnecDerivationFormService
 */
class PnecDerivationForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $derId = 0;

    #[Locked]
    public int $substanceId = 0;

    #[Locked]
    public string $substanceName = '';

    /**
     * @var list<FormField>
     */
    #[Locked]
    public array $fields = [];

    /**
     * Option lists that replace the list of the field definition after a dependent change (name => options).
     *
     * @var array<string, list<string>>
     */
    #[Locked]
    public array $optionOverrides = [];

    /**
     * @var array<string, string> field name => value
     */
    public array $values = [];

    public $dossierUpload = null;

    public bool $showFiles = false;

    public bool $duplicate = false;

    private ?PnecDerivationFormService $formInstance = null;

    private ?PnecDerivationWriteService $writeInstance = null;

    public function mount(int $derId): void
    {
        $user = $this->guard();

        $derivation = DB::table('ecotox_derivation')
            ->whereNull('deleted_at')
            ->where('der_id', $derId)
            ->where('der_editor', $user->id)
            ->where(fn ($query) => $query->whereNull('norman_pnec_id')->orWhere('norman_pnec_id', ''))
            ->first(['der_id', 'substance_id']);
        abort_if($derivation === null || $derivation->substance_id === null, 404);

        $this->derId = $derId;
        $this->substanceId = (int) $derivation->substance_id;
        $this->substanceName = (string) DB::table('susdat_substances')->where('id', $this->substanceId)->value('name');
        $this->fields = $this->form()->fields($derId, $user);

        foreach ($this->fields as $field) {
            $this->values[$field['name']] = (string) ($field['value'] ?? '');
        }
        $this->values['justification_other'] = '';
    }

    public function updatedValues(mixed $value, string $key): void
    {
        $this->guard();
        $value = (string) $value;

        if ($key === 'institution') {
            $this->values['country_or_region'] = $this->form()->countryFor($value);
            $this->refreshPnecTypes();
        } elseif ($key === 'matrix_habitat') {
            $this->refreshPnecTypes();
        } elseif ($key === 'pnec_type') {
            $this->refreshAssessmentFactors();
            $this->applySsdRule($value);
        } elseif ($key === 'AF') {
            $concentration = '';
            foreach ($this->fields as $field) {
                if ($field['name'] === 'concentration_value') {
                    $concentration = (string) ($field['value'] ?? '');
                }
            }
            $this->values['value'] = $this->form()->pnecValue($concentration, $value);
        }
    }

    public function updatedDossierUpload(): void
    {
        $user = $this->guard();
        $this->resetErrorBag('dossierUpload');

        try {
            $legacyId = $this->form()->storeDossier($this->dossierUpload, $this->substanceId, $user);
            $this->values['dossier_available'] = (string) $legacyId;
            $this->showFiles = false;
        } catch (ValidationException $exception) {
            $this->addError('dossierUpload', (string) collect($exception->errors())->flatten()->first());
        }

        $this->dossierUpload = null;
    }

    public function toggleFiles(): void
    {
        $this->guard();
        $this->showFiles = ! $this->showFiles;
    }

    public function selectFile(int $legacyFileId): void
    {
        $this->guard();
        $ids = array_column($this->form()->dossierFiles($this->substanceId), 'legacy_file_id');

        if (in_array($legacyFileId, $ids, true)) {
            $this->values['dossier_available'] = (string) $legacyFileId;
            $this->showFiles = false;
        }
    }

    public function save(): void
    {
        $user = $this->guard();
        $this->resetErrorBag();
        $this->duplicate = false;

        try {
            $result = $this->write()->save($user, $this->derId, $this->serverValues());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $name => $messages) {
                $this->addError('values.'.$name, (string) $messages[0]);
            }

            return;
        }

        if ($result === PnecDerivationWriteService::DUPLICATE) {
            $this->duplicate = true;

            return;
        }

        $this->dispatch('pnec-derivation-closed', status: 'saved');
    }

    public function cancel(): void
    {
        $user = $this->guard();
        $this->write()->cancel($user, $this->derId);
        $this->dispatch('pnec-derivation-closed', status: 'cancelled');
    }

    public function anotherCombination(): void
    {
        $user = $this->guard();
        $this->write()->cancel($user, $this->derId);
        $this->dispatch('pnec-derivation-closed', status: 'duplicate-cancelled');
    }

    public function lowestPnec(): void
    {
        $user = $this->guard();
        $this->write()->cancel($user, $this->derId);
        $this->redirect(route('ecotox.quality.search.search', ['substances' => [$this->substanceId]]));
    }

    public function render(): View
    {
        $this->guard();

        $groups = [];
        foreach ($this->fields as $field) {
            $field['options'] = $this->optionOverrides[$field['name']] ?? $field['options'];
            $groups[$field['group']][] = $field;
        }

        $files = $this->showFiles ? $this->form()->dossierFiles($this->substanceId) : [];
        $dossierName = null;
        $dossierUrl = null;
        $dossierId = (int) ($this->values['dossier_available'] ?? 0);
        if ($dossierId > 0) {
            foreach ($this->form()->dossierFiles($this->substanceId) as $file) {
                if ($file['legacy_file_id'] === $dossierId) {
                    $dossierName = $file['name'];
                    $dossierUrl = route('ecotox.file.download', ['source' => EcotoxFile::SOURCE_DOSSIER, 'fileId' => $dossierId]);
                }
            }
        }

        return view('livewire.ecotox.pnec-derivation-form', [
            'groups' => $groups,
            'files' => $files,
            'dossierName' => $dossierName,
            'dossierUrl' => $dossierUrl,
        ]);
    }

    /**
     * The values to save, checked on the server (legacy trusts every posted field): fields that are not editable are
     * rebuilt from the field definitions and the legacy dependent rules (country from the institution, PNEC value from
     * the key study's effect value and the AF, the SSD overrides); a dropdown value must be one of its current options.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    private function serverValues(): array
    {
        $values = $this->values;
        $ssd = $this->form()->ssdOverrides((string) ($values['pnec_type'] ?? ''));
        $errors = [];

        foreach ($this->fields as $field) {
            $name = $field['name'];

            if ($field['kind'] === 'input') {
                $options = $this->optionOverrides[$name] ?? $field['options'];
                if ($options !== null && $options !== [] && ! in_array((string) ($values[$name] ?? ''), $options, true)) {
                    $errors[$name] = 'Choose a value from the list.';
                }

                continue;
            }

            if ($field['kind'] === 'dossier') {
                continue;
            }

            $values[$name] = (string) ($field['value'] ?? '');
            if (array_key_exists($name, $ssd)) {
                $values[$name] = $ssd[$name];
            }
        }

        $concentration = '';
        foreach ($this->fields as $field) {
            if ($field['name'] === 'concentration_value') {
                $concentration = (string) ($field['value'] ?? '');
            }
        }
        $values['country_or_region'] = $this->form()->countryFor((string) ($values['institution'] ?? ''));
        $values['value'] = $this->form()->pnecValue($concentration, (string) ($values['AF'] ?? ''));

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    private function refreshPnecTypes(): void
    {
        $this->optionOverrides['pnec_type'] = $this->form()->pnecTypesFor(
            $this->values['institution'] ?? '',
            $this->values['matrix_habitat'] ?? '',
        );
        $this->values['pnec_type'] = '';
        $this->refreshAssessmentFactors();
    }

    private function refreshAssessmentFactors(): void
    {
        $this->optionOverrides['AF'] = $this->form()->afFor($this->values['pnec_type'] ?? '');
        $this->values['AF'] = '';
        $this->values['value'] = '';
    }

    private function applySsdRule(string $pnecType): void
    {
        foreach ($this->form()->ssdOverrides($pnecType) as $name => $value) {
            $this->values[$name] = $value;

            if (in_array($name, ['exposure_regime', 'measured_or_nominal', 'effect_measurement'], true)) {
                $this->optionOverrides[$name] = [$value];
            }
        }
    }

    private function guard(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasAnyRole(PnecDerivationFormService::ROLES), 403);

        return $user;
    }

    private function form(): PnecDerivationFormService
    {
        return $this->formInstance ??= app(PnecDerivationFormService::class);
    }

    private function write(): PnecDerivationWriteService
    {
        return $this->writeInstance ??= app(PnecDerivationWriteService::class);
    }
}
