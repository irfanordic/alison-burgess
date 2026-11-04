<?php

namespace App\Http\Controllers;

use App\Models\DataExport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/exports/{id}/download — the signed, 5-minute link from DataExportController::link.
 *
 * Same idea as document downloads: the signature is the permission (only an owner
 * could get one minted, and it was audited), so the firm scope is lifted here.
 */
class DataExportDownloadController extends Controller
{
    public function __invoke(int $id): StreamedResponse
    {
        $export = DataExport::withoutGlobalScopes()->findOrFail($id);
        abort_unless($export->isDownloadable(), 410, 'This export has expired.');

        $name = 'alison-burgess-export-'.$export->created_at->format('Y-m-d').'.zip';

        return Storage::disk($export->disk)->download($export->path, $name, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
