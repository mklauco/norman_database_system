<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Reads what the application wrote to its log while one request was running, by byte offset.
 */
final class LogTail
{
    public function __construct(private readonly string $file) {}

    public function available(): bool
    {
        return is_file($this->file) && is_readable($this->file);
    }

    public function mark(): int
    {
        clearstatcache(true, $this->file);

        return is_file($this->file) ? (int) filesize($this->file) : 0;
    }

    /**
     * ERROR and worse lines written since the mark (message part only).
     *
     * @return list<string>
     */
    public function errorsSince(int $offset): array
    {
        clearstatcache(true, $this->file);
        if (! is_file($this->file)) {
            return [];
        }
        $size = (int) filesize($this->file);
        if ($size < $offset) {
            $offset = 0;
        }
        if ($size === $offset) {
            return [];
        }
        $handle = fopen($this->file, 'rb');
        if ($handle === false) {
            return [];
        }
        fseek($handle, $offset);
        $chunk = (string) fread($handle, min(2_000_000, $size - $offset));
        fclose($handle);

        preg_match_all('/^\[\d{4}-\d\d-\d\d[ T][^\]]*\] [\w.\-]+\.(?:ERROR|CRITICAL|ALERT|EMERGENCY): ([^\r\n]*)/m', $chunk, $matches);

        return array_map(static fn (string $line): string => mb_substr($line, 0, 300), $matches[1]);
    }
}
