<?php

namespace App\Jobs;

use App\Actions\BuildFirmExport;
use App\Models\DataExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Builds a firm's export in the background: copying every document can take
 * minutes, far longer than anyone should watch a spinner.
 */
class BuildDataExport implements ShouldQueue
{
    use Queueable;

    /** One attempt: a half-built export is marked failed and the owner simply asks again. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $dataExportId) {}

    public function handle(BuildFirmExport $build): void
    {
        // "Claim" the export in one UPDATE … WHERE status = 'queued'. If the queue ever
        // hands this job out twice (it re-offers jobs that run longer than retry_after),
        // only one copy gets a row back; the other stops here.
        $claimed = DataExport::withoutGlobalScopes()
            ->whereKey($this->dataExportId)
            ->where('status', DataExport::STATUS_QUEUED)
            ->update(['status' => DataExport::STATUS_RUNNING, 'started_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $build->handle(DataExport::withoutGlobalScopes()->findOrFail($this->dataExportId));
    }

    /** IDs only in the log (PRD §10): the export is full of client data. */
    public function failed(?Throwable $exception): void
    {
        DataExport::withoutGlobalScopes()->whereKey($this->dataExportId)->update([
            'status' => DataExport::STATUS_FAILED,
            'error' => 'The export could not be built. Please try again.',
            'completed_at' => now(),
        ]);

        Log::error('Data export failed', [
            'data_export_id' => $this->dataExportId,
            'error' => $exception ? $exception::class : null,
        ]);
    }
}
