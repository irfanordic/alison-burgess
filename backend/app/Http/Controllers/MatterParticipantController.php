<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantRole;
use App\Http\Requests\StoreParticipantRequest;
use App\Http\Resources\ParticipantResource;
use App\Models\Matter;
use App\Models\MatterParticipant;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MatterParticipantController extends Controller
{
    public function store(StoreParticipantRequest $request, Matter $matter): JsonResponse
    {
        $participant = DB::transaction(function () use ($request, $matter) {
            $participant = $matter->participants()->create($request->validated());
            $participant->load('contact');

            Audit::record('participant.added', $matter, after: [
                'contact' => $participant->contact->display_name,
                'role' => $participant->role->value,
            ]);

            return $participant;
        });

        return ParticipantResource::make($participant)->response()->setStatusCode(201);
    }

    /**
     * The route uses scoped bindings: the participant must belong to *this* matter,
     * so /matters/1/participants/99 can't remove a participant of matter 2.
     */
    public function destroy(Matter $matter, MatterParticipant $participant): JsonResponse
    {
        $isLastClient = $participant->role === ParticipantRole::Client
            && $matter->participants()->where('role', ParticipantRole::Client)->count() === 1;

        if ($isLastClient) {
            return response()->json(['message' => 'A matter needs at least one client. Add another client first.'], 422);
        }

        DB::transaction(function () use ($matter, $participant) {
            $participant->load('contact');
            $participant->delete();

            Audit::record('participant.removed', $matter, before: [
                'contact' => $participant->contact->display_name,
                'role' => $participant->role->value,
            ]);
        });

        return response()->json(null, 204);
    }
}
