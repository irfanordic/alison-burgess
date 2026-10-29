<?php

namespace App\Http\Controllers;

use App\Actions\MoveMatterToStage;
use App\Enums\ParticipantRole;
use App\Enums\PracticeArea;
use App\Http\Resources\MatterResource;
use App\Http\Resources\StageResource;
use App\Models\Matter;
use App\Models\Stage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PipelineController extends Controller
{
    /**
     * GET /api/pipelines/{practiceArea} — the board: stages left to right, each
     * with its open matters. Not paginated: a solo firm's open matters fit on one board.
     */
    public function show(PracticeArea $practiceArea): JsonResponse
    {
        $stages = Stage::query()->forArea($practiceArea)->get();

        $matters = Matter::query()
            ->where('practice_area', $practiceArea)
            ->where('status', Matter::STATUS_OPEN)
            ->with([
                'participants' => fn ($query) => $query->where('role', ParticipantRole::Client)->with('contact:id,display_name'),
                'responsibleUser:id,name',
                // Only the newest history row: when did it enter its current stage?
                'stageChanges' => fn ($query) => $query->latest('id')->limit(1),
            ])
            ->orderByDesc('opened_on')
            ->limit(500)
            ->get();

        return response()->json([
            'practice_area' => $practiceArea->value,
            'stages' => StageResource::collection($stages)->resolve(),
            'matters' => MatterResource::collection($matters)->resolve(),
        ]);
    }

    /** POST /api/matters/{matter}/stage — move a matter (board drag-and-drop or the "Move to" menu). */
    public function move(Request $request, Matter $matter, MoveMatterToStage $move): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'A closed matter can’t change stage.'], 409);
        }

        $data = $request->validate([
            // The stage must be in this firm AND in the matter's own practice area.
            'stage_id' => ['required', 'integer', Rule::exists('stages', 'id')
                ->where('firm_id', $matter->firm_id)
                ->where('practice_area', $matter->practice_area->value)],
        ], ['stage_id.exists' => 'Choose a stage from this matter’s practice area.']);

        $move->handle($matter, Stage::findOrFail($data['stage_id']), $request->user());

        return MatterResource::make($matter->fresh(['stage', 'stageChanges' => fn ($query) => $query->latest('id')->with('changer:id,name')]))->response();
    }
}
