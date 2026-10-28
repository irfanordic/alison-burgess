<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\MeController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Lets the frontend (and uptime monitors) check the API and database are reachable.
Route::get('/health', function () {
    try {
        DB::select('select 1');
        $database = 'ok';
    } catch (Throwable) {
        $database = 'unreachable';
    }

    return response()->json([
        'status' => $database === 'ok' ? 'ok' : 'degraded',
        'database' => $database,
    ], $database === 'ok' ? 200 : 503);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', MeController::class);
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});
