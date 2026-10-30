<?php

namespace App\Jobs;

use App\Mail\ReminderMail;
use App\Models\Reminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails one reminder, in the background (the queue), so a slow or failing
 * mail provider never slows down or breaks the reminder run itself.
 */
class SendReminderEmail implements ShouldQueue
{
    use Queueable;

    /** Try 3 times: mail providers have hiccups. */
    public int $tries = 3;

    /** @var list<int> seconds to wait before the 2nd and 3rd attempt */
    public array $backoff = [60, 300];

    public function __construct(public int $reminderId) {}

    public function handle(): void
    {
        // A queue worker has no logged-in user, so the tenant scope would hide every row.
        $reminder = Reminder::withoutGlobalScopes()->with(['user', 'matter' => fn ($query) => $query->withoutGlobalScopes()])->find($this->reminderId);

        // Idempotent: if a previous attempt already sent it (and then crashed), don't send twice.
        if ($reminder === null || $reminder->emailed_at !== null) {
            return;
        }

        $url = rtrim(config('app.frontend_url'), '/')."/matters/{$reminder->matter_id}";
        Mail::to($reminder->user)->send(new ReminderMail($reminder, $url));

        $reminder->forceFill(['emailed_at' => now()])->save();
    }

    /**
     * All attempts failed. Log loudly so we notice (PRD §10: "reminder jobs retry on
     * failure and alert us"), but with IDs only — never client names in logs.
     */
    public function failed(?Throwable $exception): void
    {
        Log::critical('Reminder email failed after all retries', [
            'reminder_id' => $this->reminderId,
            'error' => $exception ? $exception::class : null,
        ]);
    }
}
