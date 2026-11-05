<?php

namespace App\Http\Controllers;

use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
use App\Models\Timer;
use App\Support\Audit;
use App\Support\BillableTime;
use App\Support\BusinessDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Your running timer: at most one at a time. It lives on the server, so it
 * survives a page refresh and shows up on your phone as well as your laptop.
 */
class TimerController extends Controller
{
    /** GET /api/timer — your running timer, or null. */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->current($request))]);
    }

    /** POST /api/timer — start timing work on a matter. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'matter_id' => ['required', 'integer', Rule::exists('matters', 'id')->where('firm_id', $request->user()->current_firm_id)],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['matter_id.exists' => 'Choose one of your firm’s matters.']);

        if ($running = $this->current($request)) {
            return $this->alreadyRunning($running);
        }

        $timer = new Timer($data);
        $timer->user_id = $request->user()->id;
        $timer->started_at = now();
        $timer->running_since = $timer->started_at;

        try {
            $timer->save();
        } catch (UniqueConstraintViolationException) {
            // Started on another device in the same instant: the database kept just one.
            return $this->alreadyRunning($this->current($request));
        }

        return response()->json(['data' => $this->present($timer)], 201);
    }

    /**
     * PUT /api/timer — while it runs: save the description as it's typed, pause or
     * resume (`paused`), or correct the time so far (`elapsed_seconds`, e.g. "I forgot to
     * start it 20 minutes ago").
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'paused' => ['sometimes', 'boolean'],
            'elapsed_seconds' => ['sometimes', 'integer', 'min:0', 'max:'.BillableTime::MAX_MINUTES * 60],
        ], ['elapsed_seconds.max' => 'A timer can’t cover more than 24 hours. Log longer work as separate entries.']);

        $timer = $this->current($request) ?? abort(404, 'No timer is running.');

        if (array_key_exists('description', $data)) {
            $timer->description = $data['description'];
        }
        if (array_key_exists('paused', $data)) {
            $request->boolean('paused') ? $timer->pause() : $timer->resume();
        }
        if (array_key_exists('elapsed_seconds', $data)) {
            $timer->correctElapsed((int) $data['elapsed_seconds']);
        }
        $timer->save();

        return response()->json(['data' => $this->present($timer)]);
    }

    /** POST /api/timer/stop — turn the running timer into a time entry. */
    public function stop(Request $request): JsonResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'billable' => ['sometimes', 'boolean'],
        ]);

        $result = DB::transaction(function () use ($request, $data) {
            // Lock the row: if you press Stop on your laptop and phone at once, the second
            // request waits here, then finds no timer, so the time is logged only once.
            $timer = Timer::query()->where('user_id', $request->user()->id)->lockForUpdate()->first();

            if ($timer === null) {
                return response()->json(['message' => 'No timer is running. It may have been stopped on another device.'], 409);
            }

            $seconds = $timer->elapsedSeconds();
            if ($seconds > BillableTime::MAX_MINUTES * 60) {
                return response()->json(['message' => 'This timer ran for more than 24 hours, so it was probably left on. Correct the time, then stop it again.'], 422);
            }

            $description = trim($data['description'] ?? $timer->description ?? '');
            if ($description === '') {
                return response()->json([
                    'message' => 'Describe the work before stopping.',
                    'errors' => ['description' => ['Describe the work. It appears on the client’s bill.']],
                ], 422);
            }

            $matter = $timer->matter;
            $billable = $matter->payer_type->allowsBillableTime()
                && (array_key_exists('billable', $data) ? $request->boolean('billable') : $matter->payer_type->defaultsToBillable());

            $entry = new TimeEntry([
                // The day the work started, in the firm's time zone (not UTC).
                'worked_on' => $timer->started_at->setTimezone(BusinessDate::timezone())->toDateString(),
                'minutes' => BillableTime::roundSeconds($seconds, $request->user()->currentFirm->time_rounding),
                'description' => $description,
                'billable' => $billable,
            ]);
            $entry->matter_id = $matter->id;
            $entry->user_id = $timer->user_id;
            $entry->rate_cents = $matter->defaultRateCents();
            $entry->save();
            $timer->delete();

            Audit::record('time_entry.created', $entry,
                after: Arr::only($entry->getAttributes(), ['matter_id', 'user_id', 'worked_on', 'minutes', 'description', 'billable', 'rate_cents']),
                metadata: ['source' => 'timer', 'seconds' => $seconds],
            );

            return $entry;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return TimeEntryResource::make($result->load('user:id,name', 'matter:id,reference,title,payer_type'))->response()->setStatusCode(201);
    }

    /** DELETE /api/timer — throw the running timer away without logging anything. */
    public function destroy(Request $request): JsonResponse
    {
        Timer::query()->where('user_id', $request->user()->id)->delete();

        return response()->json(null, 204);
    }

    private function current(Request $request): ?Timer
    {
        return Timer::query()->with('matter:id,reference,title,payer_type')->where('user_id', $request->user()->id)->first();
    }

    private function alreadyRunning(?Timer $running): JsonResponse
    {
        $what = $running?->matter ? " on {$running->matter->reference} {$running->matter->title}" : '';

        return response()->json(['message' => "You already have a timer running{$what}. Stop it first.", 'data' => $this->present($running)], 409);
    }

    /** @return array<string, mixed>|null */
    private function present(?Timer $timer): ?array
    {
        if ($timer === null) {
            return null;
        }

        $timer->loadMissing('matter:id,reference,title,payer_type');

        return [
            'id' => $timer->id,
            'matter' => ['id' => $timer->matter->id, 'reference' => $timer->matter->reference, 'title' => $timer->matter->title, 'payer_type' => $timer->matter->payer_type],
            'description' => $timer->description,
            'started_at' => $timer->started_at->toIso8601String(),
            // Worked out by the server: the browser's clock may be wrong, the elapsed time isn't.
            'elapsed_seconds' => $timer->elapsedSeconds(),
            'paused' => $timer->isPaused(),
            // So the stop panel can preview "0:07:12 → 0.2 h" with the firm's own rule.
            'rounding' => request()->user()->currentFirm->time_rounding,
        ];
    }
}
