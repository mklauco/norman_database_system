<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

/**
 * Pure port of the legacy PNEC derivation rules (no database access).
 *
 * Legacy sources: calcAF() (ecotox/inc/functions.php:864-1244), $cfgPNECder (inc/data.php:30-55),
 * the vote checks of pnecDerivationTableJS() (ecotox/inc/functionsForm.php:865-963),
 * checkUnique23() (ecotox/assets/js/cca_derivationShow.js:162) and the default pick
 * in ajaxPnecDerivation.php:358-370.
 *
 * Text comparisons follow MariaDB utf8mb4_unicode_ci as far as it matters here: case-insensitive and
 * trailing spaces ignored. COUNT(DISTINCT taxonomic_group) ignores NULL in SQL; legacy stored '' for empty
 * text, NDS 2.0 may hold NULL, so NULL is counted as '' (one distinct value).
 */
class PnecDerivationCalculator
{
    private const METHODS = ['-', 'Deterministic', 'Indicative', 'general SSD', 'specific SSD'];

    private const TROPHIC_GROUPS = ['algae', 'crustaceans', 'fish'];

    private const ACUTE_TEST_TYPES = ['experimental result'];

    private const ACUTE_JUSTIFICATION_FW = 'At least one short-term L(E)C50 from each of three trophic levels (i.e. base set)';

    /**
     * @param  list<array{ecotox_id:string, key_value:?string, taxonomic_group:?string, endpoint:?string, test_type:?string, matrix_habitat:?string}>  $voteRows  the ecotox_vote_add rows of one derivation (duplicates included, empty votes included) each joined to its ecotox_main_3 record
     * @return array{pnec_type:string, methods:list<string>, af:array<string, list<int>>, justification:array<string, array<int,string>>}
     */
    public function suggest(PnecDerivationBlock $block, array $voteRows): array
    {
        $af = array_fill_keys(self::METHODS, []);
        $justification = array_fill_keys(self::METHODS, []);
        $methods = [];
        $pnecType = '';

        $joined = array_values(array_filter($voteRows, fn (array $row): bool => $this->isRankVote($row['key_value'] ?? null)));
        $unique = [];
        foreach ($joined as $row) {
            $unique[$row['ecotox_id']] ??= $row;
        }
        $unique = array_values($unique);

        $trophicLevels = $this->countDistinctGroups(array_filter($joined, fn (array $r): bool => in_array($this->norm($r['taxonomic_group'] ?? null), self::TROPHIC_GROUPS, true)));

        if ($block->isAcute()) {
            $methods[] = $trophicLevels >= 3 ? 'Deterministic' : '-';

            $withTestType = array_filter($joined, fn (array $r): bool => in_array($this->norm($r['taxonomic_group'] ?? null), self::TROPHIC_GROUPS, true)
                && in_array($this->norm($r['test_type'] ?? null), self::ACUTE_TEST_TYPES, true));
            $freshwater = $block === PnecDerivationBlock::FreshwaterAcute;

            if ($this->countDistinctGroups($withTestType) >= 3) {
                $pnecType = $freshwater ? 'PNEC fw acute' : 'PNEC m acute';
            } else {
                $keyStudyType = null;
                foreach ($voteRows as $row) {
                    if ($this->isVote($row['key_value'] ?? null, '3')) {
                        $keyStudyType = $row['test_type'] ?? null;
                        break;
                    }
                }
                if ($keyStudyType === 'experimental result') {
                    $pnecType = $freshwater ? 'P-PNEC fwexp.' : 'P-PNEC mexp.';
                } else {
                    $qsar = array_filter($unique, fn (array $r): bool => $this->norm($r['test_type'] ?? null) === '(q)sar');
                    if (count($qsar) >= 1) {
                        $pnecType = $freshwater ? 'P-PNEC fwpred.' : 'P-PNEC mpred.';
                    }
                }
            }

            $lc50 = $this->countDistinctGroups(array_filter($unique, fn (array $r): bool => in_array($this->norm($r['endpoint'] ?? null), ['lc50', 'ec50'], true)));

            if ($freshwater) {
                if ($lc50 >= 3) {
                    $this->setDeterministic($af, $justification, [1000, 500, 100], [1000 => self::ACUTE_JUSTIFICATION_FW, 500 => '', 100 => '']);
                } else {
                    $this->setDeterministic($af, $justification, [0], [0 => '']);
                }
            } else {
                $marine = $this->marineGroups($unique);
                if ($lc50 >= 3 && $marine >= 2) {
                    $this->setDeterministic($af, $justification, [1000, 500, 100], [
                        1000 => 'Lowest short-term L(E)C50 from freshwater or saltwater representatives of three taxonomic groups (algae, crustaceans and fish) of three trophic levels, plus two additional marine taxonomic groups (e.g. echinoderms, molluscs)',
                        500 => '',
                        100 => '',
                    ]);
                } elseif ($lc50 >= 3 && $marine === 0) {
                    $this->setDeterministic($af, $justification, [10000, 20000, 5000], [
                        10000 => 'Lowest short-term L(E)C50 from freshwater or saltwater representatives of three taxonomic groups (algae, crustaceans and fish i.e. base set) of three trophic levels',
                        20000 => '',
                        5000 => '',
                    ]);
                } else {
                    $this->setDeterministic($af, $justification, [0], [0 => '']);
                }
            }
        } else {
            if ($trophicLevels >= 3) {
                $pnecType = $block === PnecDerivationBlock::FreshwaterChronic ? 'PNEC fw chronic' : 'PNEC m chronic';
                $methods[] = 'Deterministic';
            } else {
                $methods[] = '-';
            }

            $noec = $this->countDistinctGroups(array_filter($unique, fn (array $r): bool => $this->norm($r['endpoint'] ?? null) === 'noec'));
            $noecNotAlgae = $this->countDistinctGroups(array_filter($unique, fn (array $r): bool => $this->norm($r['endpoint'] ?? null) === 'noec'
                && $r['taxonomic_group'] !== null && $this->norm($r['taxonomic_group']) !== 'algae'));

            if ($block === PnecDerivationBlock::FreshwaterChronic) {
                if ($noec >= 3) {
                    $this->setDeterministic($af, $justification, [10, 20, 50], [
                        10 => 'Long-term results (e.g. EC10 or NOECs) from at least three species (normally fish, Daphnia and algae) representing three trophic levels',
                        20 => '',
                        50 => '',
                    ]);
                } elseif ($noec >= 2) {
                    $this->setDeterministic($af, $justification, [50, 100, 10], [
                        50 => 'Two long-term results (e.g. EC10 or NOECs) from species representing two trophic levels (fish and/or Daphnia and/or algae)',
                        100 => '',
                        10 => '',
                    ]);
                } elseif ($noecNotAlgae >= 1) {
                    $this->setDeterministic($af, $justification, [100, 500, 50], [
                        100 => 'One long-term EC10 or NOEC (either fish or Daphnia)',
                        500 => '',
                        50 => '',
                    ]);
                } else {
                    $this->setDeterministic($af, $justification, [0], [0 => '']);
                }
            } else {
                $marine = $this->marineGroups($unique);
                if ($noec >= 3 && $marine >= 2) {
                    $this->setDeterministic($af, $justification, [10, 50, 20], [
                        10 => 'Lowest long-term results (e.g. EC10 or NOEC) from three freshwater or saltwater species (normally algae and/or crustaceans and/or fish) representing three trophic levels + two long-term results from additional marine taxonomic groups (e.g. echinoderms, molluscs)',
                        50 => '',
                        20 => '',
                    ]);
                } elseif ($noec >= 2 && $marine >= 1) {
                    $this->setDeterministic($af, $justification, [50, 100, 10], [
                        50 => 'Two long-term results (e.g. EC10 or NOEC) from freshwater or saltwater species representing two trophic levels (algae and/or crustaceans and/or fish) plus one long-term result from an additional marine taxonomic group (e.g. echinoderms, molluscs)',
                        100 => '',
                        10 => '',
                    ]);
                } elseif ($noec >= 3 && $marine === 0) {
                    $this->setDeterministic($af, $justification, [100, 500, 50], [
                        100 => 'Lowest long-term results (e.g. EC10 or NOEC) from three freshwater or saltwater species (normally algae and/or crustaceans and/or fish) representing three trophic levels',
                        500 => '',
                        50 => '',
                    ]);
                } elseif ($noec >= 2 && $marine === 0) {
                    $this->setDeterministic($af, $justification, [500, 1000, 100], [
                        500 => 'Two long-term results (e.g. EC10 or NOEC) from freshwater or saltwater species representing two trophic levels (algae and/or crustaceans and/or fish)',
                        1000 => '',
                        10 => '',
                    ]);
                } elseif ($noecNotAlgae >= 1 && $marine === 0) {
                    $this->setDeterministic($af, $justification, [1000, 5000, 500], [
                        1000 => 'One long-term result (e.g. EC10 or NOEC) (from freshwater or saltwater crustacean reproduction or fish growth studies)',
                        5000 => '',
                        500 => '',
                    ]);
                } else {
                    $this->setDeterministic($af, $justification, [0], [0 => '']);
                }
            }
        }

        foreach ($voteRows as $row) {
            if ($this->norm($row['key_value'] ?? null) === 'i') {
                $methods[] = 'Indicative';
                $af['Indicative'] = [20, 50, 100];
                $justification['Indicative'] = [20 => '', 50 => '', 100 => ''];
                break;
            }
        }

        if ($this->countDistinctGroups($joined) >= 5 && count($joined) >= 8) {
            $methods[] = 'general SSD';
            $methods[] = 'specific SSD';
            $af['general SSD'] = [5, 10, 3, 2];
            $af['specific SSD'] = $af['general SSD'];
            $justification['general SSD'] = [5 => 'Species sensitivity distribution (SSD) method', 10 => '', 3 => '', 2 => ''];
            $justification['specific SSD'] = $justification['general SSD'];
        }

        return [
            'pnec_type' => $pnecType,
            'methods' => $methods,
            'af' => $af,
            'justification' => $justification,
        ];
    }

    /**
     * Legacy default pick (ajaxPnecDerivation.php:358-370): first method, its first AF, that AF's justification.
     * The option is active only when both a method and a non-zero AF exist.
     *
     * @param  array{pnec_type?:string, methods:list<string>, af:array<string, list<int>>, justification:array<string, array<int,string>>}  $suggestion
     * @return array{method:string, af:int, justification:string, active:bool}
     */
    public function defaults(array $suggestion): array
    {
        $method = $suggestion['methods'][0] ?? '';
        $af = (int) ($suggestion['af'][$method][0] ?? 0);
        $justification = (string) ($suggestion['justification'][$method][$af] ?? '');

        return [
            'method' => $method,
            'af' => $af,
            'justification' => $justification,
            'active' => $method !== '' && $af !== 0,
        ];
    }

    /**
     * Legacy vote checks. Only the messages of the first failing rule group are returned, in this order:
     * 1. a value other than I, N, 1, 2, 3 (one message);
     * 2. duplicates ("2 has already been used!" and/or "3 has already been used!");
     * 3. completeness: acute needs 3 non-empty votes, then the first missing of 1, 2, 3; chronic needs a 3.
     *
     * @param  array<string, ?string>  $votes  ecotox_id => vote ('' or null = no vote) for all records of the block
     * @return list<string>
     */
    public function validateVotes(PnecDerivationBlock $block, array $votes): array
    {
        $given = array_values(array_filter(array_map(fn (?string $v): string => (string) $v, $votes), fn (string $v): bool => $v !== ''));

        foreach ($given as $vote) {
            if (! in_array($vote, ['I', 'N', '1', '2', '3'], true)) {
                return ['Use only I, N, 1, 2 or 3!'];
            }
        }

        $errors = [];
        $counts = array_count_values($given);
        if (($counts['2'] ?? 0) > 1) {
            $errors[] = '2 has already been used!';
        }
        if (($counts['3'] ?? 0) > 1) {
            $errors[] = '3 has already been used!';
        }
        if ($errors !== []) {
            return $errors;
        }

        if ($block->isAcute()) {
            if (count($given) < 3) {
                return ['at least 3 votes (3, 2 and 1)'];
            }
            foreach (['1', '2', '3'] as $needed) {
                if (! isset($counts[$needed])) {
                    return ['missing vote '.$needed];
                }
            }

            return [];
        }

        return isset($counts['3']) ? [] : ['missing vote 3'];
    }

    public function pnecValue(mixed $concentration, mixed $af): ?float
    {
        if (! is_numeric($concentration) || ! is_numeric($af) || (float) $af === 0.0) {
            return null;
        }

        return (float) $concentration / (float) $af;
    }

    /**
     * @param  array<string, list<int>>  $af
     * @param  array<string, array<int, string>>  $justification
     * @param  list<int>  $afList
     * @param  array<int, string>  $texts
     */
    private function setDeterministic(array &$af, array &$justification, array $afList, array $texts): void
    {
        $af['Deterministic'] = $afList;
        $justification['Deterministic'] = $texts;
        $af['-'] = $afList;
        $justification['-'] = $texts;
    }

    /**
     * @param  list<array<string, mixed>>  $unique
     */
    private function marineGroups(array $unique): int
    {
        return $this->countDistinctGroups(array_filter($unique, fn (array $r): bool => $this->norm($r['matrix_habitat'] ?? null) === 'marine water'));
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function countDistinctGroups(iterable $rows): int
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$this->norm($row['taxonomic_group'] ?? null)] = true;
        }

        return count($groups);
    }

    private function norm(?string $value): string
    {
        return mb_strtolower(rtrim((string) $value));
    }

    /**
     * MariaDB `key_value IN (1,2,3)`: numeric comparison, leading number of the string counts, 'I', 'N', '' and NULL do not match.
     */
    private function isRankVote(?string $value): bool
    {
        return in_array($this->numericPrefix($value), [1.0, 2.0, 3.0], true);
    }

    private function isVote(?string $value, string $rank): bool
    {
        return $this->numericPrefix($value) === (float) $rank;
    }

    private function numericPrefix(?string $value): ?float
    {
        if ($value === null || ! preg_match('/^\s*[+-]?(\d+(\.\d*)?|\.\d+)/', $value, $m)) {
            return null;
        }

        return (float) $m[0];
    }
}
