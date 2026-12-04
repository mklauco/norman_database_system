<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use App\Models\Ecotox\EcotoxCredEvaluationFinal;
use App\Models\Ecotox\EcotoxCredEvaluationMain;
use App\Models\Ecotox\EcotoxCredEvaluationSub;
use App\Models\Ecotox\EcotoxCredQuestion;
use App\Models\Ecotox\EcotoxCredScoreOption;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxMainFinalChange;
use App\Models\Ecotox\EcotoxMainFinalChangeColor;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * All CRED evaluation rules, scores and writes for one record and one expert (legacy ajaxCredDetail.php, generateCred.php, functions.php, ajaxCred.php).
 *
 * @phpstan-type Param array{column: string, label: string, type: string, value: string, screening: float, editable: bool, options: list<string>, lastEditor: string, color: int}
 * @phpstan-type Sub array{id: int, letter: string, number: int, text: string, max: float, screening: float, saved: ?int, shown: ?int, preselected: bool, comment: string, score: float, savedScore: float, params: list<Param>}
 * @phpstan-type Main array{id: int, number: int, text: string, max: float, effectiveMax: float, screening: float, saved: ?int, comment: string, score: ?float, pdfScore: float, options: list<int>, allSubsAnswered: bool, subs: list<Sub>}
 */
final class CredEvaluationService
{
    public const ROLES = ['super_admin', 'admin', 'ecotox'];

    public const MIN_COMMENT_LENGTH = 50;

    public const EVALUATIONS = [
        1 => 'reliable',
        2 => 'reliable with restrictions',
        3 => 'not reliable',
        4 => 'not assignable',
    ];

    public const CHANGE_TYPES = [
        1 => 'Metadata',
        2 => 'Search',
        3 => 'CRED',
    ];

    private const NOT_APPLICABLE = 2;

    private const NOT_FULFILLED = 3;

    private const PARTIALLY_FULFILLED = 4;

    private const FULFILLED = 5;

    /**
     * @var Collection<int, EcotoxCredQuestion>|null
     */
    private ?Collection $questions = null;

    /**
     * @var array<int, array{name: string, point: float}>|null
     */
    private ?array $scoreOptions = null;

    /**
     * @var list<string>|null
     */
    private ?array $tableColumns = null;

    public function format(float $number): string
    {
        return number_format($number, 2, '.', ' ');
    }

    public function point(mixed $value): float
    {
        $normalised = strtolower(trim((string) $value));

        if (in_array($normalised, ['', 'not reported', 'no'], true)) {
            return 0.0;
        }

        return $normalised === 'not assigned' ? 0.5 : 1.0;
    }

    /**
     * @return Collection<int, EcotoxCredQuestion>
     */
    public function questions(): Collection
    {
        return $this->questions ??= EcotoxCredQuestion::query()
            ->whereNull('parent_id')
            ->orderBy('question_number')
            ->with([
                'subQuestions' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
                'subQuestions.parameters' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
                'subQuestions.parameters.ecotoxConfig',
                'subQuestions.parameters.ecotoxConfig.inputValues' => fn ($query) => $query->orderBy('val_id'),
            ])
            ->get();
    }

    /**
     * @return array<int, array{name: string, point: float}>
     */
    public function scoreOptions(): array
    {
        if ($this->scoreOptions === null) {
            $this->scoreOptions = [];

            foreach (EcotoxCredScoreOption::query()->orderBy('score')->get(['score', 'score_name', 'score_point']) as $option) {
                $this->scoreOptions[(int) $option->score] = [
                    'name' => (string) $option->score_name,
                    'point' => (float) $option->score_point,
                ];
            }
        }

        return $this->scoreOptions;
    }

    public function scorePoint(?int $score): float
    {
        return $score === null ? 0.0 : ($this->scoreOptions()[$score]['point'] ?? 0.0);
    }

    public function scoreName(?int $score): string
    {
        return $score === null ? '' : ($this->scoreOptions()[$score]['name'] ?? '');
    }

    /**
     * Builds the whole evaluation of one expert for one record: screening, answers, options and scores.
     *
     * @return array{mains: list<Main>, totalScreening: float, totalMax: float, totalScore: float, screeningPercent: float, scorePercent: float, savedMains: int, allAnswered: bool}
     */
    public function build(string $ecotoxId, int $userId): array
    {
        $questions = $this->questions();

        $mainRows = EcotoxCredEvaluationMain::query()
            ->where('ecotox_id', $ecotoxId)->where('user_id', $userId)
            ->get(['cred_main_question_number', 'score', 'cred_data_comment'])
            ->keyBy('cred_main_question_number');
        $subRows = EcotoxCredEvaluationSub::query()
            ->where('ecotox_id', $ecotoxId)->where('user_id', $userId)
            ->get(['cred_sub_question_number', 'score', 'cred_data_comment'])
            ->keyBy('cred_sub_question_number');

        $columns = $questions->flatMap(fn (EcotoxCredQuestion $main) => $main->subQuestions)
            ->flatMap(fn (EcotoxCredQuestion $sub) => $sub->parameters)
            ->map(fn ($parameter) => $parameter->ecotoxConfig?->column_name)
            ->filter()->unique()->values()->all();

        $values = $this->recordValues($ecotoxId, $columns);
        $editors = $this->lastEditors($ecotoxId);
        $colors = EcotoxMainFinalChangeColor::query()
            ->where('ecotox_id', $ecotoxId)->pluck('color', 'column_name');
        $users = User::query()->whereIn('id', array_values($editors))->get(['id', 'first_name', 'last_name'])->keyBy('id');

        $mains = [];
        $totalScreening = 0.0;
        $totalMax = 0.0;
        $totalScore = 0.0;
        $savedMains = 0;

        foreach ($questions as $main) {
            $mainRow = $mainRows->get((int) $main->question_number);
            $mainSaved = $this->savedScore($mainRow?->score);
            $mainMax = (float) $main->max_score;
            $effectiveMax = $mainSaved === self::NOT_APPLICABLE ? 0.0 : $mainMax;

            $subs = [];
            $mainScreening = 0.0;
            $subPoints = [];
            $savedSubPoints = [];

            foreach ($main->subQuestions as $sub) {
                $subRow = $subRows->get((string) $sub->question_letter);
                $subSaved = $this->savedScore($subRow?->score);
                $subMax = (float) $sub->max_score;
                $parameterCount = max($sub->parameters->count(), 1);
                $unit = $subMax / $parameterCount;

                $params = [];
                $subScreening = 0.0;

                foreach ($sub->parameters as $parameter) {
                    $config = $parameter->ecotoxConfig;
                    $column = (string) ($config?->column_name ?? '');
                    $exists = $column !== '' && array_key_exists($column, $values);
                    $value = $exists ? $values[$column] : '';
                    $screening = $this->point($value) * $unit;
                    $subScreening += $screening;
                    $type = (string) ($config?->input_type ?? '');
                    $editorId = $editors[$column] ?? null;

                    $params[] = [
                        'column' => $column,
                        'label' => (string) $parameter->parameter_label,
                        'type' => $type,
                        'value' => $value,
                        'screening' => $screening,
                        'editable' => $exists,
                        'options' => $type === 'dropdown' && $config !== null
                            ? $config->inputValues->pluck('input_value')->map(fn ($v) => (string) $v)->all()
                            : [],
                        'lastEditor' => $editorId !== null ? (string) ($users->get($editorId)?->full_name ?? '') : '',
                        'color' => (int) ($colors[$column] ?? 0),
                    ];
                }

                $share = $subMax > 0 ? $subScreening / $subMax : 0.0;
                $preselected = $share > 0.8 ? self::FULFILLED : ($share >= 0.5 ? self::PARTIALLY_FULFILLED : self::NOT_FULFILLED);
                $shown = $subSaved ?? $preselected;
                $mainScreening += $subScreening;
                $subPoints[] = $this->scorePoint($shown);

                if ($subSaved !== null) {
                    $savedSubPoints[] = $this->scorePoint($subSaved);
                }

                $subs[] = [
                    'id' => (int) $sub->id,
                    'letter' => (string) $sub->question_letter,
                    'number' => (int) $sub->question_number,
                    'text' => (string) $sub->question_text,
                    'max' => $subMax,
                    'screening' => $subScreening,
                    'saved' => $subSaved,
                    'shown' => $shown,
                    'preselected' => $subSaved === null,
                    'comment' => (string) ($subRow?->cred_data_comment ?? ''),
                    'score' => $this->scorePoint($shown) * $subMax,
                    'savedScore' => $subSaved !== null ? $this->scorePoint($subSaved) * $subMax : 0.0,
                    'params' => $params,
                ];
            }

            $allSubsAnswered = $subs !== [] && count($savedSubPoints) === count($subs);
            $score = $mainSaved !== null ? $this->scorePoint($mainSaved) * $effectiveMax : null;
            $pdfScore = $mainSaved !== null
                ? $this->scorePoint($mainSaved) * $effectiveMax
                : ($subPoints !== [] ? array_sum($subPoints) / count($subPoints) * $effectiveMax : 0.0);

            $totalScreening += $mainScreening;
            $totalMax += $effectiveMax;
            $totalScore += $score ?? 0.0;
            $savedMains += $mainSaved !== null ? 1 : 0;

            $mains[] = [
                'id' => (int) $main->id,
                'number' => (int) $main->question_number,
                'text' => (string) $main->question_text,
                'max' => $mainMax,
                'effectiveMax' => $effectiveMax,
                'screening' => $mainScreening,
                'saved' => $mainSaved,
                'comment' => (string) ($mainRow?->cred_data_comment ?? ''),
                'score' => $score,
                'pdfScore' => $pdfScore,
                'options' => $this->mainOptions($mainSaved, $allSubsAnswered ? $savedSubPoints : null),
                'allSubsAnswered' => $allSubsAnswered,
                'subs' => $subs,
            ];
        }

        return [
            'mains' => $mains,
            'totalScreening' => $totalScreening,
            'totalMax' => $totalMax,
            'totalScore' => $totalScore,
            'screeningPercent' => $this->percent($totalScreening, $totalMax),
            'scorePercent' => $this->percent($totalScore, $totalMax),
            'savedMains' => $savedMains,
            'allAnswered' => $questions->isNotEmpty() && $savedMains === $questions->count(),
        ];
    }

    public function percent(float $part, float $total): float
    {
        return $total > 0 ? round($part / $total * 100, 2) : 0.0;
    }

    /**
     * @param  list<float>|null  $savedSubPoints  points of the saved sub answers when every sub-question is answered
     * @return list<int>
     */
    public function mainOptions(?int $saved, ?array $savedSubPoints): array
    {
        if ($savedSubPoints === null || $savedSubPoints === []) {
            return [1, 2, 3, 4, 5];
        }

        $mean = array_sum($savedSubPoints) / count($savedSubPoints);
        $options = match (true) {
            $mean > 0.65 => [self::PARTIALLY_FULFILLED, self::FULFILLED],
            $mean > 0.35 => [self::NOT_FULFILLED, self::PARTIALLY_FULFILLED],
            default => [self::NOT_FULFILLED],
        };

        if ($saved !== null && ! in_array($saved, $options, true)) {
            $options[] = $saved;
            sort($options);
        }

        return $options;
    }

    /**
     * @return list<int>
     */
    public function summaryOptions(float $scorePercent): array
    {
        return match (true) {
            $scorePercent > 75 => [1],
            $scorePercent > 65 => [1, 2],
            $scorePercent > 35 => [3],
            default => [4],
        };
    }

    public function assertRole(?User $user): void
    {
        abort_unless($user !== null && $user->hasAnyRole(self::ROLES), 403);
    }

    public function saveComment(string $ecotoxId, int $userId, string $kind, string $key, string $comment): void
    {
        $errorKey = $this->errorKey($kind, $key);
        $this->assertQuestion($kind, $key);
        $comment = trim($comment);
        $length = mb_strlen($comment);

        if ($length < self::MIN_COMMENT_LENGTH) {
            throw ValidationException::withMessages([
                $errorKey => 'Enter at least '.self::MIN_COMMENT_LENGTH.' characters (now '.$length.')',
            ]);
        }

        DB::transaction(function () use ($ecotoxId, $userId, $kind, $key, $comment): void {
            $row = $this->answerRow($ecotoxId, $userId, $kind, $key);

            if ($row === null) {
                $this->newAnswerRow($ecotoxId, $userId, $kind, $key)->fill([
                    'score' => 0,
                    'cred_data_comment' => $comment,
                    'cred_data_date' => now(),
                ])->save();
            } elseif ($row->trashed()) {
                $row->restore();
                $row->fill(['score' => 0, 'cred_data_comment' => $comment, 'cred_data_date' => now()])->save();
            } else {
                $row->update(['cred_data_comment' => $comment]);
            }

            if ($kind === 'sub') {
                $built = $this->findSubInBuild($this->build($ecotoxId, $userId), $key);

                if ($built !== null && $built['shown'] === self::NOT_FULFILLED && $built['saved'] !== self::NOT_FULFILLED) {
                    $this->writeEvaluation($ecotoxId, $userId, $kind, $key, self::NOT_FULFILLED);
                }
            }
        });
    }

    public function saveEvaluation(string $ecotoxId, int $userId, string $kind, string $key, int $score): void
    {
        $errorKey = $this->errorKey($kind, $key);
        $this->assertQuestion($kind, $key);

        if ($score < 1 || $score > 5) {
            throw ValidationException::withMessages([$errorKey => 'Choose a valid evaluation.']);
        }

        if ($kind === 'main') {
            $main = $this->findMainInBuild($this->build($ecotoxId, $userId), (int) $key);

            if ($main === null || ! in_array($score, $main['options'], true)) {
                throw ValidationException::withMessages([$errorKey => 'This evaluation is not allowed for the question.']);
            }
        }

        DB::transaction(function () use ($ecotoxId, $userId, $kind, $key, $score, $errorKey): void {
            $existing = $this->answerRow($ecotoxId, $userId, $kind, $key);
            $hasComment = $existing !== null && ! $existing->trashed() && trim((string) $existing->cred_data_comment) !== '';

            if ($score === self::NOT_FULFILLED && ! $hasComment) {
                throw ValidationException::withMessages([
                    $errorKey => 'Please give a reason why the question is not fulfilled!',
                ]);
            }

            $this->writeEvaluation($ecotoxId, $userId, $kind, $key, $score);
        });
    }

    /**
     * @param  array{evaluation: int|string|null, comment: string}  $input
     */
    public function close(string $ecotoxId, int $userId, array $input): void
    {
        $comment = trim($input['comment']);
        $evaluation = (int) $input['evaluation'];
        $built = $this->build($ecotoxId, $userId);

        if (! $built['allAnswered']) {
            throw ValidationException::withMessages(['close' => 'Answer all main questions before closing the evaluation.']);
        }

        if ($comment === '') {
            throw ValidationException::withMessages(['close' => 'Summary final comment is required!']);
        }

        if (! in_array($evaluation, $this->summaryOptions($built['scorePercent']), true)) {
            throw ValidationException::withMessages(['close' => 'Choose a valid summary evaluation.']);
        }

        DB::transaction(function () use ($ecotoxId, $userId, $evaluation, $comment): void {
            $built = $this->build($ecotoxId, $userId);
            $score = 0.0;

            foreach ($built['mains'] as $main) {
                if ($main['saved'] !== null) {
                    $score += $this->scorePoint($main['saved']) * $main['max'];
                }
            }

            $total = $built['totalMax'];

            $final = EcotoxCredEvaluationFinal::withTrashed()->firstOrNew(['ecotox_id' => $ecotoxId, 'user_id' => $userId]);

            if ($final->trashed()) {
                $final->restore();
            }

            $final->fill([
                'cred_final_score' => $score,
                'cred_final_score_total' => $total,
                'cred_final_close' => 1,
                'cred_final_evaluation' => $evaluation,
                'cred_final_comment' => $comment,
                'cred_final_date' => now(),
            ])->save();

            $others = EcotoxCredEvaluationFinal::query()
                ->where('ecotox_id', $ecotoxId)->where('user_id', '!=', $userId)
                ->max('cred_final_score');

            if ($total > 0 && ($others === null ? $score > 0 : (float) $others < $score)) {
                EcotoxFinal::query()->where('ecotox_id', $ecotoxId)->update(['cred' => $score / $total]);
            }
        });
    }

    public function saveValue(string $ecotoxId, int $userId, string $column, mixed $input): void
    {
        $errorKey = 'p_'.$column;
        $config = $this->questions()
            ->flatMap(fn (EcotoxCredQuestion $main) => $main->subQuestions)
            ->flatMap(fn (EcotoxCredQuestion $sub) => $sub->parameters)
            ->map(fn ($parameter) => $parameter->ecotoxConfig)
            ->first(fn ($config) => $config !== null && $config->column_name === $column);

        if ($config === null || ! in_array($column, $this->tableColumns(), true)) {
            throw ValidationException::withMessages([$errorKey => 'This value cannot be edited.']);
        }

        $value = trim((string) $input);

        if ($config->input_type === 'dropdown'
            && $value !== ''
            && ! $config->inputValues->pluck('input_value')->map(fn ($v) => (string) $v)->contains($value)) {
            throw ValidationException::withMessages([$errorKey => 'Choose one of the listed values.']);
        }

        if ($column === 'concentration_value' && $value !== '' && ! is_numeric($value)) {
            throw ValidationException::withMessages([$errorKey => 'Enter a number']);
        }

        $stored = $column === 'concentration_value' ? ($value === '' ? null : (float) $value) : $value;

        DB::transaction(function () use ($ecotoxId, $userId, $column, $value, $stored): void {
            $current = $this->recordValues($ecotoxId, [$column]);
            $old = $current[$column] ?? '';

            $unchanged = $column === 'concentration_value' && is_numeric($old) && is_numeric($value)
                ? (float) $old === (float) $value
                : $old === $value;

            if ($unchanged) {
                return;
            }

            EcotoxFinal::query()->where('ecotox_id', $ecotoxId)->update([$column => $stored, 'updated_at' => now()]);

            EcotoxMainFinalChange::query()->create([
                'column_name' => $column,
                'user_id' => $userId,
                'change_date' => now(),
                'ecotox_id' => $ecotoxId,
                'change_old' => $old,
                'change_new' => $value,
                'change_type' => 3,
            ]);

            $users = EcotoxMainFinalChange::query()
                ->where('ecotox_id', $ecotoxId)->where('column_name', $column)
                ->distinct()->count('user_id');

            $color = EcotoxMainFinalChangeColor::withTrashed()->firstOrNew(['ecotox_id' => $ecotoxId, 'column_name' => $column]);

            if ($color->trashed()) {
                $color->restore();
            }

            $color->fill(['color' => $users >= 2 ? 2 : 1, 'user_id' => $userId])->save();

            $max = EcotoxMainFinalChangeColor::query()->where('ecotox_id', $ecotoxId)->max('color');

            EcotoxFinal::query()->where('ecotox_id', $ecotoxId)->update(['color_tx' => (int) $max]);
        });
    }

    /**
     * @return array{original: string, rows: list<array{name: string, date: string, changedTo: string, type: string}>}
     */
    public function changeHistory(string $ecotoxId, string $column): array
    {
        $changes = EcotoxMainFinalChange::query()
            ->where('ecotox_id', $ecotoxId)->where('column_name', $column)
            ->orderByDesc('change_date')->orderByDesc('id')
            ->get(['user_id', 'change_date', 'change_old', 'change_new', 'change_type']);
        $users = User::query()->whereIn('id', $changes->pluck('user_id')->unique()->all())
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return [
            'original' => (string) ($changes->last()?->change_old ?? ''),
            'rows' => $changes->map(fn (EcotoxMainFinalChange $change): array => [
                'name' => (string) ($users->get($change->user_id)?->full_name ?? ''),
                'date' => $change->change_date?->format('Y-m-d H:i:s') ?? '',
                'changedTo' => (string) $change->change_new,
                'type' => self::CHANGE_TYPES[(int) $change->change_type] ?? 'Raw Data',
            ])->values()->all(),
        ];
    }

    /**
     * @return array<int, string> user id => full name of the other experts with a closed evaluation
     */
    public function compareCandidates(string $ecotoxId, int $excludeUserId): array
    {
        $ids = EcotoxCredEvaluationFinal::query()
            ->where('ecotox_id', $ecotoxId)->where('cred_final_close', 1)->where('user_id', '!=', $excludeUserId)
            ->pluck('user_id')->unique()->all();

        return User::query()->whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $user): array => [(int) $user->id => $user->full_name])->all();
    }

    /**
     * @return array{mains: array<int, array{comment: string, name: string, score: float}>, total: float, percent: float}|null
     */
    public function compareData(string $ecotoxId, int $otherUserId): ?array
    {
        $final = EcotoxCredEvaluationFinal::query()
            ->where('ecotox_id', $ecotoxId)->where('user_id', $otherUserId)->where('cred_final_close', 1)
            ->first(['cred_final_score_total']);

        if ($final === null) {
            return null;
        }

        $rows = EcotoxCredEvaluationMain::query()
            ->where('ecotox_id', $ecotoxId)->where('user_id', $otherUserId)
            ->get(['cred_main_question_number', 'score', 'cred_data_comment'])
            ->keyBy('cred_main_question_number');

        $mains = [];
        $total = 0.0;

        foreach ($this->questions() as $main) {
            $row = $rows->get((int) $main->question_number);
            $saved = $this->savedScore($row?->score);
            $score = $saved !== null ? $this->scorePoint($saved) * (float) $main->max_score : 0.0;
            $total += $score;
            $mains[(int) $main->question_number] = [
                'comment' => (string) ($row?->cred_data_comment ?? ''),
                'name' => $this->scoreName($saved),
                'score' => $score,
            ];
        }

        $max = (float) $final->cred_final_score_total;

        return [
            'mains' => $mains,
            'total' => round($total, 2),
            'percent' => $max > 0 ? round($total / $max * 100, 2) : 0.0,
        ];
    }

    /**
     * @return list<array{userId: int, expert: string, evaluation: string, total: float, score: float, percent: float, comment: string, date: string}>
     */
    public function closedEvaluations(string $ecotoxId): array
    {
        $finals = EcotoxCredEvaluationFinal::query()
            ->where('ecotox_id', $ecotoxId)->where('cred_final_close', 1)
            ->orderBy('cred_final_date')
            ->get(['user_id', 'cred_final_score', 'cred_final_score_total', 'cred_final_evaluation', 'cred_final_comment', 'cred_final_date']);
        $users = User::query()->whereIn('id', $finals->pluck('user_id')->all())
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $finals->map(function (EcotoxCredEvaluationFinal $final) use ($users): array {
            $total = (float) $final->cred_final_score_total;
            $score = (float) $final->cred_final_score;

            return [
                'userId' => (int) $final->user_id,
                'expert' => (string) ($users->get($final->user_id)?->full_name ?? ''),
                'evaluation' => self::EVALUATIONS[(int) $final->cred_final_evaluation] ?? '',
                'total' => $total,
                'score' => $score,
                'percent' => $this->percent($score, $total),
                'comment' => (string) $final->cred_final_comment,
                'date' => $final->cred_final_date?->format('d.m.Y H:i') ?? '',
            ];
        })->values()->all();
    }

    public function finalOf(string $ecotoxId, int $userId): ?EcotoxCredEvaluationFinal
    {
        return EcotoxCredEvaluationFinal::query()
            ->where('ecotox_id', $ecotoxId)->where('user_id', $userId)
            ->first(['cred_final_score', 'cred_final_score_total', 'cred_final_close', 'cred_final_evaluation', 'cred_final_comment']);
    }

    /**
     * @return array<string, string> editable parameter column => current value
     */
    public function currentValues(string $ecotoxId): array
    {
        $columns = $this->questions()
            ->flatMap(fn (EcotoxCredQuestion $main) => $main->subQuestions)
            ->flatMap(fn (EcotoxCredQuestion $sub) => $sub->parameters)
            ->map(fn ($parameter) => $parameter->ecotoxConfig?->column_name)
            ->filter()->unique()->values()->all();

        return $this->recordValues($ecotoxId, $columns);
    }

    private function savedScore(mixed $score): ?int
    {
        return $score !== null && (int) $score >= 1 && (int) $score <= 5 ? (int) $score : null;
    }

    private function errorKey(string $kind, string $key): string
    {
        return ($kind === 'main' ? 'm_' : 's_').$key;
    }

    private function assertQuestion(string $kind, string $key): void
    {
        $found = $kind === 'main'
            ? $this->questions()->contains(fn (EcotoxCredQuestion $main) => (string) $main->question_number === $key)
            : $this->questions()->flatMap(fn (EcotoxCredQuestion $main) => $main->subQuestions)
                ->contains(fn (EcotoxCredQuestion $sub) => (string) $sub->question_letter === $key);

        if (! $found) {
            throw ValidationException::withMessages([$this->errorKey($kind, $key) => 'Unknown question.']);
        }
    }

    private function answerRow(string $ecotoxId, int $userId, string $kind, string $key): EcotoxCredEvaluationMain|EcotoxCredEvaluationSub|null
    {
        $query = $kind === 'main'
            ? EcotoxCredEvaluationMain::withTrashed()->where('cred_main_question_number', (int) $key)
            : EcotoxCredEvaluationSub::withTrashed()->where('cred_sub_question_number', $key);

        return $query->where('ecotox_id', $ecotoxId)->where('user_id', $userId)->first();
    }

    private function newAnswerRow(string $ecotoxId, int $userId, string $kind, string $key): EcotoxCredEvaluationMain|EcotoxCredEvaluationSub
    {
        return $kind === 'main'
            ? new EcotoxCredEvaluationMain(['ecotox_id' => $ecotoxId, 'user_id' => $userId, 'cred_main_question_number' => (int) $key])
            : new EcotoxCredEvaluationSub(['ecotox_id' => $ecotoxId, 'user_id' => $userId, 'cred_sub_question_number' => $key]);
    }

    private function writeEvaluation(string $ecotoxId, int $userId, string $kind, string $key, int $score): void
    {
        $row = $this->answerRow($ecotoxId, $userId, $kind, $key);

        if ($row === null) {
            $this->newAnswerRow($ecotoxId, $userId, $kind, $key)->fill([
                'score' => $score,
                'cred_data_comment' => null,
                'cred_data_date' => now(),
            ])->save();
        } elseif ($row->trashed()) {
            $row->restore();
            $row->fill(['score' => $score, 'cred_data_comment' => null, 'cred_data_date' => now()])->save();
        } else {
            $row->update(['score' => $score]);
        }
    }

    /**
     * @param  array<string, mixed>  $built
     * @return Main|null
     */
    private function findMainInBuild(array $built, int $number): ?array
    {
        foreach ($built['mains'] as $main) {
            if ($main['number'] === $number) {
                return $main;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $built
     * @return Sub|null
     */
    private function findSubInBuild(array $built, string $letter): ?array
    {
        foreach ($built['mains'] as $main) {
            foreach ($main['subs'] as $sub) {
                if ($sub['letter'] === $letter) {
                    return $sub;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function tableColumns(): array
    {
        return $this->tableColumns ??= Schema::getColumnListing('ecotox_main_3');
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, string> only the columns ecotox_main_3 really has; NULL becomes ''
     */
    private function recordValues(string $ecotoxId, array $columns): array
    {
        $existing = array_values(array_intersect($columns, $this->tableColumns()));

        if ($existing === []) {
            return [];
        }

        $row = EcotoxFinal::query()->toBase()->where('ecotox_id', $ecotoxId)->first($existing);

        if ($row === null) {
            return [];
        }

        $values = [];

        foreach ($existing as $column) {
            $values[$column] = $this->stringify($row->{$column} ?? null);
        }

        return $values;
    }

    private function stringify(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value)) {
            $text = var_export($value, true);

            return str_ends_with($text, '.0') ? substr($text, 0, -2) : $text;
        }

        return (string) $value;
    }

    /**
     * @return array<string, int> column name => user id of the newest visible non-search change
     */
    private function lastEditors(string $ecotoxId): array
    {
        return EcotoxMainFinalChange::query()
            ->selectRaw('DISTINCT ON (column_name) column_name, user_id')
            ->where('ecotox_id', $ecotoxId)
            ->where(fn ($query) => $query->whereNull('change_type')->orWhere('change_type', '!=', 2))
            ->orderBy('column_name')->orderByDesc('change_date')->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (EcotoxMainFinalChange $change): array => [(string) $change->column_name => (int) $change->user_id])
            ->all();
    }
}
