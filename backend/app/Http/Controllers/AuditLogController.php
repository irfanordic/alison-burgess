<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    /** The current firm's audit log, newest first. Owners only. */
    public function index(): JsonResponse
    {
        Gate::authorize('view-audit-log');

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->latest('id')
            ->paginate(50);

        return response()->json($logs);
    }
}
