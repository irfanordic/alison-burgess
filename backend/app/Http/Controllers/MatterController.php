<?php

namespace App\Http\Controllers;

use App\Actions\MoveMatterToStage;
use App\Enums\InvoiceStatus;
use App\Enums\ParticipantRole;
use App\Enums\PracticeArea;
use App\Http\Requests\MatterRequest;
use App\Http\Resources\MatterResource;
use App\Models\Matter;
use App\Models\Stage;
use App\Models\TimeEntry;
use App\Models\Timer;
use App\Support\Audit;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MatterController extends Controller
{
    /** GET /api/matters?status=open|closed|all&practice_area=probate&q=rivera */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['open', 'closed', 'all'])],
            'practice_area' => ['nullable', Rule::enum(PracticeArea::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $request->input('status', 'open');

        $matters = Matter::query()
            // Eager-load what the list shows: 3 queries total instead of 1 + 2 per row (N+1).
            ->with(['participants' => fn ($query) => $query->where('role', ParticipantRole::Client)->with('contact:id,display_name'), 'responsibleUser:id,name', 'stage:id,name'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($request->filled('practice_area'), fn ($query) => $query->where('practice_area', $request->input('practice_area')))
            ->when($request->filled('q'), fn ($query) => $query->search($request->string('q')->trim()))
            ->orderByDesc('opened_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return MatterResource::collection($matters);
    }

    /** Open a matter with its client, in one transaction. */
    public function store(MatterRequest $request): JsonResponse
    {
        $matter = DB::transaction(function () use ($request) {
            $data = $request->matterData();
            $data['opened_on'] ??= BusinessDate::today(); // `??=` also covers an explicit null

            $matter = Matter::create($data);

            $matter->participants()->create([
                'contact_id' => $request->integer('client_contact_id'),
                'role' => ParticipantRole::Client,
            ]);

            Audit::record('matter.opened', $matter, after: [
                'reference' => $matter->reference,
                'title' => $matter->title,
                'practice_area' => $matter->practice_area->value,
            ]);

            return $matter;
        });

        return MatterResource::make($this->loadDetail($matter))->response()->setStatusCode(201);
    }

    public function show(Matter $matter): MatterResource
    {
        return MatterResource::make($this->loadDetail($matter));
    }

    public function update(MatterRequest $request, Matter $matter, MoveMatterToStage $move): MatterResource
    {
        DB::transaction(function () use ($request, $matter, $move) {
            $areaBefore = $matter->practice_area;
            $matter->fill($request->matterData());

            if (! $matter->isDirty()) {
                return;
            }

            $original = $matter->getRawOriginal();
            $matter->save();
            $changed = array_keys(Arr::except($matter->getChanges(), ['updated_at']));

            Audit::record('matter.updated', $matter,
                before: Arr::only($original, $changed),
                after: Arr::only($matter->getAttributes(), $changed),
            );

            // A different practice area has different stages: start at the new area's first one.
            if ($matter->practice_area !== $areaBefore && ($firstStage = Stage::find($matter->firstStageId()))) {
                $move->handle($matter, $firstStage, $request->user());
            }
        });

        return MatterResource::make($this->loadDetail($matter->refresh()));
    }

    /** Close a matter with a reason (e.g. "Plan signed", "Petition dismissed"). */
    public function close(Request $request, Matter $matter): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'This matter is already closed.'], 409);
        }

        $data = $request->validate([
            'closing_reason' => ['required', 'string', 'max:255'],
            'closed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today(), 'after_or_equal:'.$matter->opened_on->format('Y-m-d')],
        ], [
            'closing_reason.required' => 'Give a reason for closing (e.g. "Plan signed", "Petition dismissed").',
            'closed_on.after_or_equal' => 'A matter can’t close before it opened.',
        ]);

        DB::transaction(function () use ($matter, $data) {
            $matter->forceFill([
                'status' => Matter::STATUS_CLOSED,
                'closing_reason' => $data['closing_reason'],
                'closed_on' => $data['closed_on'] ?? BusinessDate::today(),
            ])->save();

            Audit::record('matter.closed', $matter, after: Arr::only($matter->getAttributes(), ['closing_reason', 'closed_on']));
        });

        return MatterResource::make($this->loadDetail($matter))->response();
    }

    /**
     * GET /api/matters/{matter}/close-check — what's still open, shown before closing.
     *
     * Closing hides the matter's deadlines and tasks from the dashboard and makes them
     * read-only, so the person closing it should see what they'd be leaving behind.
     * It warns; it doesn't block (a dismissed case can leave a hearing nobody attends).
     */
    public function closeCheck(Request $request, Matter $matter): JsonResponse
    {
        $today = BusinessDate::today();
        $seesBilling = Gate::allows('view-billing');

        $unbilledTime = $matter->timeEntries()->where('billable', true)->whereNull('invoice_id')->get(['minutes', 'rate_cents']);
        $unbilledExpenses = (int) $matter->expenses()->where('billable', true)->whereNull('invoice_id')->sum('amount_cents');

        return response()->json(['data' => [
            'upcoming_deadlines' => $matter->deadlines()->where(fn ($query) => $query->whereNull('due_on')->orWhere('due_on', '>=', $today))->count(),
            'open_tasks' => $matter->tasks()->whereNull('completed_at')->count(),
            'upcoming_events' => $matter->events()->whereNull('cancelled_at')->where('date', '>=', $today)->count(),
            'running_timers' => Timer::query()->where('matter_id', $matter->id)->count(),
            'unbilled_minutes' => (int) $unbilledTime->sum('minutes'),
            // Money only for people who may see billing.
            'unbilled_cents' => $seesBilling ? $unbilledTime->sum(fn (TimeEntry $entry) => $entry->amountCents()) + $unbilledExpenses : null,
            'draft_invoices' => $seesBilling ? $matter->invoices()->where('status', InvoiceStatus::Draft)->count() : null,
        ]]);
    }

    /** POST /api/matters/{matter}/reopen — cases come back: an appeal, a post-decree motion, a new filing. */
    public function reopen(Request $request, Matter $matter): JsonResponse
    {
        if ($matter->isOpen()) {
            return response()->json(['message' => 'This matter is already open.'], 409);
        }

        DB::transaction(function () use ($matter) {
            $before = Arr::only($matter->getAttributes(), ['closing_reason', 'closed_on']);
            $matter->forceFill(['status' => Matter::STATUS_OPEN, 'closing_reason' => null, 'closed_on' => null])->save();

            // The old reason and date stay in the audit log.
            Audit::record('matter.reopened', $matter, before: $before);
        });

        return MatterResource::make($this->loadDetail($matter))->response();
    }

    private function loadDetail(Matter $matter): Matter
    {
        return $matter->load([
            'participants' => fn ($query) => $query->orderBy('id'),
            'participants.contact',
            'responsibleUser:id,name',
            'rateTier:id,name,hourly_rate_cents',
            'conflictCheck:id,decision',
            'stage:id,name',
            'stageChanges' => fn ($query) => $query->latest('id')->with('changer:id,name'),
        ]);
    }
}
