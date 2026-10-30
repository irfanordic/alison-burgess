<?php

namespace App\Http\Controllers;

use App\Enums\PracticeArea;
use App\Http\Resources\StageResource;
use App\Models\Matter;
use App\Models\Stage;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Everyone can read the stages; only owners change them (manage-pipelines).
 */
class StageController extends Controller
{
    /** GET /api/stages — all areas, grouped by the client; with how many matters sit in each. */
    public function index(): AnonymousResourceCollection
    {
        $stages = Stage::query()
            ->withCount(['matters' => fn ($query) => $query->where('status', Matter::STATUS_OPEN)])
            ->orderBy('practice_area')
            ->orderBy('position')
            ->get();

        return StageResource::collection($stages);
    }

    /** Add a stage at the end of an area's pipeline. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage-pipelines');

        $data = $request->validate([
            'practice_area' => ['required', Rule::enum(PracticeArea::class)],
            'name' => ['required', 'string', 'max:50', $this->uniqueName($request->input('practice_area'))],
        ], $this->messages());

        $stage = DB::transaction(function () use ($data) {
            $stage = Stage::create($data + [
                'position' => (int) Stage::query()->forArea($data['practice_area'])->max('position') + 1,
            ]);
            Audit::record('stage.created', $stage, after: ['practice_area' => $stage->practice_area->value, 'name' => $stage->name]);

            return $stage;
        });

        return StageResource::make($stage)->response()->setStatusCode(201);
    }

    /** Rename a stage. Matters in it stay put; history keeps the old name (it's a snapshot). */
    public function update(Request $request, Stage $stage): StageResource
    {
        Gate::authorize('manage-pipelines');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', $this->uniqueName($stage->practice_area->value, $stage->id)],
        ], $this->messages());

        DB::transaction(function () use ($stage, $data) {
            $before = $stage->name;
            $stage->update($data);
            Audit::record('stage.renamed', $stage, before: ['name' => $before], after: ['name' => $stage->name]);
        });

        return StageResource::make($stage);
    }

    /** PUT /api/stages/order — save a new left-to-right order for one area. */
    public function reorder(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manage-pipelines');

        $data = $request->validate([
            'practice_area' => ['required', Rule::enum(PracticeArea::class)],
            'stage_ids' => ['required', 'array', 'min:1'],
            'stage_ids.*' => ['integer', 'distinct'],
        ]);

        $current = Stage::query()->forArea($data['practice_area'])->pluck('id')->sort()->values()->all();
        $requested = collect($data['stage_ids'])->sort()->values()->all();

        // Must list exactly this area's stages, each once: no missing, extra or foreign IDs.
        abort_unless($current === $requested, 422, 'The new order must list every stage of this practice area exactly once.');

        DB::transaction(function () use ($data) {
            foreach ($data['stage_ids'] as $index => $id) {
                Stage::query()->whereKey($id)->update(['position' => $index + 1]);
            }
            Audit::record('stage.reordered', null, after: ['practice_area' => $data['practice_area'], 'stage_ids' => $data['stage_ids']]);
        });

        return StageResource::collection(Stage::query()->forArea($data['practice_area'])->get());
    }

    /** Remove an empty stage. Its position gap is closed so positions stay 1, 2, 3… */
    public function destroy(Stage $stage): JsonResponse
    {
        Gate::authorize('manage-pipelines');

        if ($stage->matters()->exists()) {
            return response()->json(['message' => 'Move the matters in this stage (including closed ones) to another stage first.'], 409);
        }

        if (Stage::query()->forArea($stage->practice_area)->count() === 1) {
            return response()->json(['message' => 'Each practice area needs at least one stage.'], 409);
        }

        DB::transaction(function () use ($stage) {
            $stage->delete();
            Stage::query()->forArea($stage->practice_area)->where('position', '>', $stage->position)->decrement('position');
            Audit::record('stage.deleted', null, before: ['practice_area' => $stage->practice_area->value, 'name' => $stage->name]);
        });

        return response()->json(null, 204);
    }

    private function uniqueName(?string $area, ?int $ignoreId = null): Unique
    {
        return Rule::unique('stages', 'name')
            ->where('firm_id', request()->user()->current_firm_id)
            ->where('practice_area', $area)
            ->ignore($ignoreId);
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['name.unique' => 'This practice area already has a stage with that name.'];
    }
}
