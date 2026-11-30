<?php

declare(strict_types=1);

namespace App\Livewire\Ecotox;

use App\Models\Ecotox\EcotoxFinal;
use App\Services\Ecotox\CredEvaluationService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CredEvaluationForm extends Component
{
    #[Locked]
    public string $ecotoxId = '';

    /**
     * @var array<int, string> main question number => comment text
     */
    public array $mainComments = [];

    /**
     * @var array<string, string> sub-question letter => comment text
     */
    public array $subComments = [];

    /**
     * @var array<string, string> parameter column => text being edited
     */
    public array $values = [];

    public string $summaryEvaluation = '';

    public string $summaryComment = '';

    public string $compareWith = '';

    public ?string $historyColumn = null;

    /**
     * @var array<string, bool> keys of the questions saved by the last action
     */
    public array $saved = [];

    public int $revision = 0;

    private ?CredEvaluationService $serviceInstance = null;

    public function mount(string $ecotoxId): void
    {
        $service = $this->service();
        $this->guard();
        abort_unless(EcotoxFinal::query()->where('ecotox_id', $ecotoxId)->exists(), 404);

        $this->ecotoxId = $ecotoxId;
        $built = $service->build($ecotoxId, $this->userId());

        foreach ($built['mains'] as $main) {
            $this->mainComments[$main['number']] = $main['comment'];

            foreach ($main['subs'] as $sub) {
                $this->subComments[$sub['letter']] = $sub['comment'];
            }
        }

        $this->values = $service->currentValues($ecotoxId);

        $final = $service->finalOf($ecotoxId, $this->userId());

        if ($final !== null) {
            $this->summaryComment = (string) $final->cred_final_comment;

            if (in_array((int) $final->cred_final_evaluation, $service->summaryOptions($built['scorePercent']), true)) {
                $this->summaryEvaluation = (string) $final->cred_final_evaluation;
            }
        }
    }

    public function saveMainComment(int $number): void
    {
        $this->run(function () use ($number): void {
            $this->service()->saveComment($this->ecotoxId, $this->userId(), 'main', (string) $number, $this->mainComments[$number] ?? '');
            $this->mainComments[$number] = trim($this->mainComments[$number] ?? '');
            $this->saved['m_'.$number] = true;
        });
    }

    public function saveSubComment(string $letter): void
    {
        $this->run(function () use ($letter): void {
            $this->service()->saveComment($this->ecotoxId, $this->userId(), 'sub', $letter, $this->subComments[$letter] ?? '');
            $this->subComments[$letter] = trim($this->subComments[$letter] ?? '');
            $this->saved['s_'.$letter] = true;
        });
    }

    public function saveMainEvaluation(int $number, string $score): void
    {
        $this->run(function () use ($number, $score): void {
            $this->service()->saveEvaluation($this->ecotoxId, $this->userId(), 'main', (string) $number, (int) $score);
            $this->saved['m_'.$number] = true;
        }, 'm_'.$number);
    }

    public function saveSubEvaluation(string $letter, string $score): void
    {
        $this->run(function () use ($letter, $score): void {
            $this->service()->saveEvaluation($this->ecotoxId, $this->userId(), 'sub', $letter, (int) $score);
            $this->saved['s_'.$letter] = true;
        }, 's_'.$letter);
    }

    public function saveValue(string $column, ?string $value = null): void
    {
        $this->run(function () use ($column, $value): void {
            $input = $value ?? ($this->values[$column] ?? '');
            $this->service()->saveValue($this->ecotoxId, $this->userId(), $column, $input);
            $this->values[$column] = trim($input);
            $this->saved['p_'.$column] = true;
        }, 'p_'.$column);
    }

    public function closeEvaluation(): void
    {
        $this->run(function (): void {
            $this->service()->close($this->ecotoxId, $this->userId(), [
                'evaluation' => $this->summaryEvaluation,
                'comment' => $this->summaryComment,
            ]);
            $this->summaryComment = trim($this->summaryComment);
            $this->saved['close'] = true;
        });
    }

    public function openHistory(string $column): void
    {
        $this->guard();
        $this->historyColumn = $column;
    }

    public function closeHistory(): void
    {
        $this->historyColumn = null;
    }

    public function render(): View
    {
        $this->guard();
        $service = $this->service();
        $userId = $this->userId();

        $built = $service->build($this->ecotoxId, $userId);
        $candidates = $service->compareCandidates($this->ecotoxId, $userId);

        if (! array_key_exists((int) $this->compareWith, $candidates)) {
            $this->compareWith = '';
        }

        $summaryOptions = $service->summaryOptions($built['scorePercent']);

        if (! in_array((int) $this->summaryEvaluation, $summaryOptions, true)) {
            $this->summaryEvaluation = '';
        }

        return view('livewire.ecotox.cred-evaluation-form', [
            'service' => $service,
            'record' => EcotoxFinal::query()
                ->with('substance:id,name')
                ->where('ecotox_id', $this->ecotoxId)
                ->first(['ecotox_id', 'substance_id', 'taxonomic_group', 'scientific_name', 'endpoint', 'test_type']),
            'built' => $built,
            'candidates' => $candidates,
            'compare' => $this->compareWith !== '' ? $service->compareData($this->ecotoxId, (int) $this->compareWith) : null,
            'summaryOptions' => $summaryOptions,
            'closed' => $service->closedEvaluations($this->ecotoxId),
            'history' => $this->historyColumn !== null ? $service->changeHistory($this->ecotoxId, $this->historyColumn) : null,
            'userId' => $userId,
        ]);
    }

    private function run(Closure $action, ?string $revertKey = null): void
    {
        $this->guard();
        $this->saved = [];
        $this->resetErrorBag();

        try {
            $action();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, (string) $messages[0]);
            }

            if ($revertKey !== null) {
                $this->revision++;
            }
        }
    }

    private function guard(): void
    {
        $this->service()->assertRole(auth()->user());
    }

    private function userId(): int
    {
        return (int) auth()->id();
    }

    private function service(): CredEvaluationService
    {
        return $this->serviceInstance ??= app(CredEvaluationService::class);
    }
}
