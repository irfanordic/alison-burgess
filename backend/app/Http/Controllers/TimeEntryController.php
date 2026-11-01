<?php

namespace App\Http\Controllers;

use App\Http\Requests\TimeEntryRequest;
use App\Http\Resources\TimeEntryResource;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Support\Audit;
use App\Support\BillableTime;
use App\Support\BusinessDate;
use App\Support\TimeTotals;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Time entries: work logged against a matter, by hand or by stopping a timer.
 * Time can be logged on a closed matter too: the closing letter is still work.
 */
class TimeEntryController extends Controller
{
    /** Fields recorded in the audit log when an entry changes. */
    private const AUDITED = ['matter_id', 'user_id', 'worked_on', 'minutes', 'description', 'billable', 'rate_cents'];

    /** GET /api/matters/{matter}/time-entries — everyone's time on one matter, newest first. */
    public function forMatter(Request $request, Matter $matter): JsonResponse
    {
        $entries = $matter->timeEntries()
            ->with(['user:id,name', 'invoice:id,number,status'])
            ->orderByDesc('worked_on')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => TimeEntryResource::collection($entries),
            'totals' => TimeTotals::for($entries, $request->user()->can('view-billing')),
            'today' => BusinessDate::today(), // the default date for a new entry, in the firm's time zone
        ]);
    }

    /**
     * GET /api/time-entries?from=2026-10-26&to=2026-11-01&user_id=3
     * One person's time across matters (yourself by default), this week by default.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', Rule::exists('memberships', 'user_id')->where('firm_id', $request->user()->current_firm_id)],
        ]);

        $monday = CarbonImmutable::parse(BusinessDate::today())->startOfWeek();
        $from = CarbonImmutable::parse($request->input('from', $monday->toDateString()));
        $to = CarbonImmutable::parse($request->input('to', $from->addDays(6)->toDateString()));

        if ($from->diffInDays($to) > 92) {
            return response()->json(['message' => 'Pick a period of three months or less.'], 422);
        }

        $entries = TimeEntry::query()
            ->with(['matter:id,reference,title,payer_type', 'user:id,name', 'invoice:id,number,status'])
            ->where('user_id', $request->integer('user_id', $request->user()->id))
            ->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('worked_on')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => TimeEntryResource::collection($entries),
            'totals' => TimeTotals::for($entries, $request->user()->can('view-billing')),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => BusinessDate::today(),
        ]);
    }

    /** POST /api/time-entries — log time by hand. It's always your own time. */
    public function store(TimeEntryRequest $request): JsonResponse
    {
        $matter = $request->matter();
        $data = $request->validated();

        $entry = DB::transaction(function () use ($request, $matter, $data) {
            $entry = new TimeEntry(Arr::except($data, ['minutes', 'rate_cents']));
            $entry->matter_id = $matter->id;
            $entry->user_id = $request->user()->id;
            $entry->minutes = BillableTime::roundMinutes($data['minutes'], $request->user()->currentFirm->time_rounding);
            $entry->billable = $matter->payer_type->allowsBillableTime()
                && ($data['billable'] ?? $matter->payer_type->defaultsToBillable());
            $entry->rate_cents = $data['rate_cents'] ?? $matter->defaultRateCents();
            $entry->save();

            Audit::record('time_entry.created', $entry, after: Arr::only($entry->getAttributes(), self::AUDITED));

            return $entry;
        });

        return TimeEntryResource::make($entry->load('user:id,name', 'matter:id,reference,title,payer_type'))->response()->setStatusCode(201);
    }

    /** PUT /api/time-entries/{timeEntry} — correct an entry (your own, or anyone's if you handle billing). */
    public function update(TimeEntryRequest $request, TimeEntry $timeEntry): TimeEntryResource|JsonResponse
    {
        if ($response = $this->lockedResponse($timeEntry)) {
            return $response;
        }

        $data = $request->validated();
        $matter = $request->matter();

        DB::transaction(function () use ($request, $timeEntry, $data, $matter) {
            $timeEntry->fill(Arr::except($data, ['minutes', 'rate_cents', 'matter_id']));

            if (array_key_exists('minutes', $data)) {
                $timeEntry->minutes = BillableTime::roundMinutes($data['minutes'], $request->user()->currentFirm->time_rounding);
            }

            // Moved to another matter: it takes that matter's rate, unless a rate was given.
            if ($matter->id !== $timeEntry->matter_id) {
                $timeEntry->matter_id = $matter->id;
                $timeEntry->rate_cents = $matter->defaultRateCents();
            }

            if (array_key_exists('rate_cents', $data)) {
                $timeEntry->rate_cents = $data['rate_cents'];
            }

            if (! $matter->payer_type->allowsBillableTime()) {
                $timeEntry->billable = false;
            }

            if (! $timeEntry->isDirty()) {
                return;
            }

            $original = $timeEntry->getRawOriginal();
            $timeEntry->save();
            $changed = array_keys(Arr::except($timeEntry->getChanges(), ['updated_at']));

            Audit::record('time_entry.updated', $timeEntry, before: Arr::only($original, $changed), after: Arr::only($timeEntry->getAttributes(), $changed));
        });

        return TimeEntryResource::make($timeEntry->load('user:id,name', 'matter:id,reference,title,payer_type'));
    }

    /** DELETE /api/time-entries/{timeEntry} — hides the entry; the row and an audit record remain. */
    public function destroy(Request $request, TimeEntry $timeEntry): JsonResponse
    {
        abort_unless($timeEntry->isEditableBy($request->user()), 403);
        if ($response = $this->lockedResponse($timeEntry)) {
            return $response;
        }

        DB::transaction(function () use ($timeEntry) {
            $timeEntry->delete();
            Audit::record('time_entry.deleted', $timeEntry, before: Arr::only($timeEntry->getAttributes(), self::AUDITED));
        });

        return response()->json(null, 204);
    }

    /** Time on an invoice can't change, or the invoice would no longer match the work behind it. */
    private function lockedResponse(TimeEntry $entry): ?JsonResponse
    {
        if (! $entry->isInvoiced()) {
            return null;
        }

        return response()->json(['message' => "This time is on invoice {$entry->invoice->label()}. Remove it from the draft, or void the invoice, to change it."], 409);
    }
}
