<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;
use ZipArchive;

/**
 * An uploaded DCT file: allowed extension, a clean file name, not empty, and a content that matches the extension.
 * A wrong name is refused, never changed. This is no virus scan.
 */
class DctUploadedFile implements ValidationRule
{
    public const EXTENSIONS = ['xlsx', 'xls', 'xlsb', 'xlsm', 'csv', 'txt', 'zip', 'pdf'];

    public const MAX_NAME_LENGTH = 255;

    private const OLE_SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private const CHUNK_BYTES = 1048576;

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The :attribute could not be uploaded. Choose the file again.');

            return;
        }

        $name = $value->getClientOriginalName();

        if (! mb_check_encoding($name, 'UTF-8') || $name === '') {
            $fail('The file name is not valid text. Rename the file and choose it again.');

            return;
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            $fail('The file name may have at most '.self::MAX_NAME_LENGTH.' characters.');

            return;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            $fail('The file name contains control characters. Rename the file and choose it again.');

            return;
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, self::EXTENSIONS, true)) {
            $fail('The :attribute must be a file of type: '.implode(', ', self::EXTENSIONS).'.');

            return;
        }

        $path = $value->getRealPath();

        if ($path === false || ! is_file($path) || (int) filesize($path) === 0) {
            $fail('The :attribute is empty.');

            return;
        }

        if (! $this->contentMatches($path, $extension)) {
            $fail('The content of the :attribute does not match its extension ".'.$extension.'".');
        }
    }

    private function contentMatches(string $path, string $extension): bool
    {
        return match ($extension) {
            'xlsx', 'xlsm', 'xlsb' => $this->isExcelWorkbook($path),
            'zip' => $this->isZip($path),
            'xls' => $this->startsWith($path, self::OLE_SIGNATURE),
            'pdf' => $this->isPdf($path),
            default => $this->isText($path),
        };
    }

    private function isZip(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $zip->close();

        return true;
    }

    private function isExcelWorkbook(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $found = $zip->locateName('xl/workbook.xml') !== false || $zip->locateName('xl/workbook.bin') !== false;
        $zip->close();

        return $found;
    }

    private function startsWith(string $path, string $signature): bool
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = fread($handle, strlen($signature));
        fclose($handle);

        return $head === $signature;
    }

    private function isPdf(string $path): bool
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = fread($handle, 1024);
        fclose($handle);

        return is_string($head) && str_contains($head, '%PDF-');
    }

    /**
     * Readable text: no NUL or other control bytes. A UTF-16 file (byte order mark) is accepted as it is.
     */
    private function isText(string $path): bool
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $first = true;

        while (! feof($handle)) {
            $chunk = fread($handle, self::CHUNK_BYTES);

            if ($chunk === false) {
                fclose($handle);

                return false;
            }

            if ($first) {
                $first = false;

                if (str_starts_with($chunk, "\xFF\xFE") || str_starts_with($chunk, "\xFE\xFF")) {
                    fclose($handle);

                    return true;
                }
            }

            if (preg_match('/[\x00-\x08\x0B\x0E-\x19\x1C-\x1F]/', $chunk) === 1) {
                fclose($handle);

                return false;
            }
        }

        fclose($handle);

        return true;
    }
}
