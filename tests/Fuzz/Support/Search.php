<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Sends one search request and judges the response against the spec (section 3) and the database (section 4).
 * Returns every problem found; nothing here decides whether a problem is reported (see Triage).
 *
 * A problem is an array with the keys check, cause and detail.
 */
final class Search
{
    public const PATH = '/empodat/search/search';

    public const FILTER_PATH = '/empodat/search/filter';

    public function __construct(private readonly Run $run) {}

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function evaluate(array $pairs, Actor $actor, ?Session $shared = null): array
    {
        $run = $this->run;
        $verdict = Spec::classify($pairs, $run->pools);
        $query = Query::build($pairs);
        $session = $shared ?? Session::make();
        $problems = [];
        $ran = [];

        $mark = $run->log->mark();
        $resp = $session->get(self::PATH, $query);
        $run->requests++;
        $bodies = ['results' => $resp->body];
        $headers = [$resp->headers];

        if (strlen($query) > 7000 && in_array($resp->status, [400, 408, 413, 414, 431], true)) {
            $run->notes[] = 'Server refused a very long URL ('.strlen($query).' bytes) with HTTP '.$resp->status.'; accepted as a server limit.';
            $run->count('outcome_server_limit', true);

            return [];
        }

        $ran[] = 'health_time';
        if ($resp->isTransportFailure()) {
            $timedOut = str_contains(strtolower($resp->error), 'timed out');
            $problems[] = $this->problem('health_time', $timedOut ? 'no_answer_within_limit' : 'transport_error', $resp->error);
        } elseif ($resp->elapsed > Config::SLOW_SECONDS) {
            $problems[] = $this->problem('health_time', 'slower_than_30_s', sprintf('%.1f s', $resp->elapsed));
        }

        $ran[] = 'health_5xx';
        if ($resp->status >= 500) {
            $problems[] = $this->problem('health_5xx', 'http_'.$resp->status, 'verdict was '.$verdict->kind.($verdict->reason !== '' ? ' ('.$verdict->reason.')' : ''));
        } elseif (! $resp->isTransportFailure()) {
            switch ($verdict->kind) {
                case 'page':
                    $ran[] = 'outcome_page';
                    $this->checkPage($resp, $verdict, $pairs, $session, $problems, $bodies);
                    break;
                case 'good':
                    $ran[] = 'outcome_good';
                    $this->checkGood($resp, $verdict, $actor, $session, $problems, $ran);
                    break;
                case 'either':
                    if ($resp->status === 200) {
                        $ran[] = 'outcome_good';
                        $this->checkGood($resp, $verdict, $actor, $session, $problems, $ran);
                    } else {
                        $ran[] = 'outcome_bad';
                        $this->checkBad($resp, $verdict, $session, $problems, $bodies, $headers);
                    }
                    break;
                default:
                    $ran[] = 'outcome_bad';
                    $this->checkBad($resp, $verdict, $session, $problems, $bodies, $headers);
                    break;
            }
        }

        $ran[] = 'escaping';
        foreach ($this->escapingProblems($pairs, $bodies, $headers) as $problem) {
            $problems[] = $problem;
        }

        if ($run->log->available()) {
            $ran[] = 'health_log';
            $seen = [];
            foreach ($run->log->errorsSince($mark) as $line) {
                $normalised = (string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90));
                if (isset($seen[$normalised])) {
                    continue;
                }
                $seen[$normalised] = true;
                $problems[] = $this->problem('health_log', 'log_error: '.$normalised, $line);
            }
        }

        if ($run->counting) {
            foreach (array_unique($ran) as $check) {
                $failed = false;
                foreach ($problems as $problem) {
                    if ($problem['check'] === $check) {
                        $failed = true;
                        break;
                    }
                }
                $run->count($check, ! $failed);
            }
            if ($verdict->isGood() || $verdict->kind === 'either') {
                $run->coverage->combination($this->activeFields($verdict->semantic));
            }
        }

        return $problems;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  array<string, string>  $bodies
     */
    private function checkPage(Resp $resp, Verdict $verdict, array $pairs, Session $session, array &$problems, array &$bodies): void
    {
        if ($resp->status !== 302 || $resp->locationPath() !== self::PATH) {
            $problems[] = $this->problem('outcome_page', 'page_not_redirected', 'expected a redirect to page '.$verdict->pageTarget.', got HTTP '.$resp->status.' '.$resp->location());

            return;
        }
        $target = Query::parse($resp->locationQuery());
        $sent = Query::parse(Query::build($pairs));
        if (($target['page'] ?? null) !== (string) $verdict->pageTarget) {
            $problems[] = $this->problem('outcome_page', 'page_redirect_wrong_page', 'expected page='.$verdict->pageTarget.', Location: '.$resp->location());

            return;
        }
        unset($target['page'], $sent['page']);
        if ($target != $sent) {
            $problems[] = $this->problem('outcome_page', 'page_redirect_changed_other_params', 'Location: '.$resp->location());

            return;
        }
        if ($verdict->pageMessage) {
            $follow = $session->get(self::PATH, $resp->locationQuery());
            $bodies['page follow-up'] = $follow->body;
            if ($follow->status === 200 && Page::isResults($follow->body) && ! str_contains($follow->body, 'Only the first '.Config::MAX_PAGE.' pages can be browsed')) {
                $problems[] = $this->problem('outcome_page', 'page_limit_message_missing', 'redirected page shows no explanation');
            }
        }
    }

    /**
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  list<string>  $ran
     */
    private function checkGood(Resp $resp, Verdict $verdict, Actor $actor, Session $session, array &$problems, array &$ran): void
    {
        if ($resp->status === 302) {
            $problems[] = $this->problem('outcome_good', 'good_input_rejected', 'redirected to '.$resp->location());

            return;
        }
        if ($resp->status !== 200 || ! Page::isResults($resp->body)) {
            $problems[] = $this->problem('outcome_good', 'good_input_no_results_page: HTTP '.$resp->status, 'no results table in the answer');

            return;
        }
        $broken = Page::errorText($resp->body);
        if ($broken !== null) {
            $problems[] = $this->problem('outcome_good', 'error_text_in_results_page: '.$broken, 'the page contains an error message');

            return;
        }
        $box = Page::redBox($resp->body);
        if ($box !== null) {
            $problems[] = $this->problem('outcome_good', 'results_page_shows_error_box', implode(' / ', $box));
        }

        $sem = $verdict->semantic;
        $page = (int) ($sem['page'] ?? 1);
        $ran[] = 'db_ids';
        $expectedIds = $this->run->ref->ids($sem, $actor, $page);
        $expectedCount = $this->run->ref->count($sem, $actor);
        if ($expectedIds === null || $expectedCount === null) {
            $this->run->referenceSkipped++;

            return;
        }

        $shownIds = Page::ids($resp->body);
        if ($shownIds !== $expectedIds) {
            $problems[] = $this->problem('db_ids', 'wrong_record_ids', sprintf('expected %d ids %s, page shows %d ids %s', count($expectedIds), $this->head($expectedIds), count($shownIds), $this->head($shownIds)));
        }

        $ran[] = 'db_count';
        $isCounter = (int) ($sem['display'] ?? 0) === 1;
        if (! $isCounter) {
            $shown = Page::count($resp->body);
            if ($shown !== $expectedCount) {
                $problems[] = $this->problem('db_count', 'wrong_count', "expected {$expectedCount}, page shows ".($shown === null ? 'no count' : (string) $shown));
            }

            return;
        }
        if (! empty($sem['page_present'])) {
            return;
        }
        $counted = $this->livewireCount($resp->body, $session, $problems);
        if ($counted !== null && $counted !== $expectedCount) {
            $problems[] = $this->problem('db_count', 'wrong_count_in_livewire_counter', "expected {$expectedCount}, counter shows {$counted}");
        }
    }

    /**
     * Opens the count component of a displayOption=1 results page the way the browser does.
     *
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    public function livewireCount(string $body, Session $session, array &$problems): ?int
    {
        $snapshot = Page::snapshots($body)['empodat.query-counter'] ?? null;
        if ($snapshot === null) {
            $problems[] = $this->problem('db_count', 'count_component_missing', 'displayOption=1 page has no count component');

            return null;
        }
        $csrf = Page::csrf($body);
        $mark = $this->run->log->mark();
        $answer = $session->postJson('/livewire/update', [
            '_token' => $csrf,
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'init', 'params' => []]]]],
        ], ['X-CSRF-TOKEN: '.$csrf, 'X-Livewire: 1']);
        $this->run->requests++;

        if ($answer->elapsed > Config::SLOW_SECONDS) {
            $problems[] = $this->problem('health_time', 'count_component_slower_than_30_s', sprintf('%.1f s', $answer->elapsed));
        }
        if ($answer->status !== 200) {
            $problems[] = $this->problem('db_count', 'count_component_http_'.$answer->status, mb_substr(strip_tags($answer->body), 0, 200));

            return null;
        }
        $json = json_decode($answer->body, true);
        $html = is_array($json) ? (string) ($json['components'][0]['effects']['html'] ?? '') : '';
        $count = Page::livewireCount($html);
        if (! $count['numeric']) {
            $problems[] = $this->problem('db_count', 'count_component_shows_no_number: '.mb_substr($count['value'], 0, 60), 'component text: '.$count['value']);

            return null;
        }
        foreach ($this->run->log->errorsSince($mark) as $line) {
            $problems[] = $this->problem('health_log', 'log_error: '.(string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90)), $line);
        }

        return (int) $count['value'];
    }

    /**
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  array<string, string>  $bodies
     * @param  list<array<string, list<string>>>  $headers
     */
    private function checkBad(Resp $resp, Verdict $verdict, Session $session, array &$problems, array &$bodies, array &$headers): void
    {
        $named = implode(',', $verdict->faults) ?: 'whitespace';
        if ($resp->status === 200 && Page::isResults($resp->body)) {
            if ($verdict->kind === 'either') {
                return;
            }
            $problems[] = $this->problem('outcome_bad', 'bad_input_accepted: '.$named, 'results page served although '.$verdict->reason);

            return;
        }
        if ($resp->status !== 302 || $resp->locationPath() !== self::FILTER_PATH) {
            $problems[] = $this->problem('outcome_bad', 'bad_input_wrong_outcome: HTTP '.$resp->status.' for '.$named, 'Location '.$resp->location().'; expected redirect to the filter page');

            return;
        }

        $filter = $session->get(self::FILTER_PATH);
        $this->run->requests++;
        $bodies['filter page'] = $filter->body;
        $headers[] = $filter->headers;
        if ($filter->status !== 200) {
            $problems[] = $this->problem('outcome_bad', 'filter_page_after_rejection_HTTP_'.$filter->status, 'the filter page did not load after the redirect');

            return;
        }
        $broken = Page::errorText($filter->body);
        $box = Page::redBox($filter->body);
        if ($box === null) {
            $problems[] = $this->problem('outcome_bad', 'red_box_missing for '.$named, 'the filter page shows no red error box');

            return;
        }
        $text = strtolower(implode("\n", $box));
        if ($broken !== null && str_contains($text, 'search failed due to a database error')) {
            $problems[] = $this->problem('outcome_bad', 'database_error_instead_of_validation for '.$named, implode(' / ', $box));

            return;
        }
        if ($verdict->kind === 'either') {
            return;
        }

        $attributes = static fn (string $field): string => Query::attribute($field);
        if ($verdict->anyOfFaults) {
            $any = false;
            foreach ($verdict->faults as $field) {
                $any = $any || str_contains($text, $attributes($field));
            }
            if (! $any) {
                $problems[] = $this->problem('outcome_bad', 'red_box_names_neither_year_field', implode(' / ', $box));
            }

            return;
        }
        foreach ($verdict->faults as $field) {
            if (! str_contains($text, $attributes($field))) {
                $problems[] = $this->problem('outcome_bad', 'red_box_does_not_name: '.$field, 'box says: '.implode(' / ', $box));
            }
        }
        if (count($verdict->faults) === 1) {
            $allowed = array_merge($verdict->faults, $verdict->optionalFaults);
            foreach (Spec::CHECKED_FIELDS as $field) {
                if (! in_array($field, $allowed, true) && str_contains($text, $attributes($field))) {
                    $problems[] = $this->problem('outcome_bad', 'red_box_names_wrong_field: '.$field.' (fault was '.$verdict->faults[0].')', 'box says: '.implode(' / ', $box));
                }
            }
        }
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  array<string, string>  $bodies
     * @param  list<array<string, list<string>>>  $headers
     * @return list<array{check: string, cause: string, detail: string}>
     */
    private function escapingProblems(array $pairs, array $bodies, array $headers): array
    {
        $problems = [];
        $haystack = implode("\n", array_map(static fn (array $p): string => $p[0]."\n".$p[1], $pairs));
        preg_match_all('/<m[0-9a-f]{10}>/', $haystack, $markers);
        foreach (array_unique($markers[0]) as $marker) {
            foreach ($bodies as $where => $body) {
                if (str_contains($body, $marker)) {
                    $problems[] = $this->problem('escaping', 'marker_shown_unescaped_in_'.str_replace(' ', '_', $where), 'raw '.$marker.' appears in the HTML');
                }
            }
        }
        foreach ($headers as $set) {
            if (isset($set['x-injected'])) {
                $problems[] = $this->problem('escaping', 'injected_response_header', 'a header named X-Injected was sent by the app');
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $sem
     * @return list<string>
     */
    private function activeFields(array $sem): array
    {
        $active = [];
        foreach ($sem['lists'] ?? [] as $field => $ids) {
            if ($ids !== []) {
                $active[] = $field;
            }
        }
        if (($sem['substances'] ?? []) !== []) {
            $active[] = 'substances';
        }
        foreach (['year_from', 'year_to'] as $field) {
            if (($sem[$field] ?? null) !== null) {
                $active[] = $field;
            }
        }
        if ((int) ($sem['display'] ?? 0) === 1) {
            $active[] = 'displayOption';
        }
        if ((int) ($sem['page'] ?? 1) > 1) {
            $active[] = 'page';
        }

        return $active;
    }

    /**
     * @param  list<int>  $ids
     */
    private function head(array $ids): string
    {
        return '['.implode(',', array_slice($ids, 0, 6)).(count($ids) > 6 ? ',...' : '').']';
    }

    /**
     * @return array{check: string, cause: string, detail: string}
     */
    public function problem(string $check, string $cause, string $detail): array
    {
        return ['check' => $check, 'cause' => $cause, 'detail' => $detail];
    }
}
