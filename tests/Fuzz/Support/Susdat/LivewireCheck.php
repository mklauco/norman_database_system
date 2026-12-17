<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use stdClass;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Page;

/**
 * Drives the interactive substance box (Livewire component susdat.substance-search) with real POST requests to
 * /livewire/update built from the snapshot of the served filter page, like the browser does.
 *
 * Two expectations: "suggest" (a valid property update; the suggestion ids must equal SqlOracle::suggestions) and
 * "refuse" (a tampered value, a non-string search or an unknown searchType; the correct outcome is a refusal, which
 * means a 4xx answer or an answer without any suggestion, and never a 5xx).
 */
final class LivewireCheck
{
    /**
     * @var ?array{http: Http, csrf: string, snapshot: string}
     */
    private ?array $context = null;

    public function __construct(private readonly State $state) {}

    /**
     * @param  array<string, mixed>  $d
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function run(array $d): array
    {
        $state = $this->state;
        $field = (string) $d['field'];
        $context = $this->context();
        if ($context === null) {
            return [State::problem('lw_setup', 'component_not_found_on_filter_page', 'no snapshot of '.Settings::LIVEWIRE_COMPONENT.' in the served filter page')];
        }

        $updates = $d['updates'] === [] ? new stdClass : $d['updates'];
        $component = ['snapshot' => $context['snapshot'], 'updates' => $updates, 'calls' => []];
        $mark = $state->log->mark();
        $resp = $context['http']->postJson('/livewire/update', ['_token' => $context['csrf'], 'components' => [$component]], ['X-CSRF-TOKEN: '.$context['csrf'], 'X-Livewire: 1']);
        $state->requests++;

        $problems = [];
        $ran = ['health_time', 'health_5xx'];
        if ($resp->isTransportFailure()) {
            if (! $state->alive()) {
                $state->abort($d, 'The server stopped answering (no TCP connection) during case '.($d['case'] ?? '?').': '.$resp->error);

                return [State::problem('health_time', 'server_down: '.$field, $resp->error)];
            }
            $problems[] = State::problem('health_time', 'no_answer: '.$field, $resp->error);
        } elseif ($resp->elapsed > Config::SLOW_SECONDS) {
            $problems[] = State::problem('health_time', 'slower_than_30_s: '.$field, sprintf('%.1f s', $resp->elapsed));
        }
        if ($resp->status >= 500) {
            $problems[] = State::problem('health_5xx', 'http_'.$resp->status.': '.$field, 'Livewire update '.json_encode($d['updates'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE).' ('.($d['label'] ?? '').')');
        } elseif (! $resp->isTransportFailure()) {
            $json = json_decode($resp->body, true);
            $html = is_array($json) ? (string) ($json['components'][0]['effects']['html'] ?? '') : '';
            $found = Html::suggestions($html);
            if ($d['expect'] === 'suggest') {
                $ran[] = 'lw_suggestions';
                $this->checkSuggest($d, $resp->status, $html, $found, $problems);
            } else {
                $ran[] = 'lw_refusal';
                if ($resp->status === 200 && $found !== []) {
                    $problems[] = State::problem('lw_refusal', 'tampered_value_accepted: '.$field, count($found).' suggestions returned for '.json_encode($d['updates'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE).' ('.($d['label'] ?? '').')');
                }
            }
            $ran[] = 'escaping';
            preg_match_all('/<m[0-9a-f]{10}>/', (string) json_encode($d['updates'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES), $markers);
            foreach (array_unique($markers[0]) as $marker) {
                if (str_contains($html, $marker)) {
                    $problems[] = State::problem('escaping', 'marker_shown_unescaped_in_livewire: '.$field, 'raw '.$marker.' appears in the component HTML');
                }
            }
        }

        if ($state->log->available()) {
            $ran[] = 'health_log';
            foreach ($state->log->errorsSince($mark) as $line) {
                $problems[] = State::problem('health_log', 'log_error: '.(string) preg_replace('/\d+/', 'N', mb_substr($line, 0, 90)), $line);
            }
        }
        foreach (array_unique($ran) as $check) {
            $state->count($check, ! in_array($check, array_column($problems, 'check'), true));
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  list<int>  $found
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    private function checkSuggest(array $d, int $status, string $html, array $found, array &$problems): void
    {
        $field = (string) $d['field'];
        if ($status !== 200) {
            $problems[] = State::problem('lw_suggestions', 'valid_update_not_answered: '.$field.' HTTP '.$status, 'term '.json_encode($d['term'], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE).' ('.($d['label'] ?? '').')');

            return;
        }
        if (Page::errorText($html) !== null) {
            $problems[] = State::problem('lw_suggestions', 'error_text_in_component: '.$field, (string) Page::errorText($html));

            return;
        }
        $expected = $this->state->oracle->suggestions((string) $d['type'], (string) $d['term']);
        if ($expected === null) {
            $this->state->referenceSkipped++;

            return;
        }
        if ($found !== $expected) {
            $problems[] = State::problem('lw_suggestions', 'wrong_suggestions: '.$d['type'].' ('.$field.')', sprintf('%s: expected %d ids %s, component shows %d ids %s', $d['label'] ?? '', count($expected), $this->head($expected), count($found), $this->head($found)));
        }
    }

    /**
     * @return ?array{http: Http, csrf: string, snapshot: string}
     */
    private function context(): ?array
    {
        if ($this->context !== null) {
            return $this->context;
        }
        $http = Http::make();
        $filter = $http->get(Settings::PATH_FILTER);
        $snapshot = Page::snapshots($filter->body)[Settings::LIVEWIRE_COMPONENT] ?? null;
        if ($snapshot === null) {
            return null;
        }

        return $this->context = ['http' => $http, 'csrf' => Page::csrf($filter->body), 'snapshot' => $snapshot];
    }

    /**
     * @param  list<int>  $ids
     */
    private function head(array $ids): string
    {
        return '['.implode(',', array_slice($ids, 0, 6)).(count($ids) > 6 ? ',...' : '').']';
    }
}
