<?php

namespace App\Http\Controllers;

use App\Actions\ApplyDeadlineRules;
use App\Enums\DeadlineOwner;
use App\Enums\TriggerDate;
use App\Http\Resources\DeadlineResource;
use App\Models\Deadline;
use App\Models\DeadlineRule;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Anyone in the firm can enter key dates (a paralegal "prepares"); only owners
 * and lawyers confirm deadlines (confirm-deadlines).
 */
class DeadlineController extends Controller
{
    /** GET /api/matters/{matter}/deadlines — the key dates to ask for, and the deadlines. */
    public function index(Matter $matter): JsonResponse
    {
        return response()->json($this->payload($matter));
    }

    /** PUT /api/matters/{matter}/key-dates/{trigger} — set or change a key date; deadlines follow. */
    public function setKeyDate(Request $request, Matter $matter, TriggerDate $trigger, ApplyDeadlineRules $rules): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'A closed matter’s dates can’t change.'], 409);
        }

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        DB::transaction(function () use ($request, $matter, $trigger, $rules, $data) {
            $keyDate = MatterKeyDate::firstOrNew(['matter_id' => $matter->id, 'key' => $trigger]);
            $before = $keyDate->date?->format('Y-m-d');

            if ($before === $data['date']) {
                return;
            }

            $keyDate->firm_id = $matter->firm_id;
            $keyDate->date = $data['date'];
            $keyDate->save();

            Audit::record('matter.key_date_set', $matter,
                before: [$trigger->value => $before],
                after: [$trigger->value => $data['date']]);

            $rules->keyDateChanged($matter, $trigger, $request->user());
        });

        return response()->json($this->payload($matter));
    }

    /**
     * POST /api/deadlines/{deadline}/confirm — the lawyer has checked it. They may
     * adjust the date, but then must say why (it's in the audit log either way).
     */
    public function confirm(Request $request, Deadline $deadline): JsonResponse
    {
        Gate::authorize('confirm-deadlines');

        if (! $deadline->matter->isOpen()) {
            return response()->json(['message' => 'This matter is closed.'], 409);
        }
        if ($deadline->computed_on === null) {
            return response()->json(['message' => 'Enter the date this deadline counts from first.'], 409);
        }

        $computedOn = $deadline->computed_on->format('Y-m-d');
        $data = $request->validate([
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'adjustment_note' => [
                Rule::requiredIf(fn () => $request->filled('due_on') && $request->input('due_on') !== $computedOn),
                'nullable', 'string', 'max:255',
            ],
        ], ['adjustment_note.required' => 'Say why the date differs from the rule (e.g. "Court set the hearing for this day").']);

        $dueOn = $data['due_on'] ?? $computedOn;

        DB::transaction(function () use ($request, $deadline, $dueOn, $computedOn, $data) {
            $before = ['due_on' => $deadline->due_on?->format('Y-m-d'), 'status' => $deadline->status()];

            $deadline->forceFill([
                'due_on' => $dueOn,
                'adjustment_note' => $dueOn === $computedOn ? null : $data['adjustment_note'],
                'confirmed_at' => now(),
                'confirmed_by' => $request->user()->id,
                'needs_review' => false,
            ])->save();

            Audit::record('deadline.confirmed', $deadline, before: $before, after: [
                'due_on' => $dueOn,
                'computed_on' => $computedOn,
                'adjustment_note' => $deadline->adjustment_note,
            ]);
        });

        return DeadlineResource::make($deadline->load(['rule', 'confirmer:id,name']))->response();
    }

    /**
     * POST /api/matters/{matter}/deadlines — a deadline no rule produces: "File the inventory
     * by Dec 3 (court order)". Confirmed at once by someone who may confirm deadlines;
     * a paralegal's entry waits for a lawyer, like a calculated one.
     */
    public function store(Request $request, Matter $matter): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'A closed matter’s dates can’t change.'], 409);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'owner' => ['required', Rule::enum(DeadlineOwner::class)],
            'source_citation' => ['nullable', 'string', 'max:255'],
        ], [
            'title.required' => 'Say what’s due (e.g. "File the inventory").',
            'due_on.required' => 'Enter the date it’s due.',
        ]);

        $confirms = $request->user()->can('confirm-deadlines');
        $deadline = new Deadline([...$data, 'computed_on' => $data['due_on']]);
        $deadline->forceFill([
            'matter_id' => $matter->id,
            'confirmed_at' => $confirms ? now() : null,
            'confirmed_by' => $confirms ? $request->user()->id : null,
        ])->save();

        Audit::record('deadline.created', $deadline, after: Arr::only($deadline->getAttributes(), ['title', 'due_on', 'owner', 'source_citation']));

        return DeadlineResource::make($deadline->load(['rule', 'confirmer:id,name']))->response()->setStatusCode(201);
    }

    /**
     * DELETE /api/deadlines/{deadline} — remove a hand-entered deadline added by mistake.
     * Calculated ones follow their rules and can't be removed; a confirmed one needs a lawyer.
     */
    public function destroy(Request $request, Deadline $deadline): JsonResponse
    {
        if (! $deadline->isManual()) {
            return response()->json(['message' => 'This deadline comes from a rule. Change the key date it counts from instead.'], 409);
        }
        if (! $deadline->matter->isOpen()) {
            return response()->json(['message' => 'This matter is closed.'], 409);
        }
        if ($deadline->confirmed_at !== null) {
            Gate::authorize('confirm-deadlines');
        }

        Audit::record('deadline.deleted', $deadline, before: Arr::only($deadline->getAttributes(), ['title', 'due_on', 'owner']));
        $deadline->delete();

        return response()->json(null, 204);
    }

    /** @return array{key_dates: list<array{key: string, label: string, date: ?string}>, deadlines: array<int, mixed>} */
    private function payload(Matter $matter): array
    {
        $deadlines = $matter->deadlines()
            ->with(['rule', 'confirmer:id,name'])
            ->orderByRaw('due_on asc nulls first') // waiting for a date = needs attention first
            ->orderBy('id')
            ->get();

        $set = $matter->keyDates()->get()->mapWithKeys(fn (MatterKeyDate $keyDate) => [$keyDate->key->value => $keyDate->date->format('Y-m-d')]);

        // Ask for the dates this area's rules count from, plus any already in use.
        $wanted = DeadlineRule::query()->where('practice_area', $matter->practice_area)->pluck('trigger')
            ->merge($deadlines->pluck('trigger')->filter())
            ->map(fn (TriggerDate $trigger) => $trigger->value)
            ->merge($set->keys());

        $keyDates = collect(TriggerDate::cases())
            ->filter(fn (TriggerDate $trigger) => $wanted->contains($trigger->value))
            ->map(fn (TriggerDate $trigger) => ['key' => $trigger->value, 'label' => $trigger->label(), 'date' => $set[$trigger->value] ?? null])
            ->values()
            ->all();

        return [
            'key_dates' => $keyDates,
            'deadlines' => DeadlineResource::collection($deadlines)->resolve(),
        ];
    }
}
