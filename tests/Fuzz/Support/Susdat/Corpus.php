<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Finding;

/**
 * The SUSDAT regression corpus: every reproduced finding is stored and replayed first in later runs.
 */
final class Corpus
{
    public static function save(Finding $finding): void
    {
        $dir = Settings::corpusDir();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $descriptor = self::wrap($finding->descriptor);
        $name = substr(sha1((string) json_encode($descriptor)), 0, 16).'.json';
        file_put_contents($dir.'/'.$name, json_encode([
            'check' => $finding->check,
            'cause' => $finding->cause,
            'detail' => $finding->detail,
            'phase' => $finding->phase,
            'curl' => $finding->curl,
            'descriptor' => $descriptor,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n");
    }

    /**
     * @return list<array{file: string, check: string, cause: string, phase: string, descriptor: array<string, mixed>}>
     */
    public static function load(): array
    {
        $entries = [];
        foreach (glob(Settings::corpusDir().'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data) || ! isset($data['descriptor'])) {
                continue;
            }
            $entries[] = [
                'file' => $file,
                'check' => (string) ($data['check'] ?? ''),
                'cause' => (string) ($data['cause'] ?? ''),
                'phase' => (string) ($data['phase'] ?? ''),
                'descriptor' => self::unwrap($data['descriptor']),
            ];
        }

        return $entries;
    }

    public static function remove(string $file): void
    {
        if (is_file($file)) {
            unlink($file);
        }
    }

    private static function wrap(mixed $value): mixed
    {
        if (is_string($value)) {
            return 'b64:'.base64_encode($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = self::wrap($item);
            }

            return $out;
        }

        return $value;
    }

    private static function unwrap(mixed $value): mixed
    {
        if (is_string($value)) {
            return str_starts_with($value, 'b64:') ? (string) base64_decode(substr($value, 4), true) : $value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = self::unwrap($item);
            }

            return $out;
        }

        return $value;
    }
}
