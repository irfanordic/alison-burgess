<?php

namespace App\Http\Controllers;

use App\Enums\EventKind;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\Matter;
use App\Support\Audit;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Hearings and meetings on a matter. Every member of the firm may manage them. */
class EventController extends Controller
{
    private const AUDITED = ['kind', 'title', 'date', 'starts_at', 'ends_at', 'location'];

    /**
     * GET /api/matters/{matter}/events — oldest first; cancelled ones included (marked).
     * `today` (the firm's) lets the page split upcoming from past without guessing the time zone.
     */
    public function index(Matter $matter): AnonymousResourceCollection
    {
        return EventResource::collection(
            $matter->events()->orderBy('date')->orderByRaw('starts_at asc nulls first')->orderBy('id')->get()
        )->additional(['today' => BusinessDate::today()]);
    }

    public function store(Request $request, Matter $matter): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'A closed matter can’t get new hearings or meetings.'], 409);
        }

        $data = $request->validate($this->rules($request));

        $event = DB::transaction(function () use ($request, $matter, $data) {
            $event = new Event($data);
            $event->matter_id = $matter->id;
            $event->created_by = $request->user()->id;
            $event->save();

            Audit::record('event.created', $event, after: Arr::only($event->getAttributes(), [...self::AUDITED, 'matter_id']));

            return $event;
        });

        return EventResource::make($event)->response()->setStatusCode(201);
    }

    public function update(Request $request, Event $event): EventResource|JsonResponse
    {
        if ($blocked = $this->blocked($event)) {
            return $blocked;
        }

        $data = $request->validate($this->rules($request, partial: true, event: $event));

        DB::transaction(function () use ($event, $data) {
            $event->fill($data);
            if (! $event->isDirty()) {
                return;
            }

            $original = $event->getRawOriginal();
            $event->save();
            $changed = array_keys(Arr::except($event->getChanges(), ['updated_at']));

            Audit::record('event.updated', $event, before: Arr::only($original, $changed), after: Arr::only($event->getAttributes(), $changed));
        });

        return EventResource::make($event->refresh());
    }

    /** POST /api/events/{event}/cancel — kept as history, hidden from the calendar. */
    public function cancel(Request $request, Event $event): EventResource|JsonResponse
    {
        if ($blocked = $this->blocked($event)) {
            return $blocked;
        }

        DB::transaction(function () use ($request, $event) {
            $event->forceFill(['cancelled_at' => now(), 'cancelled_by' => $request->user()->id])->save();
            Audit::record('event.cancelled', $event, before: Arr::only($event->getAttributes(), ['title', 'date', 'starts_at']));
        });

        return EventResource::make($event);
    }

    private function blocked(Event $event): ?JsonResponse
    {
        return match (true) {
            ! $event->matter->isOpen() => response()->json(['message' => 'This matter is closed.'], 409),
            $event->isCancelled() => response()->json(['message' => 'This was cancelled. Add a new one instead.'], 409),
            default => null,
        };
    }

    /** @return array<string, array<mixed>> */
    private function rules(Request $request, bool $partial = false, ?Event $event = null): array
    {
        $required = $partial ? 'sometimes' : 'required';
        // An end time needs a start time, and must be after it (on the same day).
        $start = $request->input('starts_at', $event ? Event::clock($event->starts_at) : null);

        return [
            'kind' => [$required, Rule::enum(EventKind::class)],
            'title' => [$required, 'string', 'max:200'],
            'date' => [$required, 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', Rule::prohibitedIf($start === null), ...($start ? ['after:'.$start] : [])],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }
}
