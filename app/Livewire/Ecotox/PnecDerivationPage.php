<?php

declare(strict_types=1);

namespace App\Livewire\Ecotox;

use App\Models\User;
use App\Services\Ecotox\PnecDerivationBlock;
use App\Services\Ecotox\PnecDerivationReadService;
use App\Services\Ecotox\PnecDerivationWriteService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The PNEC derivation page of one substance (legacy derivationShow.php with pnecDerivationTable*() in
 * inc/functionsForm.php and assets/js/cca_derivationShow.js): four collapsible blocks with the study records,
 * the vote inputs, the derivations table and the "Derive PNEC" button.
 *
 * Deliberate difference from legacy: closing the form overlay without one of the form's own buttons cancels the open
 * draft at once (legacy leaves the draft and deletes it on the next page load of the block).
 */
class PnecDerivationPage extends Component
{
    #[Locked]
    public int $substanceId = 0;

    /**
     * @var array<int, array<string, string>> block value => ecotox_id => vote typed by the user
     */
    public array $votes = [];

    /**
     * der_id of the draft derivation shown in the form overlay.
     */
    #[Locked]
    public ?int $openDerId = null;

    /**
     * Block for which the "change or new" choice popup is shown.
     */
    #[Locked]
    public ?int $choiceBlock = null;

    public string $notice = '';

    public function mount(int $substanceId): void
    {
        $user = $this->guard();
        abort_if($this->read()->substance($substanceId) === null, 404);

        $this->substanceId = $substanceId;

        foreach (PnecDerivationBlock::cases() as $block) {
            $this->write()->openBlock($user, $substanceId, $block);
        }

        foreach ($this->read()->blocks($substanceId, (int) $user->id) as $value => $data) {
            foreach ($data['records'] as $record) {
                $this->votes[$value][$record['ecotox_id']] = (string) ($record['own_vote'] ?? '');
            }
        }
    }

    /**
     * "Derive PNEC": the legacy choice popup first when the user already has own votes and own active derivations in
     * the block, otherwise straight to a new derivation.
     */
    public function derive(int $block): void
    {
        $user = $this->guard();
        $enum = $this->blockOrFail($block);
        $this->resetFeedback();

        $data = $this->read()->blocks($this->substanceId, (int) $user->id)[$enum->value];
        $own = array_filter($data['derivations'], fn (array $row): bool => $row['is_own'] && $row['der_active'] && $row['der_save']);

        if ($data['hasOwnVote'] && $own !== []) {
            $this->choiceBlock = $enum->value;

            return;
        }

        $this->deriveWith($enum->value, 0);
    }

    /**
     * Saves the votes of ALL records of the block in table order and opens the form for the new draft.
     */
    public function deriveWith(int $block, int $baseDerId): void
    {
        $user = $this->guard();
        $enum = $this->blockOrFail($block);
        $this->resetFeedback();

        $data = $this->read()->blocks($this->substanceId, (int) $user->id)[$enum->value];
        $votes = [];
        foreach ($data['records'] as $record) {
            $votes[$record['ecotox_id']] = strtoupper(trim((string) ($this->votes[$enum->value][$record['ecotox_id']] ?? '')));
        }

        try {
            $derId = $this->write()->derive($user, $this->substanceId, $enum, $votes, $baseDerId);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('block'.$enum->value, (string) $message);
                }
            }

            return;
        }

        if ($derId === null) {
            $this->notice = 'Your votes were saved.';

            return;
        }

        $this->openDerId = $derId;
    }

    public function closeChoice(): void
    {
        $this->choiceBlock = null;
    }

    /**
     * The overlay was closed without a button of the form: the open draft is cancelled.
     */
    public function closeForm(): void
    {
        $user = $this->guard();

        if ($this->openDerId !== null) {
            try {
                $this->write()->cancel($user, $this->openDerId);
            } catch (HttpException) {
                $this->openDerId = null;
            }
        }

        $this->openDerId = null;
    }

    /**
     * @param  string  $status  'saved', 'cancelled' or 'duplicate-cancelled'
     */
    #[On('pnec-derivation-closed')]
    public function formClosed(string $status): void
    {
        $this->guard();
        $this->openDerId = null;
        $this->notice = $status === 'saved' ? 'PNEC saved.' : '';
    }

    public function render(): View
    {
        $user = $this->guard();

        return view('livewire.ecotox.pnec-derivation-page', [
            'blocks' => $this->read()->blocks($this->substanceId, (int) $user->id),
        ]);
    }

    private function resetFeedback(): void
    {
        $this->resetErrorBag();
        $this->notice = '';
        $this->choiceBlock = null;
    }

    private function blockOrFail(int $block): PnecDerivationBlock
    {
        return PnecDerivationBlock::tryFrom($block) ?? abort(404);
    }

    private function guard(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasAnyRole(['super_admin', 'admin', 'ecotox']), 403);

        return $user;
    }

    private function read(): PnecDerivationReadService
    {
        return app(PnecDerivationReadService::class);
    }

    private function write(): PnecDerivationWriteService
    {
        return app(PnecDerivationWriteService::class);
    }
}
