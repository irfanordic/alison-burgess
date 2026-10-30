<?php

namespace App\Http\Controllers;

use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\Task;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/calendar?from=2026-11-01&to=2026-12-05 — everything with a date on
 * open matters: deadlines, hearings and meetings, and open tasks. One flat list,
 * each item the same shape; the page lays it out as a month, a week or a list.
 */
class CalendarController extends Controller
{
    /** Enough for a month grid (6 weeks = 42 days) with room to spare; keeps the query bounded. */
    public const MAX_DAYS = 62;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        if ($from->diffInDays($data['to']) >= self::MAX_DAYS) {
            return response()->json(['message' => 'Ask for at most '.self::MAX_DAYS.' days at a time.', 'errors' => ['to' => ['Range too long.']]], 422);
        }

        $range = [$data['from'], $data['to']];
        $openMatter = fn (Builder $query) => $query->where('status', Matter::STATUS_OPEN);
        $matter = 'matter:id,reference,title,practice_area';

        $deadlines = Deadline::query()->whereBetween('due_on', $range)->whereHas('matter', $openMatter)->with($matter)->get()
            ->map(fn (Deadline $deadline) => $this->item('deadline', $deadline, $deadline->due_on, [
                'status' => $deadline->status(),
                'owner' => $deadline->owner->value,
            ]));

        $events = Event::query()->active()->whereBetween('date', $range)->whereHas('matter', $openMatter)->with($matter)->get()
            ->map(fn (Event $event) => $this->item('event', $event, $event->date, [
                'kind' => $event->kind->value,
                'starts_at' => Event::clock($event->starts_at),
                'ends_at' => Event::clock($event->ends_at),
                'location' => $event->location,
            ]));

        $tasks = Task::query()->whereNull('completed_at')->whereBetween('due_on', $range)->whereHas('matter', $openMatter)->with([$matter, 'assignee:id,name'])->get()
            ->map(fn (Task $task) => $this->item('task', $task, $task->due_on, ['assignee' => $task->assignee?->name]));

        $items = $deadlines->concat($events)->concat($tasks)->sortBy([
            fn (array $a, array $b) => $a['date'] <=> $b['date'],
            fn (array $a, array $b) => ($a['starts_at'] ?? '') <=> ($b['starts_at'] ?? ''), // all-day first, then by time
            fn (array $a, array $b) => $a['type'] <=> $b['type'],
            fn (array $a, array $b) => $a['id'] <=> $b['id'],
        ])->values();

        return response()->json([
            'today' => BusinessDate::today(),
            'from' => $data['from'],
            'to' => $data['to'],
            'items' => $items,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function item(string $type, Deadline|Event|Task $model, \DateTimeInterface $date, array $extra): array
    {
        return [
            'type' => $type,
            'id' => $model->id,
            'title' => $model->title,
            'date' => $date->format('Y-m-d'),
            'matter' => [
                'id' => $model->matter->id,
                'reference' => $model->matter->reference,
                'title' => $model->matter->title,
                'practice_area' => $model->matter->practice_area->value,
            ],
        ]
            // `+` keeps the LEFT value for a key that's on both sides, so the defaults go last:
            // they only fill in keys this type of item doesn't have.
            + $extra
            + ['status' => null, 'owner' => null, 'kind' => null, 'starts_at' => null, 'ends_at' => null, 'location' => null, 'assignee' => null];
    }
}
