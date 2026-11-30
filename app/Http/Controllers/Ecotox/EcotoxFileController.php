<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\Ecotox\EcotoxFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download of an uploaded Ecotox file (legacy fileAccess.php): found by the legacy file id the record holds and its
 * source, sent inline under its original name. The route needs login and the Ecotox roles.
 */
class EcotoxFileController extends Controller
{
    public function download(string $source, string $fileId): StreamedResponse
    {
        $file = EcotoxFile::query()
            ->with('file:id,original_name,file_path')
            ->where('legacy_file_id', (int) $fileId)
            ->where('file_source', (int) $source)
            ->first()?->file;

        abort_if($file === null || $file->file_path === null || ! Storage::disk('public')->exists($file->file_path), 404);

        return Storage::disk('public')->response($file->file_path, (string) $file->original_name, [], 'inline');
    }
}
