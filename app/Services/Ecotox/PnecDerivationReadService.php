<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the legacy PNEC derivation page (derivationIndex.php, inc/functionsForm.php).
 */
class PnecDerivationReadService
{
    /**
     * Substances with at least one used study record (legacy derivationIndex.php:33-65).
     */
    public function substances(?string $search, bool $onlyNew, int $userId, int $perPage = 30): LengthAwarePaginator
    {
        $query = DB::table('susdat_substances as s')
            ->join('ecotox_main_3 as m', 'm.substance_id', '=', 's.id')
            ->whereRaw("LOWER(RTRIM(m.use_study)) = 'y'")
            ->groupBy('s.id', 's.code', 's.name', 's.cas_number')
            ->orderBy('s.name')
            ->orderBy('s.id')
            ->select('s.id', 's.code', 's.name', 's.cas_number')
            ->selectRaw('COUNT(*) as records');

        $term = mb_strtolower(trim((string) $search));
        if (mb_strlen($term) >= 3) {
            $like = '%'.addcslashes($term, '\\%_').'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->whereRaw('LOWER(s.name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(s.cas_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(TRIM(s.code)) LIKE ?', [$like])
                    ->orWhereRaw("LOWER('NS' || TRIM(s.code)) LIKE ?", [$like]);
            });
        }

        if ($onlyNew) {
            $query->where(function (Builder $q) use ($userId): void {
                foreach (PnecDerivationBlock::cases() as $block) {
                    $q->orWhere(function (Builder $b) use ($block, $userId): void {
                        $this->applyBlockFilter($b, $block, 'm', true);
                        $b->whereNotExists(function (Builder $v) use ($block, $userId): void {
                            $v->select(DB::raw('1'))
                                ->from('ecotox_vote as v')
                                ->whereColumn('v.ecotox_id', 'm.ecotox_id')
                                ->where('v.user_id', $userId)
                                ->where('v.type_matrix', $block->typeMatrix())
                                ->whereNull('v.deleted_at');
                        });
                    });
                }
            });
        }

        return $query->paginate($perPage)->withQueryString()->through(fn (object $row): array => [
            'substance_id' => (int) $row->id,
            'code' => 'NS'.trim((string) $row->code),
            'name' => (string) $row->name,
            'cas' => $row->cas_number,
            'records' => (int) $row->records,
        ]);
    }

    /**
     * @return array{substance_id: int, code: string, name: string, cas: ?string}|null
     */
    public function substance(int $substanceId): ?array
    {
        $row = DB::table('susdat_substances as s')
            ->where('s.id', $substanceId)
            ->whereExists(function (Builder $q): void {
                $q->select(DB::raw('1'))
                    ->from('ecotox_main_3 as m')
                    ->whereColumn('m.substance_id', 's.id')
                    ->whereRaw("LOWER(RTRIM(m.use_study)) = 'y'");
            })
            ->select('s.id', 's.code', 's.name', 's.cas_number')
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'substance_id' => (int) $row->id,
            'code' => 'NS'.trim((string) $row->code),
            'name' => (string) $row->name,
            'cas' => $row->cas_number,
        ];
    }

    /**
     * The four blocks of one substance for one user.
     *
     * @return array<int, array{block: PnecDerivationBlock, records: list<array<string, mixed>>, complete: bool, hasOwnVote: bool, derivations: list<array<string, mixed>>, derivationOptions: array<int, int>, otherVotes: array<string, array<int, string>>}>
     */
    public function blocks(int $substanceId, int $userId): array
    {
        $out = [];
        foreach (PnecDerivationBlock::cases() as $block) {
            $out[$block->value] = $this->block($block, $substanceId, $userId);
        }

        return $out;
    }

    /**
     * Port of round_sigfigs() (legacy inc/functions.php:1936) for display.
     */
    public function legacyRound(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '';
        }

        $number = (float) $value;
        $decimals = match (true) {
            $number >= 100 => 0,
            $number >= 10 => 1,
            $number >= 0.1 => 2,
            $number >= 0.01 => 3,
            $number >= 0.001 => 4,
            $number >= 0.0001 => 5,
            $number >= 0.00001 => 6,
            $number >= 0.000001 => 7,
            $number >= 0.0000001 => 8,
            $number >= 0.00000001 => 9,
            $number >= 0.000000001 => 10,
            $number >= 0.0000000001 => 11,
            $number >= 0.00000000001 => 12,
            $number >= 0.000000000001 => 13,
            default => null,
        };

        if ($decimals !== null) {
            $number = round($number, $decimals);
        }

        return $this->plainDecimal($number);
    }

    /**
     * @return array{block: PnecDerivationBlock, records: list<array<string, mixed>>, complete: bool, hasOwnVote: bool, derivations: list<array<string, mixed>>, derivationOptions: array<int, int>, otherVotes: array<string, array<int, string>>}
     */
    private function block(PnecDerivationBlock $block, int $substanceId, int $userId): array
    {
        $recordQuery = DB::table('ecotox_main_3 as m')
            ->where('m.substance_id', $substanceId);
        $this->applyBlockFilter($recordQuery, $block, 'm', true);
        $rows = $recordQuery
            ->select([
                'm.ecotox_id', 'm.matrix_habitat', 'm.taxonomic_group', 'm.scientific_name', 'm.endpoint', 'm.duration',
                'm.effect', 'm.effect_measurement', 'm.test_type', 'm.ph', 'm.concentration_qualifier',
                'm.concentration_value', 'm.measured_or_nominal', 'm.reliability_study',
                'm.existing_rational_reliability', 'm.reliability_score', 'm.institution_study', 'm.reference_id',
                'm.exposure_regime', 'm.test_item', 'm.purity',
            ])
            ->orderByRaw("CASE WHEN m.ecotox_id ~ '^[0-9]{1,18}$' THEN m.ecotox_id::bigint END")
            ->orderBy('m.ecotox_id')
            ->get();

        $ids = $rows->pluck('ecotox_id')->all();
        $ownVotes = $this->ownVotes($ids, $userId, $block->typeMatrix());
        $references = $this->references($ids);

        $records = [];
        foreach ($rows as $row) {
            $id = (string) $row->ecotox_id;
            $records[] = [
                'ecotox_id' => $id,
                'matrix_habitat' => $row->matrix_habitat,
                'taxonomic_group' => $row->taxonomic_group,
                'scientific_name' => $row->scientific_name,
                'endpoint' => $row->endpoint,
                'duration' => $row->duration,
                'effect' => $row->effect,
                'effect_measurement' => $row->effect_measurement,
                'test_type' => $row->test_type,
                'ph' => $row->ph,
                'concentration_qualifier' => $row->concentration_qualifier,
                'concentration_value' => $row->concentration_value,
                'concentration_display' => $this->legacyRound($row->concentration_value),
                'measured_or_nominal' => $row->measured_or_nominal,
                'reliability_study' => $row->reliability_study,
                'existing_rational_reliability' => $row->existing_rational_reliability,
                'reliability_score' => $row->reliability_score,
                'institution_study' => $row->institution_study,
                'reference_id' => $row->reference_id,
                'exposure_regime' => $row->exposure_regime,
                'test_item' => $row->test_item,
                'purity' => $row->purity,
                'own_vote' => $ownVotes[$id] ?? null,
                'reference' => $references[$id] ?? null,
            ];
        }

        $count = count($records);
        $voted = count(array_filter($records, fn (array $r): bool => $r['own_vote'] !== null));

        $options = $this->derivationOptions($block, $substanceId);

        return [
            'block' => $block,
            'records' => $records,
            'complete' => $count > 0 && $voted === $count,
            'hasOwnVote' => $voted > 0,
            'derivations' => $this->derivations($block, $substanceId, $userId),
            'derivationOptions' => $options,
            'otherVotes' => $this->otherVotes(array_values($options)),
        ];
    }

    /**
     * Legacy pnecDerivationWhere(): target type, compartment, used study and (optionally) a non-empty test type.
     */
    private function applyBlockFilter(Builder $query, PnecDerivationBlock $block, string $alias, bool $withTestType): void
    {
        $query->whereRaw("LOWER(RTRIM({$alias}.use_study)) = 'y'")
            ->whereIn(DB::raw("LOWER({$alias}.acute_or_chronic)"), $block->recordTargetTypes())
            ->whereIn(DB::raw("LOWER({$alias}.matrix_habitat)"), $block->recordCompartments())
            ->when($withTestType, fn (Builder $q) => $q->whereNotNull("{$alias}.test_type")->where("{$alias}.test_type", '<>', ''));
    }

    /**
     * @param  list<string>  $ecotoxIds
     * @return array<string, string>
     */
    private function ownVotes(array $ecotoxIds, int $userId, int $typeMatrix): array
    {
        if ($ecotoxIds === []) {
            return [];
        }

        $votes = [];
        $rows = DB::table('ecotox_vote')
            ->whereIn('ecotox_id', $ecotoxIds)
            ->where('user_id', $userId)
            ->where('type_matrix', $typeMatrix)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['ecotox_id', 'key_value']);
        foreach ($rows as $row) {
            $votes[(string) $row->ecotox_id] ??= (string) $row->key_value;
        }

        return $votes;
    }

    /**
     * @param  list<string>  $ecotoxIds
     * @return array<string, array{authors: ?string, year_publication: ?int, study_title: ?string, bibliographic_source: ?string}>
     */
    private function references(array $ecotoxIds): array
    {
        if ($ecotoxIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('ecotox_main_harmonised')
            ->whereIn('ecotox_id', $ecotoxIds)
            ->get(['ecotox_id', 'authors', 'year_publication', 'study_title', 'bibliographic_source']);
        foreach ($rows as $row) {
            $out[(string) $row->ecotox_id] ??= [
                'authors' => $row->authors,
                'year_publication' => $row->year_publication === null ? null : (int) $row->year_publication,
                'study_title' => $row->study_title,
                'bibliographic_source' => $row->bibliographic_source,
            ];
        }

        return $out;
    }

    private function derivationQuery(PnecDerivationBlock $block, int $substanceId): Builder
    {
        return DB::table('ecotox_derivation as d')
            ->whereNull('d.deleted_at')
            ->where('d.vote_matrix', (string) $block->typeMatrix())
            ->whereIn(DB::raw('LOWER(d.acute_or_chronic)'), $block->derivationTargetTypes())
            ->where('d.substance_id', $substanceId);
    }

    /**
     * Legacy pnecDerivationTableSelect(): der_order => der_id, a later der_id overwrites an earlier one.
     *
     * @return array<int, int>
     */
    private function derivationOptions(PnecDerivationBlock $block, int $substanceId): array
    {
        $options = [];
        $rows = $this->derivationQuery($block, $substanceId)
            ->orderBy('d.der_id')
            ->get(['d.der_id', 'd.der_order']);
        foreach ($rows as $row) {
            $options[(int) $row->der_order] = (int) $row->der_id;
        }
        ksort($options);

        return $options;
    }

    /**
     * @param  list<int>  $derIds
     * @return array<string, array<int, string>>
     */
    private function otherVotes(array $derIds): array
    {
        if ($derIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('ecotox_vote_add')
            ->whereIn('der_id', $derIds)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['ecotox_id', 'der_id', 'key_value']);
        foreach ($rows as $row) {
            $out[(string) $row->ecotox_id][(int) $row->der_id] = (string) ($row->key_value ?? '');
        }

        return $out;
    }

    /**
     * Legacy pnecDerivationTableBodyVote() lines 1039-1203, read-only.
     *
     * @return list<array<string, mixed>>
     */
    private function derivations(PnecDerivationBlock $block, int $substanceId, int $userId): array
    {
        $rows = $this->derivationQuery($block, $substanceId)
            ->leftJoin('users as u', 'u.id', '=', 'd.der_editor')
            ->where(function (Builder $q) use ($userId): void {
                $q->where('d.der_save', 1)->orWhere('d.der_editor', $userId);
            })
            ->orderBy('d.der_id')
            ->get(['d.*', 'u.first_name', 'u.last_name']);

        $ecotoxIds = $rows->pluck('ecotox_id')->filter()->unique()->values()->all();
        $keyRecords = [];
        if ($ecotoxIds !== []) {
            $query = DB::table('ecotox_main_3 as m')
                ->where('m.substance_id', $substanceId)
                ->whereIn('m.ecotox_id', $ecotoxIds);
            $this->applyBlockFilter($query, $block, 'm', false);
            foreach ($query->get(['m.ecotox_id', 'm.concentration_value']) as $record) {
                $keyRecords[(string) $record->ecotox_id] ??= $record->concentration_value;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $isOwn = (int) $row->der_editor === $userId;
            $saved = (int) $row->der_save === 1;
            $keyValue = $keyRecords[(string) $row->ecotox_id] ?? null;
            $af = $this->numeric($row->AF);
            $derConcentration = $this->numeric($row->der_concentration);
            $keyConcentration = $this->numeric($keyValue);

            if ($derConcentration !== null && $derConcentration != 0.0 && $af !== null && $af != 0.0) {
                $pnec = $this->legacyRound($derConcentration / $af);
            } elseif ($keyConcentration !== null && $keyConcentration != 0.0 && $af !== null && $af != 0.0) {
                $pnec = $this->legacyRound($keyConcentration / $af);
            } else {
                $pnec = '';
            }

            $out[] = [
                'der_id' => (int) $row->der_id,
                'der_order' => (int) $row->der_order,
                'pnec_type' => $row->pnec_type,
                'scientific_name' => $row->scientific_name,
                'endpoint' => $row->endpoint,
                'duration' => $row->duration,
                'effect_measurement' => $row->effect_measurement,
                'effect_value_display' => $this->legacyRound($isOwn && ! $saved ? $keyValue : $row->der_concentration),
                'derivation_method' => $row->derivation_method,
                'af' => $row->AF,
                'justification' => $row->justification,
                'pnec_value_display' => $pnec,
                'editor_name' => trim($row->first_name.' '.$row->last_name),
                'date' => $row->der_date === null ? '' : date('d.m.Y H:i', (int) strtotime((string) $row->der_date)),
                'der_color' => (int) $row->der_color,
                'der_active' => (int) $row->der_active === 1,
                'der_save' => $saved,
                'is_own' => $isOwn,
                'ecotox_id' => $row->ecotox_id,
            ];
        }

        return $out;
    }

    private function numeric(mixed $value): ?float
    {
        return $value !== null && $value !== '' && is_numeric($value) ? (float) $value : null;
    }

    /**
     * Shortest round-trip representation of a float, never in E notation, with a space as thousands separator.
     */
    private function plainDecimal(float $number): string
    {
        $repr = (string) json_encode($number);
        $negative = str_starts_with($repr, '-');
        $repr = ltrim($repr, '-');

        if (stripos($repr, 'e') !== false) {
            [$mantissa, $exponent] = explode('e', strtolower($repr));
            $exponent = (int) $exponent;
            [$int, $frac] = array_pad(explode('.', $mantissa), 2, '');
            $digits = $int.$frac;
            $point = strlen($int) + $exponent;
            if ($point <= 0) {
                $repr = '0.'.str_repeat('0', -$point).$digits;
            } elseif ($point >= strlen($digits)) {
                $repr = $digits.str_repeat('0', $point - strlen($digits));
            } else {
                $repr = substr($digits, 0, $point).'.'.substr($digits, $point);
            }
        }

        [$int, $frac] = array_pad(explode('.', $repr), 2, '');
        $int = ltrim($int, '0');
        $int = $int === '' ? '0' : $int;
        $int = strrev(implode(' ', str_split(strrev($int), 3)));
        $frac = rtrim($frac, '0');
        $result = $frac === '' ? $int : $int.'.'.$frac;

        return ($negative && $result !== '0' ? '-' : '').$result;
    }
}
