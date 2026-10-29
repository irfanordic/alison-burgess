<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class InvitationController extends Controller
{
    /**
     * Invite someone to the current firm. The raw link is returned once (so the
     * owner can copy it) and emailed; only its hash is stored.
     */
    public function store(StoreInvitationRequest $request): JsonResponse
    {
        $token = Invitation::newToken();
        $acceptUrl = rtrim(config('app.frontend_url'), '/').'/invitations/'.$token;

        $invitation = DB::transaction(function () use ($request, $token) {
            $invitation = Invitation::create([
                'invited_by' => $request->user()->id,
                'email' => $request->normalizedEmail(),
                'role' => $request->validated('role'),
                'token_hash' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(Invitation::LIFETIME_DAYS),
            ]);

            Audit::record('invitation.created', $invitation, after: [
                'email' => $invitation->email,
                'role' => $invitation->role->value,
            ]);

            return $invitation;
        });

        $invitation->load('firm', 'inviter');
        Mail::to($invitation->email)->send(new InvitationMail($invitation, $acceptUrl));

        return InvitationResource::make($invitation)
            ->additional(['accept_url' => $acceptUrl])
            ->response()
            ->setStatusCode(201);
    }
}
