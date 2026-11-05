<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/cron/run — the background work, run on request.
 *
 * On a server that never sleeps, `php artisan schedule:work` and a queue worker
 * do this by themselves. Render's free plan puts the server to sleep after 15
 * idle minutes and has no background workers, so a free GitHub Actions timer
 * (.github/workflows/staging-cron.yml) calls this every 15 minutes instead:
 * the call wakes the server, queues the work, then works through the queue.
 *
 * The secret in the Authorization header is the only key. Without CRON_SECRET
 * set, the endpoint doesn't exist (404), which is the case everywhere but staging.
 */
class CronController extends Controller
{
    /** Leave a margin under the 5-minute timeout of the GitHub Action that calls us. */
    public const MAX_SECONDS = 240;

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.cron.secret');
        abort_if($secret === '', 404);

        // hash_equals takes the same time whether the first or the last character is
        // wrong, so the secret can't be guessed one character at a time by timing us.
        if (! hash_equals('Bearer '.$secret, (string) $request->header('Authorization'))) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Each command is safe to run any number of times (reminders are created once;
        // the sync skips emails it already has), so a late or doubled run does no harm.
        Artisan::call('reminders:send');
        Artisan::call('gmail:sync');
        Artisan::call('exports:prune');
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => self::MAX_SECONDS, '--tries' => 3]);

        Log::info('Cron run finished');

        return response()->json(['message' => 'Done.']);
    }
}
