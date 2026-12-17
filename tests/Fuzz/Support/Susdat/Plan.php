<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Tests\Fuzz\Support\Config;

/**
 * The approved case plan of the SUSDAT search fuzz test: 24 cases, each sent once to every field it applies to,
 * plus consistency cases and a configurable number of extra random cases. The verdict of every request (good,
 * bad, page, either) is decided here, before the request is sent, from what the field and the value mean.
 *
 * Case numbers: 1 category filter, 2 source filter, 3 substance filter, 4 every order column and direction,
 * 5 pages, 6 id that does not exist, 7 0 / -1 / 1.5, 8 huge number, 9 " 5" / "+5", 10 empty value and empty list,
 * 11 text instead of number, 12 JSON scalar instead of list, 13 nested and keyed list, 14 two searches at once,
 * 15 bad order column and direction, 16 bad page, 17 unicode digits, emoji and accents, 18 null byte, line breaks
 * and tabs, 19 100 000 characters, 20 % and _ in the substance box, 21 SQL injection strings, 22 script marker,
 * 23 URL and double encoding, 24 tampered Livewire component.
 */
final class Plan
{
    /**
     * @var array<string, array{flag: string, type: string, enc: string}>
     */
    public const LISTS = [
        'categoriesSearch' => ['flag' => 'searchCategory', 'type' => 'category', 'enc' => 'array'],
        'sourcesSearch' => ['flag' => 'searchSource', 'type' => 'source', 'enc' => 'json'],
        'substancesSearch' => ['flag' => 'searchSubstance', 'type' => 'substance', 'enc' => 'array'],
    ];

    /**
     * Fields that take part in the value-class cases 17, 18, 19, 21, 22 and 23.
     *
     * @var list<string>
     */
    public const SLOTS = ['categoriesSearch', 'sourcesSearch', 'substancesSearch', 'order_by_column', 'order_by_direction', 'page', 'searchSubstanceString', 'searchType', 'lw:search', 'lw:searchType'];

    private const ATTACK_CASES = [17, 18, 19, 21, 22, 23];

    private const SQLI = ['1 OR 1=1', '1; DROP TABLE susdat_substances; --', "' OR '1'='1", '1) UNION SELECT 1,2,3 --'];

    private const BAD_POOL = ['0', '-1', '1.5', 'abc', ' 5', '+5', '99999999999999999999', '', '١٢٣', '😀', "5\n5"];

    /**
     * Which case reaches which field. A cell that applies but was never sent shows EMPTY in the breadth table.
     *
     * @return array<string, list<int>>
     */
    public static function applies(): array
    {
        $lists = [6, 7, 8, 9, 10, 11, 12, 13, ...self::ATTACK_CASES];

        return [
            'categoriesSearch' => [1, ...$lists],
            'sourcesSearch' => [2, ...$lists],
            'substancesSearch' => [3, ...$lists],
            'searchFlags' => [14, 23],
            'order_by_column' => [4, 15, ...self::ATTACK_CASES],
            'order_by_direction' => [4, 15, ...self::ATTACK_CASES],
            'page' => [5, 16, ...self::ATTACK_CASES],
            'searchSubstanceString' => self::ATTACK_CASES,
            'searchType' => self::ATTACK_CASES,
            'lw:search' => [20, 24, ...self::ATTACK_CASES],
            'lw:searchType' => [24, ...self::ATTACK_CASES],
        ];
    }

    /**
     * @var list<array<string, mixed>>
     */
    private array $out = [];

    /**
     * @var array<string, mixed>
     */
    private array $f;

    private Randomizer $rng;

    private int $target = 0;

    /**
     * @var list<int>
     */
    private array $catIds = [];

    /**
     * @var list<int>
     */
    private array $srcIds = [];

    /**
     * @var list<int>
     */
    private array $subIds = [];

    public function __construct(private readonly State $state)
    {
        $this->f = $state->facts;
        $this->rng = new Randomizer(new Mt19937(Config::seed()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function build(): array
    {
        $this->out = [];
        $this->prepare();
        $this->case1();
        $this->case2();
        $this->case3();
        $this->case4();
        $this->case5();
        $this->case6();
        $this->case7to10();
        $this->case11to13();
        $this->case14();
        $this->case15();
        $this->case16();
        foreach (self::ATTACK_CASES as $case) {
            $this->attackCase($case);
        }
        $this->case20();
        $this->case24();
        $this->extra(Settings::extra());
        foreach ($this->out as $i => $descriptor) {
            $this->out[$i]['n'] = $i + 1;
        }

        return $this->out;
    }

    /**
     * Consistency cases that need no SQL.
     *
     * @return list<array<string, mixed>>
     */
    public function consistency(): array
    {
        $out = [];
        $meta = static fn (string $op, string $label, array $requests): array => ['kind' => 'meta', 'op' => $op, 'path' => Settings::PATH_SEARCH, 'case' => 0, 'field' => 'consistency:'.$op, 'label' => $label, 'requests' => $requests];
        $order = [['order_by_column', '2'], ['order_by_direction', '0']];

        foreach (self::LISTS as $field => $info) {
            if ($this->poolFor($field) === []) {
                continue;
            }
            $ids = $this->pick($this->poolFor($field), 3);
            $a = array_merge($this->listPairs($field, $ids, $info['enc']), $order);
            $out[] = $meta('repeat', 'the same '.$field.' search sent twice', [$a, $a]);
            $out[] = $meta('encoding', $field.' as field[]=id, as JSON strings and as JSON numbers', [
                array_merge($this->listPairs($field, $ids, 'array'), $order),
                array_merge($this->listPairs($field, $ids, 'json'), $order),
                array_merge($this->listPairs($field, $ids, 'jsonint'), $order),
            ]);
        }
        foreach (['categoriesSearch', 'sourcesSearch'] as $field) {
            $pool = $this->pick($this->poolFor($field), 2);
            if (count($pool) === 2) {
                $enc = self::LISTS[$field]['enc'];
                $out[] = $meta('union', 'count(A or B) for two '.$field, [$this->listPairs($field, [$pool[0]], $enc), $this->listPairs($field, [$pool[1]], $enc), $this->listPairs($field, $pool, $enc)]);
            }
        }
        foreach (['categoriesSearch', 'sourcesSearch'] as $field) {
            $ids = $this->pick($this->poolFor($field), 2);
            if ($ids === []) {
                continue;
            }
            $a = array_merge($this->listPairs($field, $ids, self::LISTS[$field]['enc']), [['order_by_column', '2'], ['order_by_direction', '1'], ['page', '2']]);
            $out[] = $meta('param_order', $field.' search with ordering and page 2, parameters in three orders', [$a, array_reverse($a), $this->rng->shuffleArray($a)]);
        }
        $count = $this->state->oracle->count(self::sem('category', $this->catIds)) ?? 0;
        $pages = max(1, min(6, (int) ceil($count / Settings::PAGE_SIZE)));
        foreach ([2 => 'name', 3 => 'cas_number'] as $col => $name) {
            $requests = [];
            for ($page = 1; $page <= $pages; $page++) {
                $requests[] = array_merge($this->listPairs('categoriesSearch', $this->catIds, 'array'), [['order_by_column', (string) $col], ['order_by_direction', '0'], ['page', (string) $page]]);
            }
            $out[] = $meta('pages', 'pages 1-'.$pages.' of all categories ordered by '.$name.' (not unique)', $requests);
        }

        return $out;
    }

    private function prepare(): void
    {
        $withRows = array_values(array_filter($this->f['categories'], static fn (array $c): bool => $c['n'] > 0));
        if ($withRows === []) {
            throw new RuntimeException('susdat_categories has no category with substances: the fuzz plan cannot be built.');
        }
        $best = $withRows[0];
        foreach ($withRows as $c) {
            if (abs($c['n'] - 400) < abs($best['n'] - 400)) {
                $best = $c;
            }
        }
        $this->target = $best['id'];
        $this->catIds = array_column($this->f['categories'], 'id');
        $this->srcIds = array_column($this->f['sources'], 'id');
        $this->subIds = $this->f['substanceIds'];
        if ($this->srcIds === []) {
            $this->state->notes[] = 'PLAN: no source is offered by the form (show=1 and order not null): the source cases are not built.';
        }
        if ($this->subIds === []) {
            $this->state->notes[] = 'PLAN: no sample substance ids found: the substance cases are not built.';
        }
    }

    private function case1(): void
    {
        $ids = $this->nonEmpty($this->f['categories']);
        $this->goodList(1, 'categoriesSearch', 'one category', $this->pick($ids, 1));
        $this->goodList(1, 'categoriesSearch', 'several categories (3)', $this->pick($ids, 3));
        $this->goodList(1, 'categoriesSearch', 'all categories', $this->catIds);
    }

    private function case2(): void
    {
        if ($this->srcIds === []) {
            return;
        }
        $ids = $this->nonEmpty($this->f['sources']) ?: $this->srcIds;
        $this->goodList(2, 'sourcesSearch', 'one source', $this->pick($ids, 1));
        $this->goodList(2, 'sourcesSearch', 'several sources (3)', $this->pick($this->srcIds, 3));
        $this->goodList(2, 'sourcesSearch', 'all offered sources (JSON numbers)', $this->srcIds, 'jsonint');
    }

    private function case3(): void
    {
        if ($this->subIds === []) {
            return;
        }
        $named = array_values(array_filter([$this->f['ibuprofen'], $this->f['ibuprofenol']]));
        if (count($named) < 2) {
            $this->state->notes[] = 'PLAN: Ibuprofen and Ibuprofenol were not both found by name; random substance ids are used for the two-substance case.';
            $named = $this->pick($this->subIds, 2);
        }
        $this->goodList(3, 'substancesSearch', 'Ibuprofen and Ibuprofenol', $named);
        $this->goodList(3, 'substancesSearch', 'one substance', $this->pick($this->subIds, 1));
        $this->goodList(3, 'substancesSearch', 'several substances (5)', $this->pick($this->subIds, 5));
        $many = array_slice($this->subIds, 0, 150);
        $this->goodList(3, 'substancesSearch', count($many).' substances, page 1', $many);
        if (count($many) > Settings::PAGE_SIZE) {
            $this->goodList(3, 'substancesSearch', count($many).' substances, page 2', $many, 'array', null, 0, 2);
        }
    }

    private function case4(): void
    {
        for ($col = 0; $col <= 9; $col++) {
            foreach ([0, 1] as $dir) {
                $this->goodList(4, $dir === 0 ? 'order_by_column' : 'order_by_direction', 'order by column '.$col.' ('.SqlOracle::COLUMNS[$col].') '.($dir === 0 ? 'ascending' : 'descending'), [$this->target], 'array', $col, $dir, 1, 'categoriesSearch');
            }
        }
    }

    private function case5(): void
    {
        $total = (int) $this->f['total'];
        $sets = [
            'all categories' => [Settings::PATH_SEARCH, self::sem('category', $this->catIds), $this->state->oracle->count(self::sem('category', $this->catIds)) ?? 0],
            'the list of all substances' => [Settings::PATH_LIST, self::sem('none'), $total],
        ];
        foreach ($sets as $name => [$path, $sem, $count]) {
            $last = max(1, (int) ceil($count / Settings::PAGE_SIZE));
            $pages = array_values(array_unique([1, max(1, intdiv(min($last, Settings::MAX_PAGE) + 1, 2)), min($last, Settings::MAX_PAGE), Settings::MAX_PAGE, min($last + 1, Settings::MAX_PAGE)]));
            foreach ($pages as $page) {
                $pairs = $path === Settings::PATH_SEARCH ? $this->listPairs('categoriesSearch', $this->catIds, 'array') : [];
                $pairs[] = ['page', (string) $page];
                $this->add(5, 'page', 'page '.$page.' of '.$name.' ('.$last.' pages)', $pairs, self::vGood(array_merge($sem, ['page' => $page])), ['path' => $path]);
            }
        }
    }

    private function case6(): void
    {
        foreach (self::LISTS as $field => $info) {
            if ($this->poolFor($field) === []) {
                continue;
            }
            $fresh = $this->fresh($field);
            $valid = $this->valid($field);
            $this->bad(6, $field, 'id that does not exist ('.$fresh.')', $this->listPairs($field, [$fresh], $info['enc']), [$field]);
            $this->bad(6, $field, 'valid id and id that does not exist', $this->listPairs($field, [$valid, $fresh], $info['enc']), [$field]);
        }
        if (($this->f['deletedId'] ?? null) !== null) {
            $this->bad(6, 'substancesSearch', 'id of a deleted substance ('.$this->f['deletedId'].')', $this->listPairs('substancesSearch', [$this->f['deletedId']], 'array'), ['substancesSearch']);
        } else {
            $this->state->notes[] = 'PLAN: no deleted substance exists, the deleted-substance id case was not built.';
        }
    }

    private function case7to10(): void
    {
        foreach (self::LISTS as $field => $info) {
            if ($this->poolFor($field) === []) {
                continue;
            }
            $valid = $this->valid($field);
            foreach (['0', '-1', '1.5'] as $value) {
                $this->bad(7, $field, 'value '.$value, $this->listPairs($field, [$value], $info['enc']), [$field]);
            }
            $this->bad(8, $field, 'huge number', $this->listPairs($field, ['99999999999999999999'], $info['enc']), [$field]);
            $this->bad(9, $field, 'leading space', $this->listPairs($field, [' '.$valid], $info['enc']), [$field]);
            $this->bad(9, $field, 'leading plus', $this->listPairs($field, ['+'.$valid], $info['enc']), [$field]);
            $flag = $info['flag'];
            $this->bad(10, $field, 'flag set, nothing selected', [[$flag, '1']], [$field]);
            $this->bad(10, $field, 'empty value in list', [[$flag, '1'], [$field.'[]', '']], [$field]);
            $this->bad(10, $field, 'empty string instead of list', [[$flag, '1'], [$field, '']], [$field]);
            $this->bad(10, $field, 'empty JSON list', [[$flag, '1'], [$field, '[]']], [$field]);
            $this->bad(10, $field, 'JSON list with an empty string', [[$flag, '1'], [$field, '[""]']], [$field]);
        }
    }

    private function case11to13(): void
    {
        foreach (self::LISTS as $field => $info) {
            if ($this->poolFor($field) === []) {
                continue;
            }
            $flag = $info['flag'];
            $valid = (string) $this->valid($field);
            $this->bad(11, $field, 'text instead of number (field[])', $this->listPairs($field, ['abc'], 'array'), [$field]);
            $this->bad(11, $field, 'text instead of number (JSON)', $this->listPairs($field, ['abc'], 'json'), [$field]);
            $this->bad(11, $field, 'valid id and text', $this->listPairs($field, [$valid, 'abc'], 'array'), [$field]);
            $this->bad(12, $field, 'single number instead of list', [[$flag, '1'], [$field, $valid]], [$field]);
            $this->bad(12, $field, 'JSON string instead of list', [[$flag, '1'], [$field, '"'.$valid.'"']], [$field]);
            $this->bad(12, $field, 'JSON true instead of list', [[$flag, '1'], [$field, 'true']], [$field]);
            $this->bad(13, $field, 'nested list field[][]', [[$flag, '1'], [$field.'[][]', $valid]], [$field]);
            $this->bad(13, $field, 'keyed list field[a]', [[$flag, '1'], [$field.'[a]', $valid]], [$field]);
            $this->bad(13, $field, 'nested JSON list', [[$flag, '1'], [$field, '[['.$valid.']]']], [$field]);
            $this->bad(13, $field, 'JSON object instead of list', [[$flag, '1'], [$field, '{"a":"'.$valid.'"}']], [$field]);
        }
    }

    private function case14(): void
    {
        $fields = array_values(array_filter(array_keys(self::LISTS), fn (string $f): bool => $this->poolFor($f) !== []));
        $combos = [];
        foreach ($fields as $i => $a) {
            foreach (array_slice($fields, $i + 1) as $b) {
                $combos[] = [$a, $b];
            }
        }
        if (count($fields) === 3) {
            $combos[] = $fields;
        }
        foreach ($combos as $combo) {
            $pairs = [];
            foreach ($combo as $field) {
                $pairs = array_merge($pairs, $this->listPairs($field, [$this->valid($field)], self::LISTS[$field]['enc']));
            }
            $this->add(14, 'searchFlags', 'two or more searches at once: '.implode(' + ', $combo), $pairs, self::vBad(array_map(static fn (string $f): string => self::LISTS[$f]['flag'], $combo), true));
        }
    }

    private function case15(): void
    {
        $base = $this->base();
        foreach (['99', '-1', 'abc', '10'] as $value) {
            $this->bad(15, 'order_by_column', 'order_by_column='.$value, array_merge($base, [['order_by_column', $value], ['order_by_direction', '0']]), ['order_by_column']);
        }
        $this->bad(15, 'order_by_column', 'order_by_column as a list', array_merge($base, [['order_by_column[]', '1'], ['order_by_direction', '0']]), ['order_by_column']);
        foreach (['5', '-1', 'abc', '2'] as $value) {
            $this->bad(15, 'order_by_direction', 'order_by_direction='.$value, array_merge($base, [['order_by_column', '1'], ['order_by_direction', $value]]), ['order_by_direction']);
        }
        $this->bad(15, 'order_by_direction', 'order_by_direction as a list', array_merge($base, [['order_by_column', '1'], ['order_by_direction[]', '0']]), ['order_by_direction']);
        $this->bad(15, 'order_by_column', 'order_by_column=99 on the list of all substances', [['order_by_column', '99'], ['order_by_direction', '0']], ['order_by_column'], ['path' => Settings::PATH_LIST]);
        $this->bad(15, 'order_by_direction', 'order_by_direction=5 on the list of all substances', [['order_by_column', '1'], ['order_by_direction', '5']], ['order_by_direction'], ['path' => Settings::PATH_LIST]);
    }

    private function case16(): void
    {
        $base = $this->base();
        foreach (['abc', '-1', '0', '1.5', '', ' 5', '501', '99999999999999999999', '1e2', '000'] as $value) {
            $this->add(16, 'page', 'page='.($value === '' ? '(empty)' : $value), array_merge($base, [['page', $value]]), self::pageVerdict($value));
        }
        $this->add(16, 'page', 'page as a list', array_merge($base, [['page[]', '1']]), self::pageVerdict('x'));
        foreach (['abc', '0', '501'] as $value) {
            $this->add(16, 'page', 'page='.$value.' on the list of all substances', [['page', $value]], self::pageVerdict($value), ['path' => Settings::PATH_LIST]);
        }
    }

    /**
     * Cases 17, 18, 19, 21, 22 and 23: one value class sent to every field.
     */
    private function attackCase(int $case): void
    {
        $values = match ($case) {
            17 => ['unicode digits' => '١٢٣', 'emoji' => '😀🧪', 'accented letters' => 'Bénzène'],
            18 => ['null byte' => "5\0", 'line breaks' => "5\r\n5", 'tab' => "5\t5"],
            19 => ['100 000 characters' => str_repeat('A', 100000)],
            21 => array_combine(array_map(static fn (string $s): string => 'SQL '.substr($s, 0, 20), self::SQLI), self::SQLI),
            22 => ['script marker' => "<script>alert('".$this->marker()."')</script>"],
            default => ['double-encoded quote' => '%27', 'double-encoded dots' => '%2e%2e%2f', 'encoded header injection' => '%0d%0aX-Injected: 1'],
        };
        foreach ($values as $label => $value) {
            foreach (self::SLOTS as $slot) {
                $this->slot($case, $slot, $value, $label);
            }
        }
        if ($case === 23) {
            $this->case23Raw();
        }
    }

    private function case23Raw(): void
    {
        $id = (string) $this->target;
        $this->add(23, 'categoriesSearch', 'encoded brackets in the parameter name', [], self::vGood(self::sem('category', [$this->target])), ['raw' => 'searchCategory=1&categoriesSearch%5B%5D='.$id]);
        $this->add(23, 'categoriesSearch', 'double-encoded brackets in the parameter name', [], self::vBad(['categoriesSearch']), ['raw' => 'searchCategory=1&categoriesSearch%255B%255D='.$id]);
        $this->add(23, 'categoriesSearch', 'double-encoded digit in the value', [], self::vBad(['categoriesSearch']), ['raw' => 'searchCategory=1&categoriesSearch%5B%5D=%2531']);
        $this->add(23, 'searchFlags', 'double-encoded flag value', [], self::vBad(['searchCategory']), ['raw' => 'searchCategory=%2531&categoriesSearch%5B%5D='.$id]);
    }

    /**
     * One value sent to one field; the verdict follows from the field.
     */
    private function slot(int $case, string $slot, string $value, string $label): void
    {
        $text = $label.' in '.$slot;
        $base = $this->base();
        $baseSem = $this->baseSem();
        switch ($slot) {
            case 'categoriesSearch':
            case 'sourcesSearch':
            case 'substancesSearch':
                if ($this->poolFor($slot) !== []) {
                    $this->bad($case, $slot, $text, [[self::LISTS[$slot]['flag'], '1'], [$slot.'[]', $value]], [$slot]);
                }
                break;
            case 'order_by_column':
                $this->bad($case, $slot, $text, array_merge($base, [['order_by_column', $value], ['order_by_direction', '0']]), [$slot]);
                break;
            case 'order_by_direction':
                $this->bad($case, $slot, $text, array_merge($base, [['order_by_column', '1'], ['order_by_direction', $value]]), [$slot]);
                break;
            case 'page':
                $this->add($case, $slot, $text, array_merge($base, [['page', $value]]), self::pageVerdict($value));
                break;
            case 'searchSubstanceString':
            case 'searchType':
                $this->add($case, $slot, $text, array_merge($base, [[$slot, $value]]), self::vEither([$slot], $baseSem));
                break;
            case 'lw:search':
                $this->lw($case, $slot, $text, ['search' => $value, 'searchType' => 'name'], 'suggest', 'name', $value);
                break;
            default:
                $this->lw($case, $slot, $text, ['search' => 'Ibuprofen', 'searchType' => $value], 'refuse', 'searchType', 'Ibuprofen');
                break;
        }
    }

    private function case20(): void
    {
        $sample = $this->f['sample'] ?? null;
        if ($sample === null) {
            $this->state->notes[] = 'PLAN: no substance with name, CAS, StdInChIKey and code found: case 20 was not built.';

            return;
        }
        foreach (SqlOracle::SUGGESTION_TYPES as $type) {
            $value = (string) $sample[$type];
            if (mb_strlen($value) < 5) {
                continue;
            }
            $variants = [
                'exact value' => $value,
                'underscore instead of the 2nd character' => mb_substr($value, 0, 1).'_'.mb_substr($value, 2),
                'percent in the middle' => mb_substr($value, 0, 3).'%'.mb_substr($value, 4),
                'leading percent' => '%'.mb_substr($value, 1),
                'underscore at the start' => '_'.mb_substr($value, 1),
                'trailing percent (starts with)' => mb_substr($value, 0, -1).'%',
            ];
            if ($type === 'code') {
                $variants['NS prefix in lower case'] = 'ns'.$value;
            }
            foreach ($variants as $name => $term) {
                $this->lw(20, 'lw:search', $type.': '.$name, ['search' => $term, 'searchType' => $type], 'suggest', $type, $term);
            }
        }
    }

    private function case24(): void
    {
        $sample = $this->f['sample'] ?? null;
        foreach ([[], ['Ibuprofen'], ['a' => ['b']], 12345, 1.5, true, null] as $value) {
            $this->lw(24, 'lw:search', 'non-string search '.json_encode($value), ['search' => $value, 'searchType' => 'name'], 'refuse', 'search', 'Ibuprofen');
        }
        foreach (['id', 'dtxid', 'XYZ', '', 12, ['name'], null] as $value) {
            $this->lw(24, 'lw:searchType', 'unknown searchType '.json_encode($value), ['search' => 'Ibuprofen', 'searchType' => $value], 'refuse', 'searchType', 'Ibuprofen');
        }
        foreach (SqlOracle::SUGGESTION_TYPES as $type) {
            $real = $sample !== null ? (string) $sample[$type] : 'Ibuprofen';
            $this->lw(24, 'lw:searchType', 'valid searchType '.$type.' with a real term', ['search' => $real, 'searchType' => $type], 'suggest', $type, $real);
            $this->lw(24, 'lw:searchType', 'valid searchType '.$type.' with a term that matches nothing', ['search' => 'zzqqxx', 'searchType' => $type], 'suggest', $type, 'zzqqxx');
        }
    }

    /**
     * Extra random cases: random good combinations, a bad value in a good combination, a hostile string in one field.
     */
    private function extra(int $count): void
    {
        $hostile = array_merge(self::SQLI, ["<script>alert('".$this->marker()."')</script>", '%27', '١٢٣', "5\0", 'Bénzène', '😀']);
        $fields = array_values(array_filter(array_keys(self::LISTS), fn (string $f): bool => $this->poolFor($f) !== []));
        for ($i = 0; $i < $count; $i++) {
            $roll = $this->rng->getInt(1, 100);
            $field = $fields[$this->rng->getInt(0, count($fields) - 1)];
            $enc = ['array', 'json', 'jsonint'][$this->rng->getInt(0, 2)];
            $ids = $this->pick($this->poolFor($field), $this->rng->getInt(1, 4));
            $col = $this->rng->getInt(0, 3) === 0 ? null : $this->rng->getInt(0, 9);
            $dir = $this->rng->getInt(0, 1);
            $page = $this->rng->getInt(1, 3);
            if ($roll <= 55) {
                $this->goodList(0, $field, 'random good '.$field, $ids, $enc, $col, $dir, $page);
            } elseif ($roll <= 80) {
                $bad = self::BAD_POOL[$this->rng->getInt(0, count(self::BAD_POOL) - 1)];
                $pairs = $this->listPairs($field, array_merge($ids, [$bad]), $enc === 'jsonint' ? 'json' : $enc);
                if ($col !== null) {
                    $pairs[] = ['order_by_column', (string) $col];
                    $pairs[] = ['order_by_direction', (string) $dir];
                }
                $this->bad(0, $field, 'random bad value '.json_encode($bad), $pairs, [$field], ['extras' => ['order_by_column', 'order_by_direction']]);
            } else {
                $this->slot(0, self::SLOTS[$this->rng->getInt(0, count(self::SLOTS) - 1)], $hostile[$this->rng->getInt(0, count($hostile) - 1)], 'random hostile value');
            }
        }
    }

    /**
     * @param  list<int|string>  $ids
     */
    private function goodList(int $case, string $field, string $label, array $ids, string $enc = '', ?int $col = null, int $dir = 0, int $page = 1, ?string $listField = null): void
    {
        $listField ??= $field;
        $enc = $enc === '' ? self::LISTS[$listField]['enc'] : $enc;
        $pairs = $this->listPairs($listField, $ids, $enc);
        if ($col !== null) {
            $pairs[] = ['order_by_column', (string) $col];
            $pairs[] = ['order_by_direction', (string) $dir];
        }
        if ($page > 1) {
            $pairs[] = ['page', (string) $page];
        }
        $this->add($case, $field, $label, $pairs, self::vGood(self::sem(self::LISTS[$listField]['type'], array_map('intval', $ids), $col, $dir, $page)));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  list<string>  $faults
     * @param  array<string, mixed>  $o
     */
    private function bad(int $case, string $field, string $label, array $pairs, array $faults, array $o = []): void
    {
        $this->add($case, $field, $label, $pairs, self::vBad($faults), $o);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  array<string, mixed>  $verdict
     * @param  array<string, mixed>  $o
     */
    private function add(int $case, string $field, string $label, array $pairs, array $verdict, array $o = []): void
    {
        $this->out[] = [
            'kind' => 'get',
            'path' => $o['path'] ?? Settings::PATH_SEARCH,
            'case' => $case,
            'field' => $field,
            'label' => $label,
            'pairs' => $pairs,
            'raw' => $o['raw'] ?? null,
            'extras' => $o['extras'] ?? [],
            'verdict' => $verdict,
        ];
    }

    /**
     * @param  array<string, mixed>  $updates
     */
    private function lw(int $case, string $field, string $label, array $updates, string $expect, string $type, string $term): void
    {
        $this->out[] = [
            'kind' => 'lw',
            'case' => $case,
            'field' => $field,
            'label' => $label,
            'updates' => $updates,
            'expect' => $expect,
            'type' => $type,
            'term' => $term,
        ];
    }

    /**
     * @param  list<int|string>  $values
     * @return list<array{0: string, 1: string}>
     */
    private function listPairs(string $field, array $values, string $enc): array
    {
        $pairs = [[self::LISTS[$field]['flag'], '1']];
        if ($enc === 'json') {
            $pairs[] = [$field, (string) json_encode(array_map('strval', $values), JSON_INVALID_UTF8_SUBSTITUTE)];
        } elseif ($enc === 'jsonint') {
            $pairs[] = [$field, (string) json_encode(array_map('intval', $values))];
        } else {
            foreach ($values as $value) {
                $pairs[] = [$field.'[]', (string) $value];
            }
        }

        return $pairs;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function base(): array
    {
        return $this->listPairs('categoriesSearch', [$this->target], 'array');
    }

    /**
     * @return array<string, mixed>
     */
    private function baseSem(): array
    {
        return self::sem('category', [$this->target]);
    }

    /**
     * @return list<int>
     */
    private function poolFor(string $field): array
    {
        return match ($field) {
            'categoriesSearch' => $this->catIds,
            'sourcesSearch' => $this->srcIds,
            default => $this->subIds,
        };
    }

    private function valid(string $field): int
    {
        return match ($field) {
            'categoriesSearch' => $this->target,
            'sourcesSearch' => $this->srcIds[0],
            default => $this->f['ibuprofen'] ?? $this->subIds[0],
        };
    }

    /**
     * An id that exists nowhere in the table of the field.
     */
    private function fresh(string $field): int
    {
        $max = match ($field) {
            'categoriesSearch' => (int) $this->f['maxCategoryId'],
            'sourcesSearch' => (int) $this->f['maxSourceId'],
            default => (int) $this->f['maxSubstanceId'],
        };
        if ($field === 'substancesSearch') {
            return $max + 1000000;
        }

        return $max < 999 ? 999 : $max + 1000;
    }

    /**
     * @param  list<array{id: int, n: int}>  $rows
     * @return list<int>
     */
    private function nonEmpty(array $rows): array
    {
        return array_values(array_map(static fn (array $r): int => $r['id'], array_filter($rows, static fn (array $r): bool => $r['n'] > 0)));
    }

    /**
     * @param  list<mixed>  $items
     * @return list<mixed>
     */
    private function pick(array $items, int $n): array
    {
        return array_slice($this->rng->shuffleArray(array_values($items)), 0, $n);
    }

    private function marker(): string
    {
        return '<m'.bin2hex($this->rng->getBytes(5)).'>';
    }

    /**
     * @return array<string, mixed>
     */
    private static function sem(string $type, array $ids = [], ?int $col = null, int $dir = 0, int $page = 1): array
    {
        return ['type' => $type, 'ids' => $ids, 'col' => $col, 'dir' => $col === null ? 0 : $dir, 'page' => $page];
    }

    /**
     * @param  array<string, mixed>  $sem
     * @return array<string, mixed>
     */
    private static function vGood(array $sem): array
    {
        return ['kind' => 'good', 'sem' => $sem];
    }

    /**
     * @param  list<string>  $faults
     * @return array<string, mixed>
     */
    private static function vBad(array $faults, bool $anyOf = false): array
    {
        return ['kind' => 'bad', 'faults' => $faults, 'anyOf' => $anyOf];
    }

    /**
     * @param  list<string>  $faults
     * @param  array<string, mixed>  $sem
     * @return array<string, mixed>
     */
    private static function vEither(array $faults, array $sem): array
    {
        return ['kind' => 'either', 'faults' => $faults, 'anyOf' => false, 'sem' => $sem];
    }

    /**
     * The existing redirect of the page limit middleware: a value that is not a positive integer goes to page 1,
     * a number over 500 (or with more than 9 digits) goes to page 500 with an explanation.
     *
     * @return array<string, mixed>
     */
    private static function pageVerdict(string $value): array
    {
        $target = 1;
        $message = false;
        // The global TrimStrings middleware runs before LimitSearchPage and strips whitespace and null bytes at both ends.
        $value = trim($value);
        if (ctype_digit($value)) {
            $trimmed = ltrim($value, '0');
            if ($trimmed !== '' && (strlen($trimmed) > 9 || (int) $trimmed > Settings::MAX_PAGE)) {
                $target = Settings::MAX_PAGE;
                $message = true;
            }
        }

        if (ctype_digit($value) && $target === 1 && ltrim($value, '0') !== '') {
            $target = null;
        }

        return ['kind' => 'page', 'pageTarget' => $target, 'pageMessage' => $message];
    }
}
