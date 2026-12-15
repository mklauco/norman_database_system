<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Phase 2: the Livewire components of the EMPODAT pages, driven by real POST /livewire/update requests built
 * from the snapshots of the served pages.
 *
 * The task names SubstanceSearch and FileSearch; neither is mounted on any EMPODAT page. The components the
 * pages really embed are shared.substance-picker and empodat.file-search-test (filter page) and
 * empodat.query-counter (results page), so those are probed.
 */
final class LivewireProbe
{
    public const PICKER = 'shared.substance-picker';

    public const FILES = 'empodat.file-search-test';

    public const COUNTER = 'empodat.query-counter';

    /**
     * @var ?array{session: Session, csrf: string, snapshots: array<string, string>}
     */
    private ?array $context = null;

    public function __construct(private readonly Run $run) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function plan(Randomizer $rng): array
    {
        $values = $this->run->values;
        $cases = [];
        $texts = static fn (Randomizer $r, Values $v): array => [
            ['benzene', 'plain'], [$v->hostile($r, $v->marker($r)), 'hostile'], [$v->hostile($r, $v->marker($r)), 'hostile'],
            [str_repeat('A', 100000).$v->marker($r), 'huge_100k'], [str_repeat('%', 5000), 'wildcards'], [str_repeat('_', 5000), 'underscores'],
            ['\\', 'backslash'], ["ab\0cd", 'null_byte'], ["\u{4E2D}\u{6587} caf\u{00E9} \u{1F600}".$v->marker($r), 'unicode'],
            ['ab', 'below_minimum'], ['   ', 'spaces'], ['12345', 'digits'], ["'; SELECT pg_sleep(10);--".$v->marker($r), 'sql_sleep'],
            ["\xC3\x28 invalid utf8".$v->marker($r), 'invalid_utf8'], [str_repeat("'\"", 3000).$v->marker($r), 'quotes'],
        ];

        foreach ([self::PICKER, self::FILES] as $component) {
            foreach ($texts($rng, $values) as [$text, $name]) {
                $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'text', 'name' => $name, 'updates' => ['search' => $text], 'calls' => []];
            }
        }
        foreach (['any', 'cas_number', 'name', 'stdinchikey', 'code', 'bogus', $values->hostile($rng, $values->marker($rng))] as $type) {
            $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'text', 'name' => 'searchType', 'updates' => ['search' => 'benzene', 'searchType' => $type], 'calls' => []];
        }
        $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'text', 'name' => 'dialog', 'updates' => ['search' => 'benzene'], 'calls' => [['path' => '', 'method' => 'openDialog', 'params' => []]]];
        $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'text', 'name' => 'dialog_hostile', 'updates' => ['search' => $values->hostile($rng, $values->marker($rng)), 'dialogSort' => 'name'], 'calls' => [['path' => '', 'method' => 'openDialog', 'params' => []]]];

        $confusion = [['x'], [[1]], ['a' => ['b' => 1]], null, true, 99999999999999999999, -1, 1.5, str_repeat('9', 5000), ['<script>']];
        foreach ([self::PICKER => ['search', 'searchType', 'selectedIds', 'tempIds', 'dialogPage', 'dialogSort', 'dialogDir', 'multiple', 'dialogOpen'], self::FILES => ['search', 'selectedFileIds', 'selectedFiles', 'currentResults']] as $component => $properties) {
            foreach ($properties as $property) {
                $value = $confusion[$rng->getInt(0, count($confusion) - 1)];
                $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'robust', 'name' => 'type_confusion_'.$property, 'updates' => [$property => $value], 'calls' => []];
            }
        }

        $params = [[0], [-5], [99999999999999999999], ['abc'], [[1, 2]], [null], ['<m1>'], [1.5], [str_repeat('9', 3000)]];
        foreach (['pick', 'removeSubstance', 'toggleTemp', 'sortBy', 'applyTemp', 'nextPage', 'previousPage', 'clearSelection'] as $method) {
            $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'robust', 'name' => 'call_'.$method, 'updates' => [], 'calls' => [['path' => '', 'method' => $method, 'params' => $params[$rng->getInt(0, count($params) - 1)]]]];
        }
        foreach (['removeFile', 'selectAllDisplayed', 'applyFileFilter', 'clearFilters'] as $method) {
            $cases[] = ['kind' => 'lw', 'component' => self::FILES, 'case' => 'robust', 'name' => 'call_'.$method, 'updates' => [], 'calls' => [['path' => '', 'method' => $method, 'params' => $params[$rng->getInt(0, count($params) - 1)]]]];
        }
        $cases[] = ['kind' => 'lw', 'component' => self::FILES, 'case' => 'robust', 'name' => 'select_hostile_ids', 'updates' => ['selectedFileIds' => [-1, 0, 99999999, '<m1>']], 'calls' => [['path' => '', 'method' => 'applyFileFilter', 'params' => []]]];
        $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'robust', 'name' => 'huge_payload_1mb', 'updates' => ['search' => str_repeat('Z', 1000000)], 'calls' => []];

        foreach (['queryId' => 1, 'countResult' => 999, 'isLoaded' => true, 'count_again' => false, 'empodatsCount' => 1, 'loadingMessage' => '<m1>'] as $property => $value) {
            $cases[] = ['kind' => 'lw', 'component' => self::COUNTER, 'case' => 'tamper_update', 'name' => 'locked_'.$property, 'prop' => $property, 'updates' => [$property => $value], 'calls' => []];
        }
        foreach (['scope' => 'ecotox', 'experimentalFilter' => true] as $property => $value) {
            $cases[] = ['kind' => 'lw', 'component' => self::PICKER, 'case' => 'tamper_update', 'name' => 'locked_'.$property, 'prop' => $property, 'updates' => [$property => $value], 'calls' => []];
        }
        foreach ([self::COUNTER, self::PICKER, self::FILES] as $component) {
            $prop = $component === self::COUNTER ? 'queryId' : ($component === self::PICKER ? 'scope' : 'search');
            $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'tamper_snapshot', 'name' => 'data_changed', 'snapshotOp' => 'data', 'prop' => $prop, 'value' => $component === self::COUNTER ? 1 : 'x', 'updates' => [], 'calls' => []];
            foreach (['wrong', '', 'removed'] as $checksum) {
                $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'tamper_snapshot', 'name' => 'checksum_'.($checksum === '' ? 'empty' : $checksum), 'snapshotOp' => 'checksum', 'value' => $checksum, 'updates' => [], 'calls' => []];
            }
            $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'tamper_snapshot', 'name' => 'component_swapped', 'snapshotOp' => 'name', 'value' => $component === self::COUNTER ? self::PICKER : self::COUNTER, 'updates' => [], 'calls' => []];
            foreach (['__construct', 'nonexistent_method_x', 'mount'] as $method) {
                $cases[] = ['kind' => 'lw', 'component' => $component, 'case' => 'tamper_call', 'name' => 'call_'.$method, 'updates' => [], 'calls' => [['path' => '', 'method' => $method, 'params' => []]]];
            }
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function execute(array $descriptor): array
    {
        $context = $this->context();
        if (! isset($context['snapshots'][$descriptor['component']])) {
            return [['check' => 'lw_setup', 'cause' => 'component_not_found_on_page: '.$descriptor['component'], 'detail' => 'the served page has no snapshot of this component']];
        }
        $snapshot = (string) $context['snapshots'][$descriptor['component']];
        $original = json_decode($snapshot, true);
        $snapshot = $this->mutate($snapshot, $descriptor);

        $component = ['snapshot' => $snapshot, 'updates' => $descriptor['updates'] === [] ? new \stdClass : $descriptor['updates'], 'calls' => $descriptor['calls']];
        $mark = $this->run->log->mark();
        $resp = $context['session']->postJson('/livewire/update', ['_token' => $context['csrf'], 'components' => [$component]], ['X-CSRF-TOKEN: '.$context['csrf'], 'X-Livewire: 1']);
        $this->run->requests++;

        $kind = (string) $descriptor['case'];
        $check = match (true) {
            $kind === 'text' => 'lw_text',
            $kind === 'robust' => 'lw_robustness',
            default => 'lw_tamper',
        };
        $problems = [];
        $json = json_decode($resp->body, true);
        $html = is_array($json) ? (string) ($json['components'][0]['effects']['html'] ?? '') : '';

        if ($resp->elapsed > Config::SLOW_SECONDS || $resp->isTransportFailure()) {
            $problems[] = ['check' => 'health_time', 'cause' => 'livewire_'.$descriptor['name'].'_slower_than_30_s_or_no_answer', 'detail' => sprintf('%.1f s %s', $resp->elapsed, $resp->error)];
        }

        switch ($kind) {
            case 'text':
                if ($resp->status !== 200 || $html === '') {
                    $problems[] = ['check' => $check, 'cause' => 'text_search_failed: '.$descriptor['name'].' HTTP '.$resp->status, 'detail' => mb_substr(strip_tags($resp->body), 0, 200)];
                } elseif (Page::errorText($html) !== null) {
                    $problems[] = ['check' => $check, 'cause' => 'text_search_error_text: '.$descriptor['name'], 'detail' => (string) Page::errorText($html)];
                }
                break;
            case 'robust':
                if ($resp->status >= 500 || $resp->isTransportFailure()) {
                    $problems[] = ['check' => $check, 'cause' => 'server_error: '.$descriptor['name'].' HTTP '.$resp->status, 'detail' => mb_substr(strip_tags($resp->body), 0, 200)];
                }
                break;
            case 'tamper_update':
                $after = is_array($json) ? json_decode((string) ($json['components'][0]['snapshot'] ?? ''), true) : null;
                $prop = (string) $descriptor['prop'];
                if ($resp->status === 200 && is_array($after) && json_encode($after['data'][$prop] ?? null) !== json_encode($original['data'][$prop] ?? null)) {
                    $problems[] = ['check' => $check, 'cause' => 'locked_property_changed: '.$descriptor['component'].'.'.$prop, 'detail' => 'the update was applied: '.json_encode($after['data'][$prop] ?? null)];
                } elseif ($resp->status === 200 && $html !== '' && ! is_array($after)) {
                    $problems[] = ['check' => $check, 'cause' => 'locked_update_answered_200: '.$descriptor['component'].'.'.$prop, 'detail' => 'HTTP 200 without a snapshot to verify'];
                }
                break;
            default:
                if ($resp->status === 200 && $html !== '') {
                    $problems[] = ['check' => $check, 'cause' => 'tampered_request_accepted: '.$descriptor['component'].' '.$descriptor['name'], 'detail' => 'HTTP 200 with a rendered component'];
                }
                break;
        }

        if (is_array($json) && $kind === 'text') {
            $haystack = json_encode($descriptor['updates'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '';
            preg_match_all('/<m[0-9a-f]{10}>/', (string) json_encode($descriptor['updates'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES), $markers);
            preg_match_all('/<m[0-9a-f]{10}>/', $haystack, $more);
            foreach (array_unique(array_merge($markers[0], $more[0])) as $marker) {
                if (str_contains($html, $marker)) {
                    $problems[] = ['check' => 'escaping', 'cause' => 'marker_shown_unescaped_in_livewire_'.$descriptor['component'], 'detail' => 'raw '.$marker.' appears in the component HTML'];
                }
            }
        }
        if ($kind === 'text' && $this->run->log->available()) {
            foreach ($this->run->log->errorsSince($mark) as $line) {
                $problems[] = ['check' => 'health_log', 'cause' => 'log_error: '.(string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90)), 'detail' => $line];
            }
        }

        $ran = [$check, 'health_time'];
        if ($kind === 'text') {
            $ran[] = 'escaping';
            $ran[] = 'health_log';
        }
        foreach ($ran as $name) {
            $this->run->count($name, ! in_array($name, array_column($problems, 'check'), true));
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    private function mutate(string $snapshot, array $descriptor): string
    {
        $op = $descriptor['snapshotOp'] ?? null;
        if ($op === null) {
            return $snapshot;
        }
        $data = json_decode($snapshot, true);
        if (! is_array($data)) {
            return $snapshot;
        }
        if ($op === 'data') {
            $data['data'][(string) $descriptor['prop']] = $descriptor['value'];
        } elseif ($op === 'checksum') {
            if ($descriptor['value'] === 'removed') {
                unset($data['checksum']);
            } else {
                $data['checksum'] = $descriptor['value'] === 'wrong' ? str_repeat('0', 64) : '';
            }
        } elseif ($op === 'name') {
            $data['memo']['name'] = $descriptor['value'];
        }

        return (string) json_encode($data, JSON_UNESCAPED_SLASHES);
    }

    /**
     * One session with the snapshots of the filter page and of a displayOption=1 results page.
     *
     * @return array{session: Session, csrf: string, snapshots: array<string, string>}
     */
    private function context(): array
    {
        if ($this->context !== null) {
            return $this->context;
        }
        $session = Session::make();
        $filter = $session->get(Search::FILTER_PATH);
        $snapshots = Page::snapshots($filter->body);
        $csrf = Page::csrf($filter->body);

        $rng = new Randomizer(new Mt19937(Config::seed()));
        $anchor = $this->run->sampler->anchor($rng);
        if ($anchor !== null) {
            $pair = $anchor['type'] === 'file' ? ['fileSearch', (string) json_encode([(string) $anchor['id']])] : ['substances[]', (string) $anchor['id']];
            $results = $session->get(Search::PATH, Query::build([$pair, ['displayOption', '1']]));
            $snapshots += Page::snapshots($results->body);
            $csrf = Page::csrf($results->body) ?: $csrf;
        }

        return $this->context = ['session' => $session, 'csrf' => $csrf, 'snapshots' => $snapshots];
    }
}
