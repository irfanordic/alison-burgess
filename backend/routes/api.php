<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ConflictCheckController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DataExportDownloadController;
use App\Http\Controllers\DeadlineController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\EmailAttachmentController;
use App\Http\Controllers\EmailFilingController;
use App\Http\Controllers\EmailSearchController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GmailConnectionController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceSettingsController;
use App\Http\Controllers\MatterController;
use App\Http\Controllers\MatterParticipantController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ProBonoReportController;
use App\Http\Controllers\PublicInvitationController;
use App\Http\Controllers\RateTierController;
use App\Http\Controllers\ReceivablesController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReminderSettingsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StageController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\TimerController;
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

// Public: the login page asks which buttons to show.
Route::get('/auth/options', [GoogleLoginController::class, 'options']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', MeController::class);
    Route::get('/dashboard', DashboardController::class);
    Route::get('/search', SearchController::class)->middleware('throttle:60,1');
    Route::get('/calendar', CalendarController::class);
    Route::get('/reminders', [ReminderController::class, 'index']);
    Route::post('/reminders/read-all', [ReminderController::class, 'readAll']);
    Route::post('/reminders/{id}/read', [ReminderController::class, 'read'])->whereNumber('id');
    Route::get('/settings/reminders', [ReminderSettingsController::class, 'show']);
    Route::put('/settings/reminders', [ReminderSettingsController::class, 'update']);
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
    Route::get('/exports', [DataExportController::class, 'index']);
    Route::post('/exports', [DataExportController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/exports/{export}/link', [DataExportController::class, 'link']);
    Route::get('/members', [MemberController::class, 'index']);
    Route::post('/invitations', [InvitationController::class, 'store']);
    Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy']);
    Route::apiResource('contacts', ContactController::class);
    Route::apiResource('conflict-checks', ConflictCheckController::class)->only(['index', 'store', 'show']);
    Route::apiResource('matters', MatterController::class)->except('destroy');
    Route::get('/matters/{matter}/close-check', [MatterController::class, 'closeCheck']);
    Route::post('/matters/{matter}/close', [MatterController::class, 'close']);
    Route::post('/matters/{matter}/reopen', [MatterController::class, 'reopen']);
    Route::post('/matters/{matter}/stage', [PipelineController::class, 'move']);
    Route::get('/pipelines/{practiceArea}', [PipelineController::class, 'show']);
    Route::put('/stages/order', [StageController::class, 'reorder']);
    Route::apiResource('stages', StageController::class)->except('show');
    Route::post('/matters/{matter}/participants', [MatterParticipantController::class, 'store']);
    Route::delete('/matters/{matter}/participants/{participant}', [MatterParticipantController::class, 'destroy'])->scopeBindings();
    Route::get('/matters/{matter}/deadlines', [DeadlineController::class, 'index']);
    Route::put('/matters/{matter}/key-dates/{trigger}', [DeadlineController::class, 'setKeyDate']);
    Route::post('/matters/{matter}/deadlines', [DeadlineController::class, 'store']);
    Route::post('/deadlines/{deadline}/confirm', [DeadlineController::class, 'confirm']);
    Route::delete('/deadlines/{deadline}', [DeadlineController::class, 'destroy']);
    Route::get('/matters/{matter}/tasks', [TaskController::class, 'index']);
    Route::post('/matters/{matter}/tasks', [TaskController::class, 'store']);
    Route::put('/tasks/{task}', [TaskController::class, 'update']);
    Route::get('/matters/{matter}/events', [EventController::class, 'index']);
    Route::post('/matters/{matter}/events', [EventController::class, 'store']);
    Route::put('/events/{event}', [EventController::class, 'update']);
    Route::post('/events/{event}/cancel', [EventController::class, 'cancel']);
    Route::get('/matters/{matter}/documents', [DocumentController::class, 'index']);
    Route::post('/matters/{matter}/documents', [DocumentController::class, 'store']);
    Route::put('/documents/{document}', [DocumentController::class, 'update']);
    Route::post('/documents/{document}/versions', [DocumentController::class, 'storeVersion']);
    Route::post('/documents/{document}/archive', [DocumentController::class, 'archive']);
    Route::post('/document-versions/{version}/link', [DocumentController::class, 'link']);
    Route::get('/gmail', [GmailConnectionController::class, 'show']);
    Route::post('/gmail/connect', [GmailConnectionController::class, 'connect']);
    Route::post('/gmail/sync', [GmailConnectionController::class, 'sync']);
    Route::delete('/gmail', [GmailConnectionController::class, 'destroy']);
    Route::get('/matters/{matter}/emails', [EmailFilingController::class, 'index']);
    Route::post('/matters/{matter}/emails', [EmailSearchController::class, 'store']);
    Route::get('/matters/{matter}/emails/search', [EmailSearchController::class, 'search'])->middleware('throttle:30,1');
    Route::post('/email-filings/{filing}/attachments', EmailAttachmentController::class);
    Route::get('/email-filings/{filing}', [EmailFilingController::class, 'show']);
    Route::post('/email-filings/{filing}/file', [EmailFilingController::class, 'file']);
    Route::post('/email-filings/{filing}/dismiss', [EmailFilingController::class, 'dismiss']);
    Route::post('/email-filings/{filing}/unfile', [EmailFilingController::class, 'unfile']);
    Route::get('/matters/{matter}/time-entries', [TimeEntryController::class, 'forMatter']);
    Route::apiResource('time-entries', TimeEntryController::class)->except('show')->parameters(['time-entries' => 'timeEntry']);
    Route::get('/timer', [TimerController::class, 'show']);
    Route::post('/timer', [TimerController::class, 'store']);
    Route::put('/timer', [TimerController::class, 'update']);
    Route::post('/timer/stop', [TimerController::class, 'stop']);
    Route::delete('/timer', [TimerController::class, 'destroy']);
    Route::get('/rate-tiers', [RateTierController::class, 'index']);
    Route::post('/rate-tiers', [RateTierController::class, 'store']);
    Route::put('/rate-tiers/{rateTier}', [RateTierController::class, 'update']);
    Route::post('/rate-tiers/{rateTier}/archive', [RateTierController::class, 'archive']);
    Route::put('/settings/time-rounding', [RateTierController::class, 'rounding']);
    Route::post('/matters/{matter}/expenses', [ExpenseController::class, 'store']);
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update']);
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy']);
    Route::get('/matters/{matter}/billing', [InvoiceController::class, 'forMatter']);
    Route::post('/matters/{matter}/invoices', [InvoiceController::class, 'store']);
    Route::get('/invoices', [InvoiceController::class, 'index']);
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update']);
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
    Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue']);
    Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void']);
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
    Route::delete('/invoice-lines/{line}', [InvoiceController::class, 'removeLine']);
    Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store']);
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy']);
    Route::get('/receivables', ReceivablesController::class);
    Route::get('/reports/pro-bono', ProBonoReportController::class);
    Route::get('/onboarding', OnboardingController::class);
    Route::get('/settings/invoices', [InvoiceSettingsController::class, 'show']);
    Route::put('/settings/invoices', [InvoiceSettingsController::class, 'update']);
    Route::post('/conflict-checks/{conflictCheck}/decision', [ConflictCheckController::class, 'decide'])->name('conflict-checks.decide');
});

// Staging's stand-in for a scheduler and queue worker; the secret header is the credential.
Route::post('/cron/run', CronController::class)->middleware('throttle:10,1');

// The signed link is the credential (see DocumentController::link). "relative" because the
// browser reaches us through the frontend's /backend proxy, so the host differs.
Route::get('/document-versions/{id}/download', DocumentDownloadController::class)
    ->whereNumber('id')
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name('document-versions.download');

// Like document downloads: the short-lived signature (minted only for an owner, and audited) is the credential.
Route::get('/exports/{id}/download', DataExportDownloadController::class)
    ->whereNumber('id')
    ->middleware(['signed:relative', 'throttle:10,1'])
    ->name('exports.download');

// Public: the person invited isn't a member yet; the token in the link is the credential.
Route::middleware('throttle:20,1')
    ->whereAlphaNumeric('token')
    ->group(function () {
        Route::get('/invitations/{token}', [PublicInvitationController::class, 'show']);
        Route::post('/invitations/{token}/accept', [PublicInvitationController::class, 'accept']);
    });
