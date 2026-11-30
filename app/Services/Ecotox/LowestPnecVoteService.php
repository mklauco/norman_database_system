<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use App\Http\Controllers\Ecotox\EcotoxQualityController;
use App\Models\User;
use App\Support\EcotoxNumberFormat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lowest PNEC voting of the Quality Target page (legacy ajaxLowestPnec.php case 9, inc/functions.php maxLowestVote()).
 *
 * One save = the votes 0-3 of one matrix block (1 freshwater, 2 marine, 3 sediment, 4 biota) of one substance.
 * Nothing is deleted: a re-vote soft-deletes the user's old vote rows, history rows are only deactivated.
 * The legacy `sus_id` columns hold the SusDat code number, `substance_id` the internal id.
 * The Lowest PNEC values row (`ecotox_lowest_pnec`) is recomputed in slots 1-7 only, slots 8-13 are never touched.
 * A tie archives the votes for every tied row, as legacy.
 */
final class LowestPnecVoteService
{
    public const ROLES = ['super_admin', 'admin', 'ecotox'];

    public const ADMIN_ROLES = ['super_admin', 'admin'];

    public const SUPER_ADMIN_ROLES = ['super_admin'];

    public const WINNER = 'winner';

    public const TIE = 'tie';

    public const NONE = 'none';

    private const LOCK_NAME = 'ecotox_lowestpnec';

    /**
     * Candidate type => the id column of the vote tables and of `ecotox_lowestpnec_main`.
     *
     * @var array<string, string>
     */
    private const ID_COLUMNS = ['der' => 'der_id', 'pnec' => 'norman_pnec_id', 'calc' => 'lowesta_id'];

    /**
     * Candidate key: 'der:<der_id>', 'pnec:<norman_pnec_id>', 'calc:<lowesta_id>'.
     */
    public static function key(string $type, string|int $id): string
    {
        return $type.':'.$id;
    }

    /**
     * The visible votes of the candidates of the substance and matrix.
     *
     * @return array{sums: array<string, int>, byUser: array<int, array<string, int>>}
     */
    public function blockVotes(int $susId, int $matrix): array
    {
        $substanceId = $this->substanceId($susId);
        if ($substanceId === null || ! $this->validMatrix($matrix)) {
            return ['sums' => [], 'byUser' => []];
        }

        return $this->votesOf($this->candidates($substanceId, $matrix), $matrix);
    }

    /**
     * Saves the votes of one block and, when one candidate has the highest sum, makes it the Lowest PNEC.
     *
     * @param  array<string, int|string>  $votes  candidate key => 0..3
     * @return array{status: 'winner'|'tie'|'none', keys: list<string>, sum: int, lowest_id: ?int}
     */
    public function save(User $user, int $susId, int $matrix, array $votes): array
    {
        $this->assertRole($user);

        if (! $this->validMatrix($matrix)) {
            throw ValidationException::withMessages(['votes' => ['The matrix has to be 1, 2, 3 or 4.']]);
        }

        $substanceId = $this->substanceId($susId);
        if ($substanceId === null) {
            throw ValidationException::withMessages(['votes' => ['The substance does not exist.']]);
        }

        return DB::transaction(function () use ($user, $susId, $substanceId, $matrix, $votes): array {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_NAME]);

            $candidates = $this->candidates($substanceId, $matrix);
            $votes = $this->validatedVotes($votes, $candidates);

            $now = CarbonImmutable::now();
            $this->storeVotes($user, $matrix, $votes, $candidates, $now);

            $result = $this->winners($this->votesOf($candidates, $matrix)['sums']);
            if ($result['keys'] === []) {
                return ['status' => self::NONE, 'keys' => [], 'sum' => 0, 'lowest_id' => null];
            }

            if (count($result['keys']) > 1) {
                $firstId = $this->saveTie($user, $susId, $substanceId, $matrix, $result, $votes, $candidates, $now);

                return ['status' => self::TIE, 'keys' => $result['keys'], 'sum' => $result['sum'], 'lowest_id' => $firstId];
            }

            $lowestId = $this->saveWinner($user, $susId, $substanceId, $matrix, $result, $votes, $candidates, $now);

            return ['status' => self::WINNER, 'keys' => $result['keys'], 'sum' => $result['sum'], 'lowest_id' => $lowestId];
        });
    }

    /**
     * The candidates with the highest sum, only sums of 1 or more count (legacy maxLowestVote()).
     *
     * @param  array<string, int>  $sums  candidate key => sum of all users' votes
     * @return array{sum: int, keys: list<string>}
     */
    public function winners(array $sums): array
    {
        $max = 0;
        foreach ($sums as $sum) {
            $max = max($max, $sum);
        }

        if ($max < 1) {
            return ['sum' => 0, 'keys' => []];
        }

        $keys = [];
        foreach ($sums as $key => $sum) {
            if ($sum === $max) {
                $keys[] = (string) $key;
            }
        }

        return ['sum' => $max, 'keys' => $keys];
    }

    /**
     * The slots 1-7 of the Lowest PNEC values row of a substance, computed from its ACTIVE Lowest PNEC rows of the
     * matrices 1-7, without writing anything (legacy ajaxLowestPnec.php:520-735, corrected to the current matrix numbers).
     *
     * Slots = matrices: 1 fresh water, 2 marine water, 3 sediment, 4 biota (fish), 5 marine biota (fish), 6 biota
     * (mollusc), 7 marine biota (mollusc). Legacy's vote code still maps matrix 6 into slot 5 (an older numbering); the
     * current legacy data stores matrix N in slot N (L27). A slot without an own row is derived as legacy: 2 = fw / 10,
     * 3 = fw * 2.6 * (0.615 + 0.019 * Koc), 4 = fw * BCF, 5 = slot 2 * BCF (else fw * BCF / 10), 6 = slot 4 / 4,
     * 7 = slot 5 / 4. A missing value is 0; only a slot with an own row has a date.
     *
     * @return array{values: array<int, float>, dates: array<int, ?string>, flags: array<int, int>, exp_pred: int}
     */
    public function recomputeValues(int $susId): array
    {
        $rows = [];
        $records = DB::table('ecotox_lowestpnec_main')
            ->whereNull('deleted_at')
            ->where('sus_id', $susId)
            ->where('lowest_active', 1)
            ->whereIn('lowest_matrix', ['1', '2', '3', '4', '5', '6', '7'])
            ->orderBy('lowest_id')
            ->get(['lowest_matrix', 'lowest_pnec_value', 'lowest_year', 'lowest_pnec_type']);
        foreach ($records as $record) {
            $rows[(int) $record->lowest_matrix] = $record;
        }

        $substanceId = $this->substanceId($susId);
        [$koc, $bcf] = $substanceId === null ? [null, null] : KocBcfReader::forSubstanceId($substanceId);

        return $this->computeSlots($rows, $koc, $bcf);
    }

    /**
     * @param  array<int, object>  $rows  the active Lowest PNEC row of each matrix 1-7
     * @return array{values: array<int, float>, dates: array<int, ?string>, flags: array<int, int>, exp_pred: int}
     */
    public function computeSlots(array $rows, ?float $koc, ?float $bcf): array
    {
        $value = array_fill(1, 7, 0.0);
        $type = array_fill(1, 7, null);
        $dates = array_fill(1, 7, null);

        foreach ($rows as $slot => $row) {
            if ($slot < 1 || $slot > 7) {
                continue;
            }
            $value[$slot] = (float) $row->lowest_pnec_value;
            $type[$slot] = $row->lowest_pnec_type;
            $dates[$slot] = $row->lowest_year === null ? null : CarbonImmutable::parse($row->lowest_year)->format('Y-m-d H:i:s');
        }

        $derive = function (int $slot, float $number, ?string $fromType) use (&$value, &$type, $rows): void {
            if (! isset($rows[$slot]) && $number != 0.0) {
                $value[$slot] = $number;
                $type[$slot] = $fromType;
            }
        };

        $derive(2, $value[1] / 10, $type[1]);
        if ($koc !== null) {
            $derive(3, $value[1] * 2.6 * (0.615 + 0.019 * $koc), $type[1]);
        }
        if ($bcf !== null) {
            $derive(4, $value[1] * $bcf, $type[1]);
            $value[2] != 0.0
                ? $derive(5, $value[2] * $bcf, $type[2])
                : $derive(5, $value[1] * $bcf / 10, $type[1]);
        }
        $derive(6, $value[4] / 4, $type[4]);
        $derive(7, $value[5] / 4, $type[5]);

        $values = [];
        $flags = [];
        $expPred = 0;
        foreach ($value as $slot => $number) {
            $values[$slot] = $number == 0.0 ? 0.0 : (float) str_replace(' ', '', EcotoxNumberFormat::legacyRound($number));
            $isPredicted = in_array($type[$slot], ['P-PNEC', 'P-PNEC pred'], true);
            $flags[$slot] = $number == 0.0 ? 0 : ($isPredicted ? 2 : 1);
        }
        foreach ($type as $slotType) {
            if ($slotType !== null && $slotType !== '') {
                $expPred = in_array($slotType, ['P-PNEC', 'P-PNEC pred'], true) ? 2 : 1;
                break;
            }
        }

        return ['values' => $values, 'dates' => $dates, 'flags' => $flags, 'exp_pred' => $expPred];
    }

    /**
     * Admin override of the multiple list (legacy ajaxAdminLowestPnecNoActive.php): the chosen row becomes the only
     * active one of its substance and matrix, nothing is deleted. Matrices 1-7 recompute the slots 1-7, matrices 8-13
     * write only their own slot.
     *
     * @return array{lowest_id: int, matrix: int, sus_id: int, changed: bool}
     */
    public function setActive(User $user, int $lowestId): array
    {
        if (! $user->hasAnyRole(self::ADMIN_ROLES)) {
            abort(403, 'Only administrators can change the active Lowest PNEC.');
        }

        return DB::transaction(function () use ($lowestId): array {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_NAME]);

            $row = DB::table('ecotox_lowestpnec_main')->whereNull('deleted_at')->where('lowest_id', $lowestId)->first();
            if ($row === null) {
                abort(404, 'The Lowest PNEC row does not exist.');
            }

            $susId = (int) $row->sus_id;
            $matrix = (int) $row->lowest_matrix;
            $result = ['lowest_id' => $lowestId, 'matrix' => $matrix, 'sus_id' => $susId, 'changed' => false];

            $others = DB::table('ecotox_lowestpnec_main')
                ->whereNull('deleted_at')
                ->where('sus_id', $susId)
                ->where('lowest_matrix', (string) $row->lowest_matrix)
                ->where('lowest_id', '<>', $lowestId);

            if ((int) $row->lowest_active === 1 && ! (clone $others)->where('lowest_active', 1)->exists()) {
                return $result;
            }

            $now = CarbonImmutable::now();
            DB::table('ecotox_lowestpnec_main')->whereNull('deleted_at')->where('lowest_id', $lowestId)
                ->update(['lowest_active' => 1, 'lowest_color' => 1, 'updated_at' => $now]);
            $others->update(['lowest_active' => 0, 'lowest_color' => 2, 'updated_at' => $now]);

            $substanceId = $row->substance_id !== null ? (int) $row->substance_id : $this->substanceId($susId);
            if ($matrix >= 1 && $matrix <= 7) {
                if ($substanceId !== null) {
                    $this->writeValuesRow($susId, $substanceId, $now);
                }
            } elseif ($matrix >= 8 && $matrix <= 13) {
                $this->writeSingleSlot($susId, $substanceId, $matrix, $row, $now);
            }

            $result['changed'] = true;

            return $result;
        });
    }

    /**
     * Legacy "Verified Lowest PNEC - Settings" (adminVerified.php): the stored vote total of every active Lowest PNEC
     * row of the matrices 1-7 that has votes becomes the sum of its visible votes in the same matrix. Rows without votes
     * stay unchanged. Matrices 8-13 are left out (Martin, 2026-11-30): they are bulk imports whose two default votes of 1
     * would add up to 2 and make about 3 150 substances "verified" (sum > 1).
     *
     * @return array{checked: int, changed: int, examples: list<array{lowest_id: int, before: ?int, after: int}>}
     */
    public function recalculateVoteTotals(User $user): array
    {
        if (! $user->hasAnyRole(self::SUPER_ADMIN_ROLES)) {
            abort(403, 'Only a super administrator can recalculate the vote totals.');
        }

        $totals = <<<'SQL'
            WITH v AS (
                SELECT 'pnec:'||norman_pnec_id AS k, type_matrix::text AS m, SUM(key_value)::int AS s
                FROM ecotox_vote_lowest WHERE deleted_at IS NULL AND COALESCE(norman_pnec_id, '') <> '' GROUP BY 1, 2
                UNION ALL
                SELECT 'der:'||der_id, type_matrix::text, SUM(key_value)::int
                FROM ecotox_vote_lowest WHERE deleted_at IS NULL AND COALESCE(der_id, '') <> '' GROUP BY 1, 2
                UNION ALL
                SELECT 'calc:'||lowesta_id, type_matrix::text, SUM(key_value)::int
                FROM ecotox_vote_lowest WHERE deleted_at IS NULL AND COALESCE(lowesta_id, '') <> '' GROUP BY 1, 2
            ),
            t AS (
                SELECT l.id, l.lowest_id, l.lowest_sum_vote AS before, v.s AS after
                FROM ecotox_lowestpnec_main l
                JOIN v ON v.k = 'pnec:'||l.norman_pnec_id AND v.m = l.lowest_matrix
                WHERE l.deleted_at IS NULL AND l.lowest_active = 1 AND l.lowest_matrix IN ('1', '2', '3', '4', '5', '6', '7') AND COALESCE(l.norman_pnec_id, '') <> ''
                UNION ALL
                SELECT l.id, l.lowest_id, l.lowest_sum_vote, v.s
                FROM ecotox_lowestpnec_main l
                JOIN v ON v.k = 'der:'||l.der_id AND v.m = l.lowest_matrix
                WHERE l.deleted_at IS NULL AND l.lowest_active = 1 AND l.lowest_matrix IN ('1', '2', '3', '4', '5', '6', '7') AND COALESCE(l.norman_pnec_id, '') = '' AND COALESCE(l.der_id, '') <> ''
                UNION ALL
                SELECT l.id, l.lowest_id, l.lowest_sum_vote, v.s
                FROM ecotox_lowestpnec_main l
                JOIN v ON v.k = 'calc:'||l.lowesta_id AND v.m = l.lowest_matrix
                WHERE l.deleted_at IS NULL AND l.lowest_active = 1 AND l.lowest_matrix IN ('1', '2', '3', '4', '5', '6', '7') AND COALESCE(l.norman_pnec_id, '') = '' AND COALESCE(l.der_id, '') = '' AND COALESCE(l.lowesta_id, '') <> ''
            )
            SQL;

        return DB::transaction(function () use ($totals): array {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_NAME]);

            $checked = (int) DB::selectOne($totals.' SELECT COUNT(*) AS n FROM t')->n;
            $examples = array_map(
                fn (object $r): array => ['lowest_id' => (int) $r->lowest_id, 'before' => $r->before === null ? null : (int) $r->before, 'after' => (int) $r->after],
                DB::select($totals.' SELECT lowest_id, before, after FROM t WHERE before IS DISTINCT FROM after ORDER BY lowest_id LIMIT 20')
            );
            $changed = DB::affectingStatement(
                $totals.' UPDATE ecotox_lowestpnec_main m SET lowest_sum_vote = t.after, updated_at = now() FROM t WHERE m.id = t.id AND t.before IS DISTINCT FROM t.after'
            );

            return ['checked' => $checked, 'changed' => $changed, 'examples' => array_values($examples)];
        });
    }

    private function assertRole(?User $user): void
    {
        if ($user === null || ! $user->hasAnyRole(self::ROLES)) {
            abort(403, 'Only Ecotox editors can vote for the Lowest PNEC.');
        }
    }

    private function validMatrix(int $matrix): bool
    {
        return $matrix >= 1 && $matrix <= 4;
    }

    private function substanceId(int $susId): ?int
    {
        $id = DB::table('susdat_substances')->where('code', str_pad((string) $susId, 8, '0', STR_PAD_LEFT))->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * The candidates of the block: key => type, id and the record (legacy der + pnec + calc UNION).
     *
     * @return array<string, array{type: string, id: string, record: object}>
     */
    private function candidates(int $substanceId, int $matrix): array
    {
        $habitats = [];
        foreach (EcotoxQualityController::BLOCKS as $block) {
            if ($block['matrix'] === $matrix) {
                $habitats = $block['habitats'];
            }
        }

        $candidates = [];

        $derivations = DB::table('ecotox_derivation')
            ->whereNull('deleted_at')
            ->where('substance_id', $substanceId)
            ->where('vote_matrix', (string) $matrix)
            ->where('der_active', 1)
            ->orderBy('der_id')
            ->get();
        foreach ($derivations as $record) {
            $candidates[self::key('der', $record->der_id)] = ['type' => 'der', 'id' => (string) $record->der_id, 'record' => $record];
        }

        $pnecs = DB::table('ecotox_pnec3')
            ->where('substance_id', $substanceId)
            ->whereIn('matrix_habitat', $habitats)
            ->where('use_study', 'Y')
            ->orderBy('norman_pnec_id')
            ->get();
        foreach ($pnecs as $record) {
            $candidates[self::key('pnec', $record->norman_pnec_id)] = ['type' => 'pnec', 'id' => (string) $record->norman_pnec_id, 'record' => $record];
        }

        $calculated = DB::table('ecotox_lowestpnec_add')
            ->whereNull('deleted_at')
            ->where('substance_id', $substanceId)
            ->where('lowesta_matrix', (string) $matrix)
            ->where('lowesta_active', 1)
            ->orderBy('lowesta_id')
            ->get();
        foreach ($calculated as $record) {
            $candidates[self::key('calc', $record->lowesta_id)] = ['type' => 'calc', 'id' => (string) $record->lowesta_id, 'record' => $record];
        }

        return $candidates;
    }

    /**
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     * @return array{sums: array<string, int>, byUser: array<int, array<string, int>>}
     */
    private function votesOf(array $candidates, int $matrix): array
    {
        $ids = ['der' => [], 'pnec' => [], 'calc' => []];
        foreach ($candidates as $candidate) {
            $ids[$candidate['type']][] = $candidate['id'];
        }

        $sums = [];
        $byUser = [];
        foreach (self::ID_COLUMNS as $type => $column) {
            if ($ids[$type] === []) {
                continue;
            }

            $rows = DB::table('ecotox_vote_lowest')
                ->whereNull('deleted_at')
                ->where('type_matrix', $matrix)
                ->whereIn($column, $ids[$type])
                ->get([$column.' as candidate', 'user_id', 'key_value']);

            foreach ($rows as $row) {
                $key = self::key($type, $row->candidate);
                $value = (int) $row->key_value;
                $sums[$key] = ($sums[$key] ?? 0) + $value;
                $byUser[(int) $row->user_id][$key] = ($byUser[(int) $row->user_id][$key] ?? 0) + $value;
            }
        }

        return ['sums' => $sums, 'byUser' => $byUser];
    }

    /**
     * @param  array<string, int|string>  $votes
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     * @return array<string, int>
     */
    private function validatedVotes(array $votes, array $candidates): array
    {
        $errors = [];
        $clean = [];
        $used = [];

        if ($votes === []) {
            $errors[] = 'No vote was sent.';
        }

        foreach ($votes as $key => $value) {
            $key = (string) $key;
            if (! isset($candidates[$key])) {
                $errors[] = "'{$key}' is not a candidate of this block.";

                continue;
            }

            $text = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : '');
            if (! in_array($text, ['0', '1', '2', '3'], true)) {
                $errors[] = "The vote of '{$key}' has to be 0, 1, 2 or 3.";

                continue;
            }

            $number = (int) $text;
            if ($number !== 0 && isset($used[$number])) {
                $errors[] = "{$number} has already been used!";

                continue;
            }

            $used[$number] = true;
            $clean[$key] = $number;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['votes' => array_values(array_unique($errors))]);
        }

        return $clean;
    }

    /**
     * A re-vote: the user's old visible rows of these candidates and this matrix are soft-deleted, the new ones inserted.
     * Every vote is stored, 0 too; exactly one of the three id columns is set.
     *
     * @param  array<string, int>  $votes
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     */
    private function storeVotes(User $user, int $matrix, array $votes, array $candidates, CarbonImmutable $now): void
    {
        $byType = ['der' => [], 'pnec' => [], 'calc' => []];
        foreach (array_keys($votes) as $key) {
            $byType[$candidates[$key]['type']][] = $candidates[$key]['id'];
        }

        foreach (self::ID_COLUMNS as $type => $column) {
            if ($byType[$type] === []) {
                continue;
            }

            DB::table('ecotox_vote_lowest')
                ->whereNull('deleted_at')
                ->where('user_id', $user->id)
                ->where('type_matrix', $matrix)
                ->whereIn($column, $byType[$type])
                ->update(['deleted_at' => $now, 'updated_at' => $now]);
        }

        $rows = [];
        foreach ($votes as $key => $value) {
            $rows[] = $this->idColumns($candidates[$key]) + [
                'type_matrix' => $matrix,
                'user_id' => $user->id,
                'key_value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('ecotox_vote_lowest')->insert($rows);
    }

    /**
     * @param  array{type: string, id: string, record: object}  $candidate
     * @return array{der_id: ?string, norman_pnec_id: ?string, lowesta_id: ?string}
     */
    private function idColumns(array $candidate): array
    {
        $columns = ['der_id' => null, 'norman_pnec_id' => null, 'lowesta_id' => null];
        $columns[self::ID_COLUMNS[$candidate['type']]] = $candidate['id'];

        return $columns;
    }

    /**
     * @param  array{sum: int, keys: list<string>}  $result
     * @param  array<string, int>  $votes
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     */
    private function saveWinner(User $user, int $susId, int $substanceId, int $matrix, array $result, array $votes, array $candidates, CarbonImmutable $now): int
    {
        $candidate = $candidates[$result['keys'][0]];
        $data = $this->winnerData($candidate);

        $lowestId = $this->insertMain($user, $susId, $substanceId, $matrix, $candidate, $data, $result['sum'], true, $now);

        DB::table('ecotox_lowestpnec_main')
            ->whereNull('deleted_at')
            ->where('sus_id', $susId)
            ->where('lowest_matrix', (string) $matrix)
            ->where('lowest_id', '<>', $lowestId)
            ->update(['lowest_active' => 0, 'lowest_color' => 2, 'updated_at' => $now]);

        $this->archiveVotes($lowestId, $votes, $candidates, $now);

        if ($matrix === 1) {
            $this->insertCalculated($user, $susId, $substanceId, $lowestId, $data, $now);
        }

        $this->writeValuesRow($susId, $substanceId, $now);

        return $lowestId;
    }

    /**
     * Legacy tie: every tied candidate becomes an inactive grey history row and nothing else is chosen.
     *
     * @param  array{sum: int, keys: list<string>}  $result
     * @param  array<string, int>  $votes
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     */
    private function saveTie(User $user, int $susId, int $substanceId, int $matrix, array $result, array $votes, array $candidates, CarbonImmutable $now): int
    {
        $newIds = [];
        foreach ($result['keys'] as $key) {
            $candidate = $candidates[$key];
            $newIds[] = $this->insertMain($user, $susId, $substanceId, $matrix, $candidate, $this->winnerData($candidate), $result['sum'], false, $now);
        }

        DB::table('ecotox_lowestpnec_main')
            ->whereNull('deleted_at')
            ->where('sus_id', $susId)
            ->where('lowest_matrix', (string) $matrix)
            ->whereNotIn('lowest_id', $newIds)
            ->update(['lowest_active' => 0, 'lowest_color' => 2, 'updated_at' => $now]);

        foreach ($newIds as $newId) {
            $this->archiveVotes($newId, $votes, $candidates, $now);
        }

        if ($matrix === 1) {
            DB::table('ecotox_lowestpnec_main')
                ->whereNull('deleted_at')
                ->where('sus_id', $susId)
                ->whereIn('lowest_matrix', ['2', '3', '4'])
                ->where('lowest_active', 1)
                ->update(['lowest_active' => 0, 'lowest_color' => 2, 'updated_at' => $now]);

            DB::table('ecotox_lowestpnec_add')
                ->whereNull('deleted_at')
                ->where('sus_id', $susId)
                ->whereIn('lowesta_matrix', ['2', '3', '4'])
                ->where('lowesta_active', 1)
                ->update(['lowesta_active' => 0, 'updated_at' => $now]);
        }

        return $newIds[0];
    }

    /**
     * The fields of the winner's record that go into the Lowest PNEC row (legacy AJ:296-376).
     *
     * @param  array{type: string, id: string, record: object}  $candidate
     * @return array{type: ?string, institution: string, endpoint: string, af: string, value: float, method: ?string, base_name: string, base_id: string}
     */
    private function winnerData(array $candidate): array
    {
        $r = $candidate['record'];

        if ($candidate['type'] === 'calc') {
            return [
                'type' => $r->lowesta_pnec_type,
                'institution' => (string) $r->lowesta_institution,
                'endpoint' => (string) $r->lowesta_test_endpoint,
                'af' => (string) $r->lowesta_AF,
                'value' => (float) $r->lowesta_pnec_value,
                'method' => $r->lowesta_derivation_method,
                'base_name' => (string) $r->base_name,
                'base_id' => (string) $r->base_id,
            ];
        }

        $endpoint = '<i>'.$r->scientific_name.'</i><br>'.$r->endpoint.'|'.$r->duration.'|'.$r->effect_measurement;
        $af = trim((string) $r->AF);

        if ($candidate['type'] === 'der') {
            $concentration = $r->der_concentration;
            $value = $af !== '' && is_numeric($af) && (float) $af != 0.0 && is_numeric($concentration)
                ? (float) $concentration / (float) $af
                : 0.0;

            return [
                'type' => $r->pnec_type,
                'institution' => '',
                'endpoint' => $endpoint,
                'af' => (string) $r->AF,
                'value' => $value,
                'method' => $r->derivation_method,
                'base_name' => 'ecotox_id',
                'base_id' => (string) $r->ecotox_id,
            ];
        }

        return [
            'type' => $r->pnec_type,
            'institution' => (string) $r->institution,
            'endpoint' => $endpoint,
            'af' => (string) $r->AF,
            'value' => is_numeric($r->value) ? (float) $r->value : 0.0,
            'method' => $r->derivation_method,
            'base_name' => 'norman_pnec_id',
            'base_id' => (string) $r->norman_pnec_id,
        ];
    }

    /**
     * @param  array{type: string, id: string, record: object}  $candidate
     * @param  array{type: ?string, institution: string, endpoint: string, af: string, value: float, method: ?string, base_name: string, base_id: string}  $data
     */
    private function insertMain(User $user, int $susId, int $substanceId, int $matrix, array $candidate, array $data, int $sum, bool $active, CarbonImmutable $now): int
    {
        $lowestId = 1 + (int) DB::table('ecotox_lowestpnec_main')->max('lowest_id');

        $ids = ['der_id' => '', 'norman_pnec_id' => '', 'lowesta_id' => ''];
        $ids[self::ID_COLUMNS[$candidate['type']]] = $candidate['id'];

        DB::table('ecotox_lowestpnec_main')->insert($ids + [
            'lowest_id' => $lowestId,
            'lowest_matrix' => (string) $matrix,
            'sus_id' => $susId,
            'sus_id_origin' => $susId,
            'substance_id' => $substanceId,
            'lowest_pnec_type' => $data['type'],
            'lowest_institution' => $data['institution'],
            'lowest_test_endpoint' => $data['endpoint'],
            'lowest_AF' => $data['af'],
            'lowest_pnec_value' => $data['value'],
            'lowest_derivation_method' => $data['method'],
            'lowest_editor' => $user->id,
            'lowest_active' => $active ? 1 : 0,
            'lowest_color' => $active ? 1 : 2,
            'lowest_year' => $now,
            'lowest_pnec' => 0,
            'lowest_base_name' => $data['base_name'],
            'lowest_base_id' => $data['base_id'],
            'lowest_sum_vote' => $sum,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $lowestId;
    }

    /**
     * One archive row per submitted vote (legacy ecotox_vote_lowest_add).
     *
     * @param  array<string, int>  $votes
     * @param  array<string, array{type: string, id: string, record: object}>  $candidates
     */
    private function archiveVotes(int $lowestId, array $votes, array $candidates, CarbonImmutable $now): void
    {
        $rows = [];
        foreach ($votes as $key => $value) {
            $rows[] = $this->idColumns($candidates[$key]) + [
                'lowest_id' => $lowestId,
                'key_value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('ecotox_vote_lowest_add')->insert($rows);
    }

    /**
     * Freshwater winner: the calculated candidates of marine water, sediment and biota (legacy AJ:409-466), the older
     * active calculated rows of the substance are deactivated.
     *
     * @param  array{type: ?string, institution: string, endpoint: string, af: string, value: float, method: ?string, base_name: string, base_id: string}  $data
     */
    private function insertCalculated(User $user, int $susId, int $substanceId, int $lowestId, array $data, CarbonImmutable $now): void
    {
        [$koc, $bcf] = KocBcfReader::forSubstanceId($substanceId);
        $value = $data['value'];
        $af = $data['af'];

        $marineAf = is_numeric($af) && (int) $af !== 0 ? EcotoxNumberFormat::csv(10 * (float) $af) : $af;

        $calculated = [
            2 => ['PNECmarine AF', 'add AF of 10', $marineAf, $value / 10],
            3 => [
                'PNECsed (dw) Koc', 'PNECfw*2.6*(0.615+0.019*Koc)',
                $koc === null ? '' : EcotoxNumberFormat::csv($koc),
                $value * 2.6 * (0.615 + 0.019 * ($koc ?? 0.0)),
            ],
            4 => [
                'PNECbio (dw) BCF', 'PNECfw*BCF',
                $bcf === null ? '' : EcotoxNumberFormat::csv($bcf),
                $value * ($bcf ?? 0.0),
            ],
        ];

        $nextId = 1 + (int) DB::table('ecotox_lowestpnec_add')->max('lowesta_id');
        $newIds = [];
        foreach ($calculated as $matrix => [$pnecType, $justification, $calculatedAf, $calculatedValue]) {
            DB::table('ecotox_lowestpnec_add')->insert([
                'lowesta_id' => $nextId,
                'lowesta_matrix' => (string) $matrix,
                'sus_id' => $susId,
                'lowest_id' => $lowestId,
                'lowesta_pnec_type' => $pnecType,
                'lowesta_institution' => 'NORMAN',
                'lowesta_test_endpoint' => $data['endpoint'],
                'lowesta_justification' => $justification,
                'lowesta_AF' => $calculatedAf,
                'lowesta_pnec_value' => $calculatedValue,
                'lowesta_derivation_method' => $data['method'],
                'lowesta_editor' => $user->id,
                'lowesta_active' => 1,
                'lowesta_year' => $now,
                'base_name' => $data['base_name'],
                'base_id' => $data['base_id'],
                'substance_id' => $substanceId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $newIds[] = $nextId++;
        }

        DB::table('ecotox_lowestpnec_add')
            ->whereNull('deleted_at')
            ->where('sus_id', $susId)
            ->whereIn('lowesta_matrix', ['2', '3', '4'])
            ->where('lowesta_active', 1)
            ->whereNotIn('lowesta_id', $newIds)
            ->update(['lowesta_active' => 0, 'updated_at' => $now]);
    }

    /**
     * Writes the slots 1-7 of the Lowest PNEC values row (created when missing); slots 8-13 are never touched.
     */
    private function writeValuesRow(int $susId, int $substanceId, CarbonImmutable $now): void
    {
        $computed = $this->recomputeValues($susId);

        $columns = ['lowest_exp_pred' => $computed['exp_pred'], 'substance_id' => $substanceId, 'updated_at' => $now];
        foreach ($computed['values'] as $slot => $value) {
            $columns['lowest_pnec_value_'.$slot] = $value;
            $columns['lowest_exp_pred_'.$slot] = $computed['flags'][$slot];
        }
        foreach ($computed['dates'] as $slot => $date) {
            $columns['lowest_date_'.$slot] = $date;
        }

        $exists = DB::table('ecotox_lowest_pnec')->where('sus_id', $susId)->exists();
        if ($exists) {
            DB::table('ecotox_lowest_pnec')->where('sus_id', $susId)->update($columns);
        } else {
            DB::table('ecotox_lowest_pnec')->insert($columns + ['sus_id' => $susId, 'created_at' => $now]);
        }
    }

    /**
     * Matrices 8-13: only the slot of the matrix is written (value, date, flag); the values row is created when missing.
     */
    private function writeSingleSlot(int $susId, ?int $substanceId, int $matrix, object $row, CarbonImmutable $now): void
    {
        $value = (float) $row->lowest_pnec_value;
        $rounded = $value == 0.0 ? 0.0 : (float) str_replace(' ', '', EcotoxNumberFormat::legacyRound($value));
        $predicted = in_array($row->lowest_pnec_type, ['P-PNEC', 'P-PNEC pred'], true);

        $columns = [
            'lowest_pnec_value_'.$matrix => $rounded,
            'lowest_date_'.$matrix => $row->lowest_year === null ? null : CarbonImmutable::parse($row->lowest_year)->format('Y-m-d H:i:s'),
            'lowest_exp_pred_'.$matrix => $value == 0.0 ? 0 : ($predicted ? 2 : 1),
            'updated_at' => $now,
        ];

        if (DB::table('ecotox_lowest_pnec')->where('sus_id', $susId)->exists()) {
            DB::table('ecotox_lowest_pnec')->where('sus_id', $susId)->update($columns);
        } else {
            DB::table('ecotox_lowest_pnec')->insert($columns + ['sus_id' => $susId, 'substance_id' => $substanceId, 'created_at' => $now]);
        }
    }
}
