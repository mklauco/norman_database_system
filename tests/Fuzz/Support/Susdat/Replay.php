<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use stdClass;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Query;

/**
 * Builds the curl commands that replay a case descriptor.
 */
final class Replay
{
    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<string>
     */
    public static function lines(array $descriptor): array
    {
        switch ($descriptor['kind'] ?? 'get') {
            case 'meta':
                $lines = [];
                foreach ($descriptor['requests'] as $pairs) {
                    $lines[] = Query::curlGet((string) $descriptor['path'], Query::build($pairs));
                }

                return $lines;
            case 'lw':
                $body = json_encode(['_token' => '<csrf-token of the filter page>', 'components' => [['snapshot' => '<wire:snapshot of '.Settings::LIVEWIRE_COMPONENT.' from the filter page>', 'updates' => $descriptor['updates'] === [] ? new stdClass : $descriptor['updates'], 'calls' => []]]], JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

                return [sprintf(
                    "curl -sS -b /tmp/fz.jar -H 'Host: %s' -H 'X-Livewire: 1' -H 'X-CSRF-TOKEN: <csrf-token>' -H 'Content-Type: application/json' --data %s %s",
                    Config::host(),
                    escapeshellarg(mb_substr((string) $body, 0, 600)),
                    escapeshellarg(Config::baseUrl().'/livewire/update')
                )];
            default:
                $query = $descriptor['raw'] ?? Query::build($descriptor['pairs']);
                $kind = (string) ($descriptor['verdict']['kind'] ?? 'good');
                $jar = in_array($kind, ['bad', 'either'], true);
                $url = Config::baseUrl().$descriptor['path'].($query === '' ? '' : '?'.$query);
                $lines = [sprintf(
                    "curl -sS -g %s-e %s -H 'Host: %s' -o /dev/null -w '%%{http_code} %%{redirect_url}\\n' %s",
                    $jar ? '-c /tmp/fz.jar -b /tmp/fz.jar ' : '',
                    escapeshellarg(Settings::filterUrl()),
                    Config::host(),
                    escapeshellarg(mb_substr($url, 0, 1500))
                )];
                if ($jar) {
                    $lines[] = sprintf(
                        "curl -sS -g -c /tmp/fz.jar -b /tmp/fz.jar -H 'Host: %s' %s | grep -A6 'bg-red-100 border border-red-400 text-red-700 px-4'",
                        Config::host(),
                        escapeshellarg(Settings::filterUrl())
                    );
                }

                return $lines;
        }
    }
}
