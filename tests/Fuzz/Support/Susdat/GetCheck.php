<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Page;
use Tests\Fuzz\Support\Query;
use Tests\Fuzz\Support\Resp;

/**
 * Sends one search or list request and judges it against the verdict decided before it was sent and against the
 * read-only SQL reference. Returns every problem found as an array with the keys check, cause and detail.
 *
 * Verdict kinds: good (results page equal to the reference), bad (redirect back to the filter page with a visible
 * red box that names the field), either (good or bad, used for parameters the search ignores), page (the existing
 * page limit redirect of the LimitSearchPage middleware, which is the correct outcome for a bad page value).
 *
 * Row order: the application has no tiebreak on non-unique sort columns. The page is compared with the reference
 * ordered by the chosen column and then by id. When the shown ids differ but the rows are valid members of the
 * result and their sort keys are exactly the reference keys, the difference is only a tie reordering: it is
 * reported as its own cause "unstable_order_on_ties" under the check db_order, never as wrong ids.
 */
final class GetCheck
{
    /**
     * Words that count as "the red box names this field".
     *
     * @var array<string, list<string>>
     */
    public const ALIASES = [
        'categoriesSearch' => ['categories search', 'categoriessearch', 'categories', 'category'],
        'sourcesSearch' => ['sources search', 'sourcessearch', 'sources', 'source'],
        'substancesSearch' => ['substances search', 'substancessearch', 'substances', 'substance'],
        'order_by_column' => ['order by column', 'order_by_column', 'order column', 'column'],
        'order_by_direction' => ['order by direction', 'order_by_direction', 'direction'],
        'searchCategory' => ['search category', 'searchcategory', 'category'],
        'searchSource' => ['search source', 'searchsource', 'source'],
        'searchSubstance' => ['search substance', 'searchsubstance', 'substance'],
        'searchSubstanceString' => ['search substance string', 'searchsubstancestring', 'substance'],
        'searchType' => ['search type', 'searchtype', 'type'],
    ];

    private const ONE_SEARCH_WORDS = ['only one', 'one search', 'at once', 'one filter', 'one at a time', 'either'];

    public function __construct(private readonly State $state) {}

    /**
     * @param  array<string, mixed>  $d
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function run(array $d): array
    {
        $state = $this->state;
        $verdict = $d['verdict'];
        $field = (string) $d['field'];
        $query = $d['raw'] ?? Query::build($d['pairs']);
        $http = Http::make();
        $problems = [];
        $ran = [];

        $mark = $state->log->mark();
        $resp = $http->get((string) $d['path'], $query);
        $state->requests++;
        $bodies = ['results' => $resp->body];
        $headers = [$resp->headers];

        if (strlen($query) > 7000 && in_array($resp->status, [400, 408, 413, 414, 431], true)) {
            $state->notes[] = 'Server refused a very long URL ('.strlen($query).' bytes) with HTTP '.$resp->status.'; accepted as a server limit.';
            $state->count('outcome_server_limit', true);

            return [];
        }

        if (strlen($query) > 8000 && $resp->isTransportFailure() && $state->alive()) {
            $state->notes[] = 'Server dropped a very long URL ('.strlen($query).' bytes) without an answer (PHP built-in server) and is still alive; accepted as a server limit.';
            $state->count('outcome_server_limit', true);

            return [];
        }

        $ran[] = 'health_time';
        if ($resp->isTransportFailure()) {
            if (! $state->alive()) {
                $state->abort($d, 'The server stopped answering (no TCP connection) during case '.($d['case'] ?? '?').': '.$resp->error);

                return [State::problem('health_time', 'server_down: '.$field, $resp->error)];
            }
            $problems[] = State::problem('health_time', 'no_answer: '.$field, $resp->error);
        } elseif ($resp->elapsed > Config::SLOW_SECONDS) {
            $problems[] = State::problem('health_time', 'slower_than_30_s: '.$field, sprintf('%.1f s', $resp->elapsed));
        }

        $ran[] = 'health_5xx';
        if ($resp->status >= 500) {
            $problems[] = State::problem('health_5xx', 'http_'.$resp->status.': '.$field, 'verdict was '.$verdict['kind'].' ('.($d['label'] ?? '').')');
        } elseif (! $resp->isTransportFailure()) {
            switch ($verdict['kind']) {
                case 'page':
                    $ran[] = 'outcome_page';
                    $this->checkPage($d, $resp, $http, $problems, $bodies);
                    break;
                case 'good':
                    $ran[] = 'outcome_good';
                    $this->checkGood($d, $resp, $problems, $ran);
                    break;
                case 'either':
                    if ($resp->status === 200) {
                        $ran[] = 'outcome_good';
                        $this->checkGood($d, $resp, $problems, $ran);
                    } else {
                        $ran[] = 'outcome_bad';
                        $this->checkBad($d, $resp, $http, $problems, $bodies, $headers);
                    }
                    break;
                default:
                    $ran[] = 'outcome_bad';
                    $this->checkBad($d, $resp, $http, $problems, $bodies, $headers);
                    break;
            }
        }

        $ran[] = 'escaping';
        foreach ($this->escapingProblems($d, $bodies, $headers) as $problem) {
            $problems[] = $problem;
        }

        if ($state->log->available()) {
            $ran[] = 'health_log';
            $seen = [];
            foreach ($state->log->errorsSince($mark) as $line) {
                $normalised = (string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90));
                if (isset($seen[$normalised])) {
                    continue;
                }
                $seen[$normalised] = true;
                $problems[] = State::problem('health_log', 'log_error: '.$normalised, $line);
            }
        }

        foreach (array_unique($ran) as $check) {
            $state->count($check, ! in_array($check, array_column($problems, 'check'), true));
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  array<string, string>  $bodies
     */
    private function checkPage(array $d, Resp $resp, Http $http, array &$problems, array &$bodies): void
    {
        $verdict = $d['verdict'];
        if ($verdict['pageTarget'] === null) {
            // A valid page after TrimStrings (for example " 5"): the results page is served, no redirect.
            if ($resp->status !== 200 || ! Html::isResults($resp->body)) {
                $problems[] = State::problem('outcome_page', 'page_trimmed_value_not_served: '.$d['field'], 'expected the results page, got HTTP '.$resp->status.' '.$resp->location());
            }

            return;
        }
        if ($resp->status !== 302 || $resp->locationPath() !== $d['path']) {
            $problems[] = State::problem('outcome_page', 'page_not_redirected: '.$d['field'], 'expected a redirect to page '.$verdict['pageTarget'].', got HTTP '.$resp->status.' '.$resp->location());

            return;
        }
        $target = Query::parse($resp->locationQuery());
        $sent = Query::parse((string) ($d['raw'] ?? Query::build($d['pairs'])));
        if (($target['page'] ?? null) !== (string) $verdict['pageTarget']) {
            $problems[] = State::problem('outcome_page', 'page_redirect_wrong_page: '.$d['field'], 'expected page='.$verdict['pageTarget'].', Location: '.$resp->location());

            return;
        }
        unset($target['page'], $sent['page']);
        if ($target != $sent) {
            $problems[] = State::problem('outcome_page', 'page_redirect_changed_other_params: '.$d['field'], 'Location: '.$resp->location());

            return;
        }
        if ($verdict['pageMessage']) {
            $follow = $http->get((string) $d['path'], $resp->locationQuery());
            $this->state->requests++;
            $bodies['page follow-up'] = $follow->body;
            if ($follow->status === 200 && Html::isResults($follow->body) && ! str_contains($follow->body, 'Only the first '.Settings::MAX_PAGE.' pages can be browsed')) {
                $problems[] = State::problem('outcome_page', 'page_limit_message_missing: '.$d['field'], 'redirected page shows no explanation');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  list<string>  $ran
     */
    private function checkGood(array $d, Resp $resp, array &$problems, array &$ran): void
    {
        $field = (string) $d['field'];
        if ($resp->status === 302) {
            $problems[] = State::problem('outcome_good', 'good_input_rejected: '.$field, 'redirected to '.$resp->location().' ('.($d['label'] ?? '').')');

            return;
        }
        if ($resp->status !== 200 || ! Html::isResults($resp->body)) {
            $problems[] = State::problem('outcome_good', 'good_input_no_results_page: '.$field, 'HTTP '.$resp->status.', no results in the answer ('.($d['label'] ?? '').')');

            return;
        }
        $broken = Page::errorText($resp->body);
        if ($broken !== null) {
            $problems[] = State::problem('outcome_good', 'error_text_in_results_page: '.$field, $broken);

            return;
        }
        $box = Html::redBox($resp->body);
        if ($box !== null) {
            $problems[] = State::problem('outcome_good', 'results_page_shows_error_box: '.$field, implode(' / ', $box));
        }

        $sem = $d['verdict']['sem'];
        $oracle = $this->state->oracle;
        $expectedCount = $oracle->count($sem);
        $expectedRows = $oracle->page($sem);
        if ($expectedCount === null || $expectedRows === null) {
            $this->state->referenceSkipped++;

            return;
        }

        $ran[] = 'db_count';
        $shown = Html::matched($resp->body);
        if ($shown !== $expectedCount) {
            $problems[] = State::problem('db_count', 'wrong_count: '.$field, "expected {$expectedCount}, page shows ".($shown === null ? 'no count' : (string) $shown).' ('.($d['label'] ?? '').')');
        }
        if (($d['path'] ?? '') === Settings::PATH_LIST) {
            $ran[] = 'db_total';
            $total = $oracle->total();
            if ($total !== null && Html::total($resp->body) !== $total) {
                $problems[] = State::problem('db_total', 'wrong_total: '.$field, "expected {$total}, page shows ".var_export(Html::total($resp->body), true));
            }
        }

        $ran[] = 'db_ids';
        $ran[] = 'db_order';
        $this->compareRows($d, $sem, $expectedRows, Html::rows($resp->body), $problems);
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $sem
     * @param  list<array{id: int, code: string, key: ?string}>  $expected
     * @param  list<array{id: int, code: string}>  $shown
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    private function compareRows(array $d, array $sem, array $expected, array $shown, array &$problems): void
    {
        $field = (string) $d['field'];
        $expectedIds = array_column($expected, 'id');
        $shownIds = array_column($shown, 'id');
        $column = $this->state->oracle->columnName($sem);

        if ($expectedIds === $shownIds) {
            foreach ($shown as $i => $row) {
                if ($row['code'] !== $expected[$i]['code']) {
                    $problems[] = State::problem('db_ids', 'wrong_code_for_id: '.$field, 'id '.$row['id'].' shows NS'.$row['code'].', database has '.$expected[$i]['code']);
                    break;
                }
            }

            return;
        }
        $detail = sprintf('expected %d ids %s, page shows %d ids %s (%s)', count($expectedIds), $this->head($expectedIds), count($shownIds), $this->head($shownIds), $d['label'] ?? '');
        if (count($shownIds) !== count($expectedIds) || count(array_unique($shownIds)) !== count($shownIds)) {
            $problems[] = State::problem('db_ids', 'wrong_record_ids: '.$field, $detail);

            return;
        }
        $keys = $this->state->oracle->keysFor($sem, $shownIds);
        if ($keys === null) {
            $this->state->referenceSkipped++;

            return;
        }
        if (array_diff($shownIds, array_keys($keys)) !== []) {
            $problems[] = State::problem('db_ids', 'wrong_record_ids: '.$field, 'page shows ids that are not in the result: '.$detail);

            return;
        }
        $shownKeys = array_map(static fn (int $id): ?string => $keys[$id]['key'], $shownIds);
        if ($shownKeys === array_column($expected, 'key')) {
            $problems[] = State::problem('db_order', 'unstable_order_on_ties: '.$column, 'rows with equal '.$column.' come in a different order than id ascending (no tiebreak): '.$detail);

            return;
        }
        $sortedShown = $shownIds;
        $sortedExpected = $expectedIds;
        sort($sortedShown);
        sort($sortedExpected);
        if ($sortedShown === $sortedExpected) {
            $problems[] = State::problem('db_order', 'wrong_order: '.$column, $detail);

            return;
        }
        $problems[] = State::problem('db_ids', 'wrong_record_ids: '.$field, $detail);
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  array<string, string>  $bodies
     * @param  list<array<string, list<string>>>  $headers
     */
    private function checkBad(array $d, Resp $resp, Http $http, array &$problems, array &$bodies, array &$headers): void
    {
        $verdict = $d['verdict'];
        $field = (string) $d['field'];
        $either = $verdict['kind'] === 'either';
        if ($resp->status === 200 && Html::isResults($resp->body)) {
            if (! $either) {
                $problems[] = State::problem('outcome_bad', 'bad_input_accepted: '.$field, 'results page served for '.($d['label'] ?? ''));
            }

            return;
        }
        if ($resp->status !== 302 || $resp->locationPath() !== Settings::PATH_FILTER) {
            $problems[] = State::problem('outcome_bad', 'bad_input_wrong_outcome: '.$field, 'HTTP '.$resp->status.' Location "'.$resp->location().'", expected a redirect back to the filter page ('.($d['label'] ?? '').')');

            return;
        }

        $filter = $http->get(Settings::PATH_FILTER);
        $this->state->requests++;
        $bodies['filter page'] = $filter->body;
        $headers[] = $filter->headers;
        if ($filter->status !== 200) {
            $problems[] = State::problem('outcome_bad', 'filter_page_after_rejection_HTTP_'.$filter->status.': '.$field, 'the filter page did not load after the redirect');

            return;
        }
        $box = Html::redBox($filter->body);
        if ($box === null) {
            $problems[] = State::problem('outcome_bad', 'red_box_missing: '.$field, 'the filter page shows no red error box ('.($d['label'] ?? '').')');

            return;
        }
        if ($either) {
            return;
        }
        $text = strtolower(implode("\n", $box));
        $words = [];
        foreach ($verdict['faults'] as $fault) {
            foreach (self::ALIASES[$fault] ?? [strtolower($fault)] as $alias) {
                $words[] = $alias;
            }
        }
        if ($verdict['anyOf'] ?? false) {
            $words = array_merge($words, self::ONE_SEARCH_WORDS);
        }
        $named = false;
        foreach ($words as $word) {
            $named = $named || str_contains($text, $word);
        }
        if (! $named) {
            $problems[] = State::problem('outcome_bad', 'red_box_does_not_name: '.$field, 'box says: '.implode(' / ', $box));
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, string>  $bodies
     * @param  list<array<string, list<string>>>  $headers
     * @return list<array{check: string, cause: string, detail: string}>
     */
    private function escapingProblems(array $d, array $bodies, array $headers): array
    {
        $problems = [];
        $haystack = (string) ($d['raw'] ?? '').implode("\n", array_map(static fn (array $p): string => $p[0]."\n".$p[1], $d['pairs']));
        preg_match_all('/<m[0-9a-f]{10}>/', $haystack, $markers);
        foreach (array_unique($markers[0]) as $marker) {
            foreach ($bodies as $where => $body) {
                if (str_contains($body, $marker)) {
                    $problems[] = State::problem('escaping', 'marker_shown_unescaped_in_'.str_replace(' ', '_', $where).': '.$d['field'], 'raw '.$marker.' appears in the HTML');
                }
            }
        }
        foreach ($headers as $set) {
            if (isset($set['x-injected'])) {
                $problems[] = State::problem('escaping', 'injected_response_header: '.$d['field'], 'a header named X-Injected was sent by the app');
            }
        }

        return $problems;
    }

    /**
     * @param  list<int>  $ids
     */
    private function head(array $ids): string
    {
        return '['.implode(',', array_slice($ids, 0, 6)).(count($ids) > 6 ? ',...' : '').']';
    }
}
