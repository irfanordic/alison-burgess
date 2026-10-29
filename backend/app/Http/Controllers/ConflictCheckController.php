<?php

namespace App\Http\Controllers;

use App\Actions\SearchForConflicts;
use App\Http\Requests\DecideConflictCheckRequest;
use App\Http\Requests\StoreConflictCheckRequest;
use App\Http\Resources\ConflictCheckResource;
use App\Models\ConflictCheck;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ConflictCheckController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $checks = ConflictCheck::query()
            ->with('creator:id,name', 'decider:id,name')
            ->latest('id')
            ->paginate(25);

        return ConflictCheckResource::collection($checks);
    }

    /** Run the search and store its results as a snapshot. */
    public function store(StoreConflictCheckRequest $request, SearchForConflicts $search): JsonResponse
    {
        $parties = $request->parties();
        $results = $search->handle($parties);

        $check = DB::transaction(function () use ($request, $parties, $results) {
            $check = ConflictCheck::create([
                'created_by' => $request->user()->id,
                'subject' => $request->validated('subject'),
                'parties' => $parties,
                'results' => $results,
                'hit_count' => array_sum(array_map(fn (array $result) => count($result['hits']), $results)),
            ]);

            Audit::record('conflict_check.run', $check, after: [
                'parties' => array_column($parties, 'name'),
                'hit_count' => $check->hit_count,
            ]);

            return $check;
        });

        return ConflictCheckResource::make($check->load('creator:id,name'))->response()->setStatusCode(201);
    }

    public function show(ConflictCheck $conflictCheck): ConflictCheckResource
    {
        return ConflictCheckResource::make($conflictCheck->load('creator:id,name', 'decider:id,name'));
    }

    /**
     * Record the lawyer's decision. It's made once: to reconsider, run a new
     * check, so the original record of what was known and decided stays intact.
     */
    public function decide(DecideConflictCheckRequest $request, ConflictCheck $conflictCheck): JsonResponse
    {
        $decided = DB::transaction(function () use ($request, $conflictCheck) {
            // Lock the row so two people can't decide the same check at once.
            $check = ConflictCheck::query()->whereKey($conflictCheck->id)->lockForUpdate()->first();

            if ($check->isDecided()) {
                return null;
            }

            $check->forceFill([
                'decision' => $request->validated('decision'),
                'decision_note' => $request->validated('note'),
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ])->save();

            Audit::record('conflict_check.decided', $check, after: [
                'decision' => $check->decision->value,
                'note' => $check->decision_note,
            ]);

            return $check;
        });

        if ($decided === null) {
            return response()->json(['message' => 'This check has already been decided. Run a new check to reconsider.'], 409);
        }

        return ConflictCheckResource::make($decided->load('creator:id,name', 'decider:id,name'))->response();
    }
}
