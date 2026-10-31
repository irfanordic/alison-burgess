<?php

namespace App\Http\Controllers;

use App\Models\DocumentVersion;
use App\Models\Scopes\FirmScope;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/document-versions/{id}/download?expires=…&signature=…
 *
 * Reached only through a signed link from DocumentController::link (the `signed`
 * middleware rejects a missing, edited or expired signature with 403). The link
 * itself is the permission, so there's no logged-in user here — which is why the
 * firm scope is switched off for this one lookup.
 */
class DocumentDownloadController extends Controller
{
    public function __invoke(int $id): StreamedResponse
    {
        $version = DocumentVersion::withoutGlobalScope(FirmScope::class)->findOrFail($id);

        // Streamed, so a 50 MB file isn't loaded into memory. "attachment" makes the
        // browser save it rather than open it inside our site, and nosniff stops the
        // browser second-guessing the type (e.g. running an "image" as a web page).
        return Storage::disk($version->disk)->download($version->path, $version->original_name, [
            'Content-Type' => $version->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
