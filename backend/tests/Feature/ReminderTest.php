<?php

namespace Tests\Feature;

use App\Actions\ApplyDeadlineRules;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Jobs\SendReminderEmail;
use App\Mail\ReminderMail;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([SendReminderEmail::class]);
        Carbon::setTestNow(Carbon::parse('2026-11-05 09:00', 'America/New_York')); // a Thursday morning in Boston
        $this->lawyer = $this->member(Role::Lawyer);
    }

    private function matter(array $attributes = [], ?User $user = null): Matter
    {
        $user ??= $this->lawyer;
        $matter = new Matter($attributes + ['title' => 'Estate of Chen', 'practice_area' => PracticeArea::EstatePlanning, 'payer_type' => 'private_hourly', 'opened_on' => '2026-10-01', 'responsible_user_id' => $user->id]);
        $matter->firm_id = $user->current_firm_id;
        $matter->save();

        return $matter;
    }

    private function task(Matter $matter, string $dueOn, array $attributes = []): Task
    {
        $task = new Task(['title' => 'Order death certificates', 'due_on' => $dueOn] + $attributes);
        $task->matter_id = $matter->id;
        $task->firm_id = $matter->firm_id;
        $task->forceFill(array_intersect_key($attributes, ['completed_at' => 1]))->save();

        return $task;
    }

    /** Runs the reminder job the way the scheduler does: no logged-in user. */
    private function sendReminders(string $today): void
    {
        Auth::logout();
        $this->artisan('reminders:send', ['--date' => $today])->assertSuccessful();
    }

    public function test_a_task_a_week_away_reminds_its_assignee_once(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $task = $this->task($this->matter(), '2026-11-12', ['assigned_to' => $paralegal->id]);

        $this->sendReminders('2026-11-05');
        $this->sendReminders('2026-11-05'); // the scheduler runs hourly: no second reminder

        $reminder = Reminder::withoutGlobalScopes()->sole();
        $this->assertSame($paralegal->id, $reminder->user_id);
        $this->assertSame($task->id, $reminder->task_id);
        $this->assertSame(7, $reminder->offset_days);
        $this->assertSame('Order death certificates', $reminder->title);
        Queue::assertPushed(SendReminderEmail::class, 1);
    }

    public function test_seven_days_one_day_and_the_day_itself(): void
    {
        $this->task($this->matter(), '2026-11-12');

        foreach (['2026-11-04', '2026-11-05', '2026-11-08', '2026-11-11', '2026-11-12', '2026-11-13'] as $day) {
            $this->sendReminders($day);
        }

        // Nov 4 is 8 days out (nothing); Nov 5 opens the 7-day window; Nov 8 is still in it; Nov 13 is overdue.
        $this->assertSame([7, 1, 0], Reminder::withoutGlobalScopes()->orderBy('id')->pluck('offset_days')->all());
    }

    public function test_a_missed_day_is_caught_up(): void
    {
        $this->task($this->matter(), '2026-11-12');

        $this->sendReminders('2026-11-08'); // the job didn't run on Nov 5 (server down)

        $this->assertSame([7], Reminder::withoutGlobalScopes()->pluck('offset_days')->all());
    }

    public function test_an_unassigned_task_reminds_the_responsible_lawyer(): void
    {
        $this->task($this->matter(), '2026-11-06');

        $this->sendReminders('2026-11-05');

        $this->assertSame([$this->lawyer->id], Reminder::withoutGlobalScopes()->pluck('user_id')->all());
    }

    public function test_with_nobody_responsible_every_owner_and_lawyer_is_reminded_but_not_paralegals(): void
    {
        $firm = $this->lawyer->currentFirm;
        $owner = $this->member(Role::Owner, $firm);
        $this->member(Role::Paralegal, $firm);
        $this->task($this->matter(['responsible_user_id' => null]), '2026-11-06');

        $this->sendReminders('2026-11-05');

        $this->assertEqualsCanonicalizing([$this->lawyer->id, $owner->id], Reminder::withoutGlobalScopes()->pluck('user_id')->all());
    }

    public function test_deadlines_remind_the_responsible_lawyer(): void
    {
        $matter = $this->matter(['practice_area' => PracticeArea::Probate]);
        MatterKeyDate::create(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'key' => TriggerDate::ReturnDate, 'date' => '2026-10-09']);
        app(ApplyDeadlineRules::class)->keyDateChanged($matter, TriggerDate::ReturnDate, null); // due Mon Nov 9

        $this->sendReminders('2026-11-05');

        $reminder = Reminder::withoutGlobalScopes()->sole();
        $this->assertSame('deadline', $reminder->kind());
        $this->assertSame('Affidavit of objections due', $reminder->title);
        $this->assertSame('2026-11-09', $reminder->due_on->format('Y-m-d'));
    }

    public function test_done_tasks_and_closed_matters_are_left_alone(): void
    {
        $this->task($this->matter(), '2026-11-06', ['completed_at' => now()]);
        $closed = $this->matter(['title' => 'Closed']);
        $this->task($closed, '2026-11-06');
        $closed->forceFill(['status' => Matter::STATUS_CLOSED])->save();

        $this->sendReminders('2026-11-05');

        $this->assertSame(0, Reminder::withoutGlobalScopes()->count());
    }

    public function test_the_label_says_the_real_days_left_not_the_window(): void
    {
        Mail::fake();
        $this->task($this->matter(), '2026-11-09'); // 4 days away: inside the 7-day window
        $this->sendReminders('2026-11-05');
        $reminder = Reminder::withoutGlobalScopes()->sole();

        $this->assertSame(7, $reminder->offset_days);
        $this->assertSame('Due in 4 days', $reminder->whenLabel());
        $this->assertSame('1 day overdue', $reminder->whenLabel('2026-11-10'));

        (new SendReminderEmail($reminder->id))->handle();
        Mail::assertSent(ReminderMail::class, fn (ReminderMail $mail) => str_starts_with($mail->envelope()->subject, 'Due in 4 days:'));
    }

    public function test_a_new_due_date_gets_new_reminders(): void
    {
        $task = $this->task($this->matter(), '2026-11-06');
        $this->sendReminders('2026-11-05');

        $task->forceFill(['due_on' => '2026-11-07'])->save();
        $this->sendReminders('2026-11-05');

        $this->assertSame(['2026-11-06', '2026-11-07'], Reminder::withoutGlobalScopes()->orderBy('id')->get()->map->due_on->map->format('Y-m-d')->all());
    }

    public function test_the_firms_own_reminder_days_are_used(): void
    {
        $this->lawyer->currentFirm->forceFill(['reminder_offsets' => [14]])->save();
        $this->task($this->matter(), '2026-11-15');

        $this->sendReminders('2026-11-05');

        $this->assertSame([14], Reminder::withoutGlobalScopes()->pluck('offset_days')->all());
    }

    public function test_the_email_is_sent_once_with_no_client_name_in_the_subject(): void
    {
        Mail::fake();
        $matter = $this->matter(['title' => 'Commitment defense — Jordan Avery']);
        $this->task($matter, '2026-11-06');
        $this->sendReminders('2026-11-05');
        $reminder = Reminder::withoutGlobalScopes()->sole();

        (new SendReminderEmail($reminder->id))->handle();
        (new SendReminderEmail($reminder->id))->handle(); // a retry after a crash must not send again

        Mail::assertSent(ReminderMail::class, 1);
        Mail::assertSent(ReminderMail::class, function (ReminderMail $mail) use ($matter) {
            $subject = $mail->envelope()->subject;

            return $mail->hasTo($this->lawyer->email)
                && $subject === "Due tomorrow: task on matter {$matter->reference}"
                && ! str_contains($subject, 'Jordan');
        });
        $this->assertNotNull($reminder->fresh()->emailed_at);
    }

    public function test_a_failed_email_is_logged_without_client_details(): void
    {
        Log::spy();

        (new SendReminderEmail(42))->failed(new RuntimeException('SMTP said no to Jordan Avery'));

        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context === ['reminder_id' => 42, 'error' => RuntimeException::class]);
    }

    public function test_the_reminder_job_is_scheduled_hourly_in_working_hours(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'reminders:send'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertSame('America/New_York', $event->timezone);
    }

    public function test_the_bell_shows_only_your_own_reminders(): void
    {
        $colleague = $this->member(Role::Lawyer, $this->lawyer->currentFirm);
        $this->task($this->matter(), '2026-11-06');
        $this->task($this->matter(['title' => 'Theirs', 'responsible_user_id' => $colleague->id]), '2026-11-06');
        $this->sendReminders('2026-11-05');
        $theirs = Reminder::withoutGlobalScopes()->where('user_id', $colleague->id)->sole();

        $this->actingAs($this->lawyer)
            ->getJson('/api/reminders')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.when', 'Due tomorrow')
            ->assertJsonPath('data.0.matter.title', 'Estate of Chen');

        $this->postJson("/api/reminders/{$theirs->id}/read")->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_marking_reminders_read(): void
    {
        $this->task($this->matter(), '2026-11-06');
        $this->task($this->matter(['title' => 'Another']), '2026-11-06');
        $this->sendReminders('2026-11-05');
        $first = Reminder::withoutGlobalScopes()->orderBy('id')->first();

        $this->actingAs($this->lawyer)->postJson("/api/reminders/{$first->id}/read")->assertJsonPath('unread_count', 1);
        $this->postJson('/api/reminders/read-all')->assertJsonPath('unread_count', 0);
        $this->assertSame(0, Reminder::withoutGlobalScopes()->whereNull('read_at')->count());
    }

    public function test_only_owners_change_the_reminder_days(): void
    {
        $owner = $this->member(Role::Owner, $this->lawyer->currentFirm);

        $this->actingAs($this->lawyer)->getJson('/api/settings/reminders')->assertJsonPath('offsets', [7, 1, 0]);
        $this->putJson('/api/settings/reminders', ['offsets' => [3]])->assertForbidden();

        $this->actingAs($owner)->putJson('/api/settings/reminders', ['offsets' => [0, 14, 3]])
            ->assertOk()
            ->assertJsonPath('offsets', [14, 3, 0]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'firm.reminder_offsets_changed', 'user_id' => $owner->id]);

        $this->putJson('/api/settings/reminders', ['offsets' => []])->assertJsonValidationErrors('offsets');
        $this->putJson('/api/settings/reminders', ['offsets' => [7, 7]])->assertJsonValidationErrors('offsets.0');
        $this->putJson('/api/settings/reminders', ['offsets' => [-1]])->assertJsonValidationErrors('offsets.0');
    }
}
