<?php

namespace App\Http\Controllers;

use App\Jobs\BuildDataExport;
use App\Models\DataExport;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * Settings → Export (F9). Owners only: a full export is every client's file at once.
 */
class DataExportController extends Controller
{
    /** The download link works this long, like document links. */
    public const LINK_MINUTES = 5;

    /** GET /api/exports — the last few exports and their status. */
    public function index(): JsonResponse
    {
        Gate::authorize('export-firm-data');

        $exports = DataExport::with('requester:id,name')->latest('id')->limit(10)->get();

        return response()->json(['data' => $exports->map($this->present(...))]);
    }

    /** POST /api/exports — start building a new export. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('export-firm-data');

        if (DataExport::whereIn('status', [DataExport::STATUS_QUEUED, DataExport::STATUS_RUNNING])->exists()) {
            return response()->json(['message' => 'An export is already being prepared. It will appear here when it’s ready.'], 409);
        }

        $export = DataExport::forceCreate(['requested_by' => $request->user()->id]);
        Audit::record('firm.export_requested', $export);

        BuildDataExport::dispatch($export->id);

        return response()->json(['data' => $this->present($export->load('requester:id,name'))], 202);
    }

    /** POST /api/exports/{export}/link — a short-lived download link, recorded in the audit log. */
    public function link(DataExport $export): JsonResponse
    {
        Gate::authorize('export-firm-data');

        if (! $export->isDownloadable()) {
            return response()->json(['message' => 'This export isn’t available to download any more.'], 410);
        }

        $expiresAt = now()->addMinutes(self::LINK_MINUTES);
        $url = URL::temporarySignedRoute('exports.download', $expiresAt, ['id' => $export->id], absolute: false);

        Audit::record('firm.export_downloaded', $export, metadata: ['expires_at' => $expiresAt->toIso8601String()]);

        return response()->json(['url' => $url, 'expires_at' => $expiresAt->toIso8601String()]);
    }

    /** @return array<string, mixed> */
    private function present(DataExport $export): array
    {
        return [
            'id' => $export->id,
            'status' => $export->status,
            'requested_by' => $export->requester?->name,
            'size' => $export->size,
            'file_count' => $export->file_count,
            'error' => $export->error,
            'created_at' => $export->created_at?->toIso8601String(),
            'completed_at' => $export->completed_at?->toIso8601String(),
            'expires_at' => $export->expires_at?->toIso8601String(),
            'downloadable' => $export->isDownloadable(),
        ];
    }
}
