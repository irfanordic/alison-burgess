<?php

namespace App\Actions;

use App\Enums\Role;
use App\Jobs\SendReminderEmail;
use App\Models\Deadline;
use App\Models\Firm;
use App\Models\Matter;
use App\Models\Reminder;
use App\Models\Task;
use App\Support\ReminderWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds every deadline and open task that has entered a reminder window, and
 * reminds the right people — in the app and by email. Runs from the scheduler,
 * for all firms, with no logged-in user: every query names its firm explicitly.
 *
 * Safe to run as often as you like (idempotent): the reminders table's unique
 * index means each reminder is created — and emailed — once.
 */
class SendDueReminders
{
    /** @return int how many new reminders were created */
    public function handle(string $today): int
    {
        $created = 0;

        Firm::query()->orderBy('id')->each(function (Firm $firm) use ($today, &$created) {
            $created += $this->forFirm($firm, CarbonImmutable::parse($today));
        });

        return $created;
    }

    private function forFirm(Firm $firm, CarbonImmutable $today): int
    {
        $offsets = array_map('intval', $firm->reminder_offsets ?? [7, 1, 0]);
        if ($offsets === []) {
            return 0;
        }

        $until = $today->addDays(max($offsets))->toDateString();
        $openMatter = fn (Builder $query) => $query->withoutGlobalScopes()->where('status', Matter::STATUS_OPEN);
        $matterColumns = ['matter' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'responsible_user_id')];

        $deadlines = Deadline::withoutGlobalScopes()
            ->where('firm_id', $firm->id)
            ->whereBetween('due_on', [$today->toDateString(), $until])
            ->whereHas('matter', $openMatter)
            ->with($matterColumns)
            ->get();

        $tasks = Task::withoutGlobalScopes()
            ->where('firm_id', $firm->id)
            ->whereNull('completed_at')
            ->whereBetween('due_on', [$today->toDateString(), $until])
            ->whereHas('matter', $openMatter)
            ->with($matterColumns)
            ->get();

        $members = DB::table('memberships')->where('firm_id', $firm->id)->get(['user_id', 'role']);
        $memberIds = $members->pluck('user_id')->all();
        // Nobody responsible? Then every owner and lawyer hears about it (not paralegals: they can't confirm).
        $fallback = $members->whereIn('role', [Role::Owner->value, Role::Lawyer->value])->pluck('user_id')->all();

        $created = 0;

        foreach ($deadlines as $deadline) {
            $created += $this->remind($firm, $deadline, $today, $offsets,
                $this->recipients([$deadline->matter->responsible_user_id], $memberIds, $fallback));
        }
        foreach ($tasks as $task) {
            $created += $this->remind($firm, $task, $today, $offsets,
                $this->recipients([$task->assigned_to, $task->matter->responsible_user_id], $memberIds, $fallback));
        }

        return $created;
    }

    /**
     * The first candidate who is still a member of the firm, else the fallback group.
     *
     * @param  list<?int>  $candidates
     * @param  list<int>  $memberIds
     * @param  list<int>  $fallback
     * @return list<int>
     */
    private function recipients(array $candidates, array $memberIds, array $fallback): array
    {
        foreach ($candidates as $userId) {
            if ($userId !== null && in_array($userId, $memberIds, true)) {
                return [$userId];
            }
        }

        return $fallback;
    }

    /**
     * @param  list<int>  $offsets
     * @param  list<int>  $userIds
     */
    private function remind(Firm $firm, Deadline|Task $item, CarbonImmutable $today, array $offsets, array $userIds): int
    {
        $offset = ReminderWindow::for((int) $today->diffInDays($item->due_on, false), $offsets);
        if ($offset === null) {
            return 0;
        }

        $created = 0;
        foreach ($userIds as $userId) {
            $reminder = Reminder::withoutGlobalScopes()->createOrFirst([
                'user_id' => $userId,
                'deadline_id' => $item instanceof Deadline ? $item->id : null,
                'task_id' => $item instanceof Task ? $item->id : null,
                'offset_days' => $offset,
                'due_on' => $item->due_on->format('Y-m-d'),
            ], [
                'firm_id' => $firm->id,
                'matter_id' => $item->matter_id,
                'title' => $item->title,
            ]);

            if ($reminder->wasRecentlyCreated) {
                SendReminderEmail::dispatch($reminder->id);
                $created++;
            }
        }

        return $created;
    }
}
