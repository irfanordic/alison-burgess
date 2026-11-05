<?php

use App\Actions\SendDueReminders;
use App\Jobs\SyncGmailMailbox;
use App\Mcp\Servers\FirmServer;
use App\Models\DataExport;
use App\Models\GmailAccount;
use App\Models\User;
use App\Support\Audit;
use App\Support\BusinessDate;
use Database\Seeders\LoadTestSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reminders:send {--date= : Pretend today is this date (YYYY-MM-DD), for testing}', function (SendDueReminders $reminders) {
    $today = $this->option('date') ?: BusinessDate::today();
    $count = $reminders->handle($today);
    $this->info("{$count} reminder(s) created for {$today}.");
})->purpose('Remind people about deadlines and tasks that are coming up');

// Every hour during the working day, Boston time. Running more than once a day is
// safe (each reminder is sent once) and means a failed run is caught up an hour later.
// Needs `php artisan schedule:work` (or a cron calling schedule:run) and a queue worker in production.
Schedule::command('reminders:send')
    ->hourly()
    ->between('7:00', '19:00')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping();

Artisan::command('gmail:sync', function () {
    $accounts = GmailAccount::withoutGlobalScopes()->whereNull('needs_reconnect_at')->pluck('id');
    $accounts->each(fn (int $id) => SyncGmailMailbox::dispatch($id));
    $this->info("{$accounts->count()} mailbox sync(s) queued.");
})->purpose('Bring in new emails with the people on open matters');

// New emails show up as suggestions within about 15 minutes. Each mailbox is its own
// queued job, so one slow or broken mailbox doesn't hold up the others.
Schedule::command('gmail:sync')
    ->cron('*/'.config('services.gmail.sync_minutes').' * * * *')
    ->withoutOverlapping();

// The staging server starts with an empty database. This fills it with the fictional
// demo firm the first time only: re-running the seeder would clash with the users it made.
Artisan::command('demo:seed-if-empty', function () {
    if (User::query()->exists()) {
        $this->info('The database already has users; demo data not added.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Add the demo data to a brand-new database (used by the staging server on start)');

// Until the "Connect Claude" sign-in screen exists (MCP part 2), this is how to get an
// access token for the MCP server. The token is shown once; only its hash is stored.
Artisan::command('mcp:token {email} {--revoke : Delete this user’s MCP tokens instead}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null || $user->currentRole() === null) {
        $this->error("No firm member with the email {$email}.");

        return 1;
    }

    if ($this->option('revoke')) {
        $count = $user->tokens()->where('name', 'mcp')->delete();
        Audit::record('mcp.tokens_revoked', $user, metadata: ['count' => $count], actor: $user);
        $this->info("{$count} MCP token(s) revoked for {$email}.");

        return 0;
    }

    $token = $user->createToken('mcp', [FirmServer::TOKEN_ABILITY]);
    Audit::record('mcp.token_issued', $user, actor: $user);
    $this->info("MCP token for {$email} (copy it now, it won't be shown again):");
    $this->line($token->plainTextToken);

    return 0;
})->purpose('Issue (or revoke) an access token for the MCP server');

Artisan::command('exports:prune', function () {
    // Every firm's exports at once (a console command has no logged-in firm).
    $expired = DataExport::withoutGlobalScopes()
        ->where('status', DataExport::STATUS_READY)
        ->where('expires_at', '<=', now())
        ->get();

    foreach ($expired as $export) {
        Storage::disk($export->disk)->delete($export->path);
        $export->forceFill(['status' => DataExport::STATUS_EXPIRED, 'path' => null])->save();
    }

    $this->info("{$expired->count()} expired export(s) deleted.");
})->purpose('Delete export ZIPs older than '.DataExport::KEEP_DAYS.' days');

// An export is a copy of every client file; it shouldn't sit in storage for long.
Schedule::command('exports:prune')->daily()->withoutOverlapping();

Artisan::command('perf:seed {--matters=2000 : How many matters the fictional firm gets}', function () {
    // Thousands of fake rows: never on a server real people use.
    if (app()->environment(['production', 'staging'])) {
        $this->error('perf:seed only runs on a development machine.');

        return 1;
    }
    if (User::where('email', LoadTestSeeder::OWNER_EMAIL)->exists()) {
        $this->info('The load-test firm already exists. Log in as '.LoadTestSeeder::OWNER_EMAIL.'.');

        return 0;
    }

    $matters = (int) $this->option('matters');
    $started = microtime(true);
    (new LoadTestSeeder($matters))->run();
    $this->info(sprintf('Created a firm with %d matters in %.0fs. Log in as %s / %s.', $matters, microtime(true) - $started, LoadTestSeeder::OWNER_EMAIL, LoadTestSeeder::PASSWORD));

    return 0;
})->purpose('Create a big fictional firm (2,000 matters) for performance testing');
