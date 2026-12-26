<?php

declare(strict_types=1);

namespace App\Services\Empodat;

use RuntimeException;
use ZipArchive;

/**
 * Writes an EMPODAT CSV export: one part file per matrix group, opened on
 * first use. finish() turns them into the single CSV registered for the
 * export, or into a ZIP with one CSV per group.
 */
final class EmpodatExportWriter
{
    /**
     * @var array<string, resource> group => open part file
     */
    private array $handles = [];

    private int $records = 0;

    /**
     * @param  string  $directory  absolute path of the export directory
     * @param  string  $filename  the `.csv` name registered for the export
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $filename,
    ) {}

    public static function zipName(string $filename): string
    {
        return (preg_replace('/\.csv$/i', '', $filename) ?? $filename).'.zip';
    }

    /**
     * @param  list<string>  $values
     */
    public function add(string $group, array $values): void
    {
        $this->write($this->handle($group), $values);
        $this->records++;
    }

    public function records(): int
    {
        return $this->records;
    }

    /**
     * @return string name of the finished file in the export directory
     */
    public function finish(): string
    {
        if ($this->handles === []) {
            $this->handle(EmpodatExportLayouts::FALLBACK_GROUP);
        }

        $groups = array_keys($this->handles);

        foreach ($groups as $group) {
            if (! fclose($this->handles[$group])) {
                throw new RuntimeException('Failed to close export file: '.$this->partPath($group));
            }

            unset($this->handles[$group]);
        }

        if (count($groups) === 1) {
            if (! rename($this->partPath($groups[0]), $this->path($this->filename))) {
                throw new RuntimeException('Failed to create export file: '.$this->path($this->filename));
            }

            return $this->filename;
        }

        $this->zip($groups);

        return self::zipName($this->filename);
    }

    /**
     * Removes every file this export may have left: parts, ZIP and target.
     */
    public function discard(): void
    {
        foreach ($this->handles as $handle) {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        $this->handles = [];
        $this->records = 0;

        $paths = [$this->path($this->filename), $this->path(self::zipName($this->filename))];

        foreach (EmpodatExportLayouts::groups() as $group) {
            $paths[] = $this->partPath($group);
        }

        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @param  list<string>  $groups
     */
    private function zip(array $groups): void
    {
        $zipPath = $this->path(self::zipName($this->filename));
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create ZIP file: {$zipPath}");
        }

        foreach ($groups as $group) {
            if (! $zip->addFile($this->partPath($group), EmpodatExportLayouts::fileLabel($group).'.csv')) {
                throw new RuntimeException("Cannot add the {$group} CSV to the ZIP file: {$zipPath}");
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException("Failed to write ZIP file: {$zipPath}");
        }

        foreach ($groups as $group) {
            unlink($this->partPath($group));
        }
    }

    /**
     * @return resource
     */
    private function handle(string $group)
    {
        if (isset($this->handles[$group])) {
            return $this->handles[$group];
        }

        $path = $this->partPath($group);
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException("Cannot open file for writing: {$path}");
        }

        $this->handles[$group] = $handle;

        // UTF-8 BOM for Excel compatibility
        fwrite($handle, "\xEF\xBB\xBF");

        foreach (EmpodatExportLayouts::headerRows($group) as $headerRow) {
            $this->write($handle, $headerRow);
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $values
     */
    private function write($handle, array $values): void
    {
        // Empty escape: every quote is doubled (RFC 4180), so Excel splits `\"` correctly.
        if (fputcsv($handle, $values, escape: '') === false) {
            throw new RuntimeException('Failed to write to the export file of '.$this->filename);
        }
    }

    private function path(string $name): string
    {
        return $this->directory.'/'.$name;
    }

    private function partPath(string $group): string
    {
        return $this->path($this->filename.'.part-'.EmpodatExportLayouts::fileLabel($group));
    }
}
