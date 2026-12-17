<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Query;

/**
 * Checks that need no SQL: the answers of related requests must agree with each other.
 *
 * repeat (the same request twice), encoding (field[]=5 versus field=["5"] versus field=[5]), param_order (the
 * same parameters in another order), union (count(A or B) between max(count A, count B) and count A + count B)
 * and pages (the pages of one result together hold no id twice and each full page has 100 rows).
 */
final class ConsistencyCheck
{
    public function __construct(private readonly State $state) {}

    /**
     * @param  array<string, mixed>  $d
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function run(array $d): array
    {
        $state = $this->state;
        $check = 'cons_'.$d['op'];
        $problems = [];
        $answers = [];

        foreach ($d['requests'] as $i => $pairs) {
            $mark = $state->log->mark();
            $resp = Http::make()->get((string) $d['path'], Query::build($pairs));
            $state->requests++;
            if ($resp->isTransportFailure()) {
                if (! $state->alive()) {
                    $state->abort($d, 'The server stopped answering (no TCP connection) during a consistency check: '.$resp->error);

                    return [State::problem($check, 'server_down', $resp->error)];
                }
                $problems[] = State::problem('health_time', 'no_answer: consistency '.$d['op'], $resp->error);

                continue;
            }
            if ($resp->elapsed > Config::SLOW_SECONDS) {
                $problems[] = State::problem('health_time', 'slower_than_30_s: consistency '.$d['op'], sprintf('%.1f s', $resp->elapsed));
            }
            if ($resp->status >= 500) {
                $problems[] = State::problem('health_5xx', 'http_'.$resp->status.': consistency '.$d['op'], 'request '.($i + 1).' of '.$d['label']);

                continue;
            }
            if ($resp->status !== 200 || ! Html::isResults($resp->body)) {
                $problems[] = State::problem($check, 'good_request_not_answered: '.$d['op'], 'HTTP '.$resp->status.' for request '.($i + 1).' of '.$d['label']);

                continue;
            }
            $answers[$i] = ['ids' => array_column(Html::rows($resp->body), 'id'), 'count' => Html::matched($resp->body)];
            foreach ($state->log->errorsSince($mark) as $line) {
                $problems[] = State::problem('health_log', 'log_error: '.(string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90)), $line);
            }
        }

        if (count($answers) === count($d['requests'])) {
            $this->compare($d, $check, $answers, $problems);
        }
        foreach (array_unique([$check, 'health_time', 'health_5xx', 'health_log']) as $name) {
            $state->count($name, ! in_array($name, array_column($problems, 'check'), true));
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<int, array{ids: list<int>, count: ?int}>  $answers
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    private function compare(array $d, string $check, array $answers, array &$problems): void
    {
        $label = (string) $d['label'];
        switch ($d['op']) {
            case 'repeat':
            case 'encoding':
            case 'param_order':
                foreach ($answers as $i => $answer) {
                    if ($answer !== $answers[0]) {
                        $problems[] = State::problem($check, $d['op'].'_answers_differ: '.$d['field'], sprintf('%s: request %d gives count %s ids %s, request 1 gives count %s ids %s', $label, $i + 1, var_export($answer['count'], true), $this->head($answer['ids']), var_export($answers[0]['count'], true), $this->head($answers[0]['ids'])));

                        return;
                    }
                }
                break;
            case 'union':
                [$a, $b, $both] = [(int) $answers[0]['count'], (int) $answers[1]['count'], (int) $answers[2]['count']];
                if ($both > $a + $b) {
                    $problems[] = State::problem($check, 'union_bigger_than_sum: '.$d['field'], "{$label}: count(A or B)={$both} > count(A)={$a} + count(B)={$b}");
                } elseif ($both < max($a, $b)) {
                    $problems[] = State::problem($check, 'union_smaller_than_part: '.$d['field'], "{$label}: count(A or B)={$both} < max(count(A)={$a}, count(B)={$b})");
                }
                break;
            case 'pages':
                $seen = [];
                $last = count($answers) - 1;
                foreach ($answers as $i => $answer) {
                    foreach ($answer['ids'] as $id) {
                        if (isset($seen[$id])) {
                            $problems[] = State::problem($check, 'id_on_two_pages: '.$d['field'], "{$label}: id {$id} is on page ".$seen[$id].' and page '.($i + 1));

                            return;
                        }
                        $seen[$id] = $i + 1;
                    }
                    $expectedRows = min(Settings::PAGE_SIZE, max(0, (int) $answer['count'] - $i * Settings::PAGE_SIZE));
                    if ($i < $last && count($answer['ids']) !== Settings::PAGE_SIZE && $expectedRows === Settings::PAGE_SIZE) {
                        $problems[] = State::problem($check, 'short_page: '.$d['field'], "{$label}: page ".($i + 1).' has '.count($answer['ids']).' rows');

                        return;
                    }
                    if ($answer['count'] !== $answers[0]['count']) {
                        $problems[] = State::problem($check, 'count_changes_between_pages: '.$d['field'], "{$label}: page 1 count {$answers[0]['count']}, page ".($i + 1).' count '.var_export($answer['count'], true));

                        return;
                    }
                }
                break;
        }
    }

    /**
     * @param  list<int>  $ids
     */
    private function head(array $ids): string
    {
        return '['.implode(',', array_slice($ids, 0, 6)).(count($ids) > 6 ? ',...' : '').']';
    }
}
