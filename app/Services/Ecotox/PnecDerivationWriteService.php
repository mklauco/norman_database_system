<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every write of the PNEC derivation tool (legacy ajaxPnecDerivation.php case 9 and 10, inc/functionsForm.php
 * pnecDerivationTableBodyVote() draft clean-up and pnecDerivationTableVoteJS() duplicate check).
 *
 * Nothing is ever deleted: legacy DELETE statements are soft deletes here. Empty text is stored as NULL.
 * A derivation lives only in `ecotox_derivation`: legacy also inserted the saved row into `ecotox_pnec2` and
 * `ecotox_pnec3`, but that insert always fails there, so (Martin's decision) it is not ported and these tables are never written.
 * The legacy `sus_id` columns hold the SusDat code number of the key study, `substance_id` the internal id.
 */
final class PnecDerivationWriteService
{
    public const ROLES = ['super_admin', 'admin', 'ecotox'];

    public const SAVED = 'saved';

    public const DUPLICATE = 'duplicate';

    private const LOCK_NAME = 'ecotox_derivation';

    /**
     * Form fields written to `ecotox_derivation` by save() (key = column), the rest is set by the service.
     *
     * @var list<string>
     */
    private const SAVE_COLUMNS = [
        'study_title', 'bibliographic_source', 'dossier_available', 'cas', 'substance_name', 'country_or_region',
        'institution', 'matrix_habitat', 'legal_status', 'protected_asset', 'pnec_type', 'monitoring_frequency',
        'concentration_specification', 'taxonomic_group', 'scientific_name', 'endpoint', 'effect_measurement',
        'duration', 'exposure_regime', 'measured_or_nominal', 'test_item', 'purity', 'AF', 'justification',
        'derivation_method', 'value', 'ecotox_id', 'remarks', 'reliability_score', 'institution_study', 'vote',
        'regulatory_context', 'concentration_qualifier', 'concentration_value', 'link_directive',
    ];

    /**
     * Mandatory editable fields (ptable_header) and their labels.
     *
     * @var array<string, string>
     */
    private const MANDATORY = [
        'institution' => 'Institution',
        'pnec_type' => 'PNEC type',
        'regulatory_context' => 'Regulatory context',
        'matrix_habitat' => 'Matrix habitat',
        'protected_asset' => 'Protected asset',
        'concentration_specification' => 'Concentration specification',
        'monitoring_frequency' => 'Monitoring frequency',
        'derivation_method' => 'Derivation method',
        'AF' => 'AF',
        'justification' => 'Justification',
        'vote' => 'Vote',
    ];

    public function __construct(private readonly PnecDerivationCalculator $calculator) {}

    /**
     * Legacy draft clean-up when the page of a block is opened: the user's own unsaved drafts of the block are
     * soft-deleted and the derivation they were meant to replace becomes active again.
     */
    public function openBlock(User $user, int $substanceId, PnecDerivationBlock $block): void
    {
        $this->assertRole($user);

        DB::transaction(function () use ($user, $substanceId, $block): void {
            $drafts = DB::table('ecotox_derivation')
                ->whereNull('deleted_at')
                ->where('vote_matrix', (string) $block->typeMatrix())
                ->whereIn('acute_or_chronic', $block->derivationTargetTypes())
                ->where('substance_id', $substanceId)
                ->where('der_save', 0)
                ->where('der_editor', $user->id)
                ->orderBy('der_id')
                ->get(['id', 'der_base']);

            foreach ($drafts as $draft) {
                $this->discardDraft((int) $draft->id, (int) $draft->der_base);
            }
        });
    }

    /**
     * "Derive PNEC": saves the votes of the form and, when a record is voted 3, creates the draft derivation.
     * The user's previous votes of the block's records are soft-deleted and re-inserted (a re-vote, as legacy delete and insert).
     *
     * @param  array<string, ?string>  $votes  ecotox_id => vote for ALL records of the block, in page order
     * @return int|null new der_id, null when no record is voted 3 (votes saved, no derivation)
     */
    public function derive(User $user, int $substanceId, PnecDerivationBlock $block, array $votes, int $baseDerId = 0): ?int
    {
        $this->assertRole($user);

        $votes = $this->normaliseVotes($votes);

        $errors = $this->calculator->validateVotes($block, $votes);
        if ($errors !== []) {
            throw ValidationException::withMessages(['votes' => $errors]);
        }

        $records = $this->blockRecords($substanceId, $block, array_keys($votes));
        foreach (array_keys($votes) as $ecotoxId) {
            if (! isset($records[$ecotoxId])) {
                throw ValidationException::withMessages(['votes' => ["Record {$ecotoxId} does not belong to this block."]]);
            }
        }

        if ($baseDerId > 0) {
            $baseValid = DB::table('ecotox_derivation')
                ->whereNull('deleted_at')
                ->where('der_id', $baseDerId)
                ->where('vote_matrix', (string) $block->typeMatrix())
                ->whereIn('acute_or_chronic', $block->derivationTargetTypes())
                ->where('substance_id', $substanceId)
                ->where('der_editor', $user->id)
                ->where('der_save', 1)
                ->where('der_active', 1)
                ->exists();

            if (! $baseValid) {
                throw ValidationException::withMessages(['votes' => ['The derivation to update is not an active derivation of yours in this block.']]);
            }
        }

        return DB::transaction(function () use ($user, $substanceId, $block, $votes, $baseDerId, $records): ?int {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_NAME]);

            $now = now();
            $keyEcotoxId = null;

            foreach ($votes as $ecotoxId => $vote) {
                DB::table('ecotox_vote')
                    ->whereNull('deleted_at')
                    ->where('ecotox_id', (string) $ecotoxId)
                    ->where('user_id', $user->id)
                    ->where('type_matrix', $block->typeMatrix())
                    ->update(['deleted_at' => $now, 'updated_at' => $now]);

                if ($vote !== null) {
                    DB::table('ecotox_vote')->insert([
                        'ecotox_id' => (string) $ecotoxId,
                        'type_matrix' => $block->typeMatrix(),
                        'user_id' => $user->id,
                        'key_value' => $vote,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                if ($vote === '3') {
                    $keyEcotoxId = (string) $ecotoxId;
                }
            }

            if ($keyEcotoxId === null) {
                return null;
            }

            $key = $records[$keyEcotoxId];
            $derId = $this->nextDerId();

            DB::table('ecotox_derivation')->insert([
                'der_id' => $derId,
                'vote_matrix' => (string) $block->typeMatrix(),
                'acute_or_chronic' => $block->acuteOrChronic(),
                'der_concentration' => $key->concentration_value,
                'der_color' => 3,
                'der_active' => 0,
                'der_date' => $now,
                'der_save' => 0,
                'der_base' => $baseDerId,
                'der_order' => 0,
                'ecotox_id' => $keyEcotoxId,
                'der_editor' => $user->id,
                'sus_id' => $key->sus_id,
                'substance_id' => $substanceId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($votes as $ecotoxId => $vote) {
                DB::table('ecotox_vote_add')->insert([
                    'der_id' => $derId,
                    'ecotox_id' => (string) $ecotoxId,
                    'key_value' => $vote,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $voteRows = DB::table('ecotox_vote_add as v')
                ->join('ecotox_main_3 as m', 'm.ecotox_id', '=', 'v.ecotox_id')
                ->whereNull('v.deleted_at')
                ->where('v.der_id', $derId)
                ->orderBy('v.id')
                ->get(['v.ecotox_id', 'v.key_value', 'm.taxonomic_group', 'm.endpoint', 'm.test_type', 'm.matrix_habitat'])
                ->map(fn (object $row): array => (array) $row)
                ->all();

            $suggestion = $this->calculator->suggest($block, $voteRows);
            $defaults = $this->calculator->defaults($suggestion);

            $update = [
                'pnec_type' => $this->nullIfEmpty($suggestion['pnec_type']),
                'derivation_method' => $this->nullIfEmpty($defaults['method']),
                'AF' => $this->nullIfEmpty((string) $defaults['af']),
                'justification' => $this->nullIfEmpty($defaults['justification']),
                'der_order' => 0,
                'updated_at' => $now,
            ];

            if (! $defaults['active']) {
                $update['der_save'] = 1;
                $update['der_active'] = 0;
                $update['der_color'] = 2;
            }

            if ($baseDerId > 0) {
                DB::table('ecotox_derivation')
                    ->whereNull('deleted_at')
                    ->where('der_id', $baseDerId)
                    ->update(['der_color' => 2, 'der_active' => 0, 'updated_at' => $now]);

                $baseOrder = DB::table('ecotox_derivation')
                    ->whereNull('deleted_at')
                    ->where('der_id', $baseDerId)
                    ->value('der_order');

                $update['der_order'] = (int) $baseOrder;
            }

            DB::table('ecotox_derivation')->where('der_id', $derId)->update($update);

            return $derId;
        });
    }

    /**
     * Saves the form of a draft derivation ("Save"). Returns self::DUPLICATE (nothing written) when an active
     * derivation of the same block and substance already has the same key study, method, AF and effect value.
     *
     * @param  array<string, ?string>  $fields  form values keyed by `ecotox_derivation` column, plus 'justification_other'
     * @return string self::SAVED or self::DUPLICATE
     */
    public function save(User $user, int $derId, array $fields): string
    {
        $this->assertRole($user);

        $draft = $this->ownDraft($user, $derId);

        $values = [];
        foreach (self::SAVE_COLUMNS as $column) {
            $values[$column] = trim((string) ($fields[$column] ?? ''));
        }
        $values['concentration_value'] = str_replace(',', '.', $values['concentration_value']);
        $other = trim((string) ($fields['justification_other'] ?? ''));

        $errors = [];
        if ($values['concentration_value'] === '') {
            $errors['concentration_value'] = ['Effect value is required!'];
        } elseif (! is_numeric($values['concentration_value'])) {
            $errors['concentration_value'] = ['Effect value has to be a number!'];
        }
        foreach (self::MANDATORY as $column => $label) {
            if ($values[$column] === '') {
                $errors[$column] = ["{$label} is required!"];
            }
        }
        if ($values['justification'] === 'other' && $other === '') {
            $errors['justification_other'] = ['Justification is required!'];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($values['justification'] === 'other') {
            $values['justification'] = $other;
        }

        return DB::transaction(function () use ($user, $derId, $draft, $values): string {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_NAME]);

            if ($this->isDuplicate($draft, $values)) {
                return self::DUPLICATE;
            }

            $now = now();
            $order = (int) $draft->der_order;
            if ($order <= 0) {
                $order = 1 + (int) DB::table('ecotox_derivation')
                    ->whereNull('deleted_at')
                    ->where('vote_matrix', $draft->vote_matrix)
                    ->where('acute_or_chronic', $draft->acute_or_chronic)
                    ->where('substance_id', $draft->substance_id)
                    ->max('der_order');
            }

            $keySusId = $draft->ecotox_id === null ? null : DB::table('ecotox_main_3')->where('ecotox_id', $draft->ecotox_id)->value('sus_id');

            $update = ['reliability_study' => (int) ($fields['reliability_study'] ?? 0)];
            foreach (self::SAVE_COLUMNS as $column) {
                $update[$column] = $this->nullIfEmpty($values[$column]);
            }

            $update += [
                'der_concentration' => $values['concentration_value'],
                'der_color' => 0,
                'der_active' => 1,
                'der_date' => $now,
                'der_save' => 1,
                'der_order' => $order,
                'norman_pnec_id' => 'NORMAN PNEC '.$derId,
                'norman_dataset_id' => null,
                'data_source_name' => null,
                'data_source_link' => null,
                'data_source_id' => null,
                'authors' => trim($user->first_name.' '.$user->last_name),
                'date' => $now->format('d. m. Y'),
                'sus_id' => $keySusId ?? $draft->sus_id,
                'use_study' => 'Y',
                'der_editor' => $user->id,
                'color_tx' => 0,
                'updated_at' => $now,
            ];

            DB::table('ecotox_derivation')->where('id', $draft->id)->update($update);

            return self::SAVED;
        });
    }

    /**
     * Legacy case 10 with typeSave != 0 (Cancel, "Another combination", "Lowest PNEC"): the own draft is soft-deleted and
     * the derivation it was meant to replace becomes active again. The votes and the vote_add rows stay.
     */
    public function cancel(User $user, int $derId): void
    {
        $this->assertRole($user);

        DB::transaction(function () use ($user, $derId): void {
            $draft = $this->ownDraft($user, $derId);
            $this->discardDraft((int) $draft->id, (int) $draft->der_base);
        });
    }

    private function assertRole(?User $user): void
    {
        abort_unless($user?->hasAnyRole(self::ROLES), 403);
    }

    /**
     * @param  array<string, ?string>  $votes
     * @return array<string, ?string>
     */
    private function normaliseVotes(array $votes): array
    {
        $normalised = [];
        foreach ($votes as $ecotoxId => $vote) {
            $vote = trim((string) $vote);
            $normalised[(string) $ecotoxId] = $vote === '' ? null : $vote;
        }

        return $normalised;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }

    private function discardDraft(int $id, int $baseDerId): void
    {
        $now = now();

        if ($baseDerId > 0) {
            DB::table('ecotox_derivation')
                ->whereNull('deleted_at')
                ->where('der_id', $baseDerId)
                ->update(['der_active' => 1, 'der_color' => 0, 'updated_at' => $now]);
        }

        DB::table('ecotox_derivation')->where('id', $id)->update(['deleted_at' => $now, 'updated_at' => $now]);
    }

    /**
     * The user's own derivation that was never saved (no `norman_pnec_id` yet). This is the draft of "Derive PNEC":
     * usually `der_save` 0, but legacy marks it `der_save` 1, inactive and grey at once when no method or AF is found,
     * and its form can still be saved or cancelled (ajaxPnecDerivation.php:366-370, case 10).
     */
    private function ownDraft(User $user, int $derId): object
    {
        $draft = DB::table('ecotox_derivation')
            ->whereNull('deleted_at')
            ->where('der_id', $derId)
            ->where('der_editor', $user->id)
            ->where(fn ($q) => $q->whereNull('norman_pnec_id')->orWhere('norman_pnec_id', ''))
            ->first();

        abort_if($draft === null, 404);

        return $draft;
    }

    /**
     * Records of the block (same filter as the page) for the given ids, keyed by ecotox_id.
     *
     * @param  list<int|string>  $ecotoxIds
     * @return array<string, object>
     */
    private function blockRecords(int $substanceId, PnecDerivationBlock $block, array $ecotoxIds): array
    {
        $records = [];

        $rows = DB::table('ecotox_main_3')
            ->selectRaw('ecotox_id, sus_id, concentration_value::text AS concentration_value')
            ->where('substance_id', $substanceId)
            ->whereIn('ecotox_id', array_map('strval', $ecotoxIds))
            ->whereIn(DB::raw('LOWER(RTRIM(acute_or_chronic))'), $block->recordTargetTypes())
            ->whereIn(DB::raw('LOWER(RTRIM(matrix_habitat))'), $block->recordCompartments())
            ->whereRaw("LOWER(RTRIM(COALESCE(use_study, ''))) = 'y'")
            ->whereRaw("RTRIM(COALESCE(test_type, '')) <> ''")
            ->get();

        foreach ($rows as $row) {
            $records[(string) $row->ecotox_id] = $row;
        }

        return $records;
    }

    /**
     * 1 + the greatest der_id ever used (soft-deleted rows and the legacy lowest-PNEC tables included).
     */
    private function nextDerId(): int
    {
        $numeric = "MAX(CASE WHEN der_id ~ '^[0-9]+\$' THEN der_id::bigint END)";

        $max = max(
            (int) DB::table('ecotox_derivation')->max('der_id'),
            (int) DB::table('ecotox_vote_add')->max('der_id'),
            (int) DB::table('ecotox_vote_lowest')->selectRaw("{$numeric} AS m")->value('m'),
            (int) DB::table('ecotox_lowestpnec_main')->selectRaw("{$numeric} AS m")->value('m'),
        );

        return $max + 1;
    }

    /**
     * Legacy dataJS: `ecotox_id|method|AF|concentration` of the active derivations (der_color 0) of the block,
     * compared like MariaDB does (case-insensitive, trailing spaces ignored).
     *
     * @param  array<string, string>  $values
     */
    private function isDuplicate(object $draft, array $values): bool
    {
        $normalise = fn (?string $value): string => mb_strtolower(rtrim((string) $value));
        $needle = $normalise($draft->ecotox_id.'|'.$values['derivation_method'].'|'.$values['AF'].'|'.$values['concentration_value']);

        $existing = DB::table('ecotox_derivation')
            ->whereNull('deleted_at')
            ->where('der_id', '<>', $draft->der_id)
            ->where('vote_matrix', $draft->vote_matrix)
            ->whereIn('acute_or_chronic', $draft->acute_or_chronic === 'acute' ? ['acute', 'sub-acute'] : ['chronic', 'sub-chronic', 'not reported'])
            ->where('substance_id', $draft->substance_id)
            ->where('der_color', 0)
            ->get(['ecotox_id', 'derivation_method', 'AF', 'der_concentration']);

        foreach ($existing as $row) {
            if ($normalise($row->ecotox_id.'|'.$row->derivation_method.'|'.$row->AF.'|'.$row->der_concentration) === $needle) {
                return true;
            }
        }

        return false;
    }
}
