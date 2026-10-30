<?php

use App\Actions\SendDueReminders;
use App\Support\BusinessDate;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
