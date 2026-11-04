<?php

namespace App\Mcp\Tools;

use App\Enums\PracticeArea;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('upcoming_deadlines')]
#[Description('What is due across the firm’s open matters: overdue items plus everything in the next N days (7 by default) — court deadlines, open tasks, and hearings or meetings. Dates are in the firm’s time zone (Boston). A deadline with status "unconfirmed" was computed by a rule and not yet checked by a lawyer; say so when you mention it. "waiting_for_a_date" lists deadlines that can’t be computed yet because a trigger date (e.g. the petition filing date) hasn’t been entered: always mention these.')]
#[IsReadOnly]
class UpcomingDeadlines extends FirmTool
{
    public const MAX_DAYS = 60;

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(1)->max(self::MAX_DAYS)->default(7)->description('How many days ahead to look.'),
            'practice_area' => $schema->string()->enum(array_column(PracticeArea::cases(), 'value'))->description('Only matters in this practice area.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $input = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'practice_area' => ['nullable', Rule::enum(PracticeArea::class)],
        ]);

        $today = CarbonImmutable::parse(BusinessDate::today());
        $horizon = $today->addDays($input['days'] ?? 7)->toDateString();
        $openMatter = fn (Builder $query) => $query
            ->where('status', Matter::STATUS_OPEN)
            ->when($input['practice_area'] ?? null, fn (Builder $query, string $area) => $query->where('practice_area', $area));
        $matterColumns = 'matter:id,reference,title';

        $deadlines = Deadline::query()
            ->whereHas('matter', $openMatter)
            ->where('due_on', '<=', $horizon)
            ->with($matterColumns)
            ->get()
            ->map(fn (Deadline $deadline) => $this->item('deadline', $deadline->title, $deadline->due_on, $deadline->matter, $today, [
                'status' => $deadline->status(),
                'whose_job' => $deadline->owner->label(),
            ]));

        $tasks = Task::query()
            ->whereHas('matter', $openMatter)
            ->whereNull('completed_at')
            ->where('due_on', '<=', $horizon)
            ->with([$matterColumns, 'assignee:id,name'])
            ->get()
            ->map(fn (Task $task) => $this->item('task', $task->title, $task->due_on, $task->matter, $today, [
                'assignee' => $task->assignee?->name,
            ]));

        // Hearings and meetings from today on: a past hearing isn't "overdue".
        $events = Event::query()
            ->active()
            ->whereHas('matter', $openMatter)
            ->whereBetween('date', [$today->toDateString(), $horizon])
            ->with($matterColumns)
            ->get()
            ->map(fn (Event $event) => $this->item($event->kind->value, $event->title, $event->date, $event->matter, $today, [
                'starts_at' => Event::clock($event->starts_at),
                'location' => $event->location,
            ]));

        // No date yet: the trigger date (e.g. petition filed) isn't entered. The dashboard
        // pins these on commitment cases; here they're always listed, so they can't be missed.
        $waiting = Deadline::query()
            ->whereHas('matter', $openMatter)
            ->whereNull('due_on')
            ->with($matterColumns)
            ->get()
            ->map(fn (Deadline $deadline) => [
                'title' => $deadline->title,
                'waiting_for' => $deadline->trigger?->label(),
                'matter' => ['reference' => $deadline->matter->reference, 'title' => $deadline->matter->title],
            ]);

        $items = $deadlines->concat($tasks)->concat($events)
            ->sortBy([['due_on', 'asc'], ['type', 'asc']])
            ->values();

        return Response::json([
            'today' => $today->toDateString(),
            'through' => $horizon,
            'overdue' => $items->where('days_until', '<', 0)->values()->all(),
            'upcoming' => $items->where('days_until', '>=', 0)->values()->all(),
            'waiting_for_a_date' => $waiting->values()->all(),
        ]);
    }

    /**
     * One row, the same shape for deadlines, tasks and events.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function item(string $type, string $title, ?DateTimeInterface $date, Matter $matter, CarbonImmutable $today, array $extra): array
    {
        $dueOn = $date?->format('Y-m-d');

        return [
            'type' => $type,
            'title' => $title,
            'due_on' => $dueOn,
            'days_until' => (int) $today->diffInDays($dueOn, false),
            'matter' => ['reference' => $matter->reference, 'title' => $matter->title],
            ...$extra,
        ];
    }
}
