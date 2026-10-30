<?php

namespace App\Http\Controllers;

use App\Enums\PracticeArea;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\Task;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * GET /api/dashboard — "what needs me?" across all open matters.
 *
 * - pinned: every deadline on an open commitment (mental health) case, however
 *   far away, including ones still waiting for a date. A person's liberty is at
 *   stake and the hearing comes within days, so these always sit on top.
 * - overdue / today / upcoming (next 7 days): other deadlines and open tasks,
 *   plus hearings and meetings from today on (a past hearing isn't "overdue").
 *
 * "Today" is the firm's calendar day (Boston), not the server's (UTC).
 */
class DashboardController extends Controller
{
    public const HORIZON_DAYS = 7;

    public function __invoke(): JsonResponse
    {
        $today = CarbonImmutable::parse(BusinessDate::today());
        $horizon = $today->addDays(self::HORIZON_DAYS)->toDateString();
        $openMatter = fn (Builder $query) => $query->where('status', Matter::STATUS_OPEN);
        $matterColumns = 'matter:id,reference,title,practice_area';

        $deadlines = Deadline::query()
            ->whereHas('matter', $openMatter)
            ->where(fn (Builder $query) => $query
                ->where('due_on', '<=', $horizon)
                ->orWhereHas('matter', fn (Builder $query) => $query->where('practice_area', PracticeArea::MentalHealth)))
            ->with($matterColumns)
            ->get()
            ->map(fn (Deadline $deadline) => $this->item('deadline', $deadline, $today, [
                'status' => $deadline->status(),
                'owner' => $deadline->owner->value,
                'assignee' => null,
            ]));

        $tasks = Task::query()
            ->whereHas('matter', $openMatter)
            ->whereNull('completed_at')
            ->where('due_on', '<=', $horizon)
            ->with([$matterColumns, 'assignee:id,name'])
            ->get()
            ->map(fn (Task $task) => $this->item('task', $task, $today, [
                'status' => 'open',
                'owner' => null,
                'assignee' => $task->assignee?->name,
            ]));

        $events = Event::query()
            ->active()
            ->whereHas('matter', $openMatter)
            ->whereBetween('date', [$today->toDateString(), $horizon])
            ->with($matterColumns)
            ->get()
            ->map(fn (Event $event) => $this->item('event', $event, $today, [
                'status' => $event->kind->value,
                'owner' => null,
                'assignee' => null,
                'starts_at' => Event::clock($event->starts_at),
                'location' => $event->location,
            ]));

        [$pinned, $rest] = $deadlines->partition(fn (array $item) => $item['matter']['practice_area'] === PracticeArea::MentalHealth->value);
        $rest = $rest->concat($events)->concat($tasks);

        return response()->json([
            'today' => $today->toDateString(),
            'pinned' => $this->sorted($pinned),
            'overdue' => $this->sorted($rest->filter(fn (array $item) => $item['days_until'] < 0)),
            'today_items' => $this->sorted($rest->filter(fn (array $item) => $item['days_until'] === 0)),
            'upcoming' => $this->sorted($rest->filter(fn (array $item) => $item['days_until'] > 0)),
        ]);
    }

    /**
     * One row on the dashboard, the same shape for deadlines and tasks.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function item(string $type, Deadline|Event|Task $model, CarbonImmutable $today, array $extra): array
    {
        $dueOn = ($model instanceof Event ? $model->date : $model->due_on)?->format('Y-m-d');

        return [
            'type' => $type,
            'id' => $model->id,
            'title' => $model->title,
            'due_on' => $dueOn,
            'days_until' => $dueOn === null ? null : (int) $today->diffInDays($dueOn, false),
            'matter' => [
                'id' => $model->matter->id,
                'reference' => $model->matter->reference,
                'title' => $model->matter->title,
                'practice_area' => $model->matter->practice_area->value,
            ],
        ] + $extra + ['starts_at' => null, 'location' => null];
    }

    /**
     * Soonest first; no date (needs attention) on top; on the same day: deadlines, then hearings and meetings by time, then tasks.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function sorted(Collection $items): array
    {
        return $items->sortBy([
            fn (array $a, array $b) => ($a['due_on'] ?? '') <=> ($b['due_on'] ?? ''),
            fn (array $a, array $b) => $a['type'] <=> $b['type'], // "deadline" < "event" < "task"
            fn (array $a, array $b) => ($a['starts_at'] ?? '') <=> ($b['starts_at'] ?? ''),
            fn (array $a, array $b) => $a['id'] <=> $b['id'],
        ])->values()->all();
    }
}
