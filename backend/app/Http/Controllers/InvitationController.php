<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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

        try {
            Mail::to($invitation->email)->send(new InvitationMail($invitation, $acceptUrl));
        } catch (TransportExceptionInterface $e) {
            // The mail server didn't take the email (down, timed out, refused us).
            // Withdraw the invitation so it doesn't block a retry as "already pending".
            // We don't send inside the transaction because that would hold it open
            // for as long as the mail server takes to answer (or time out).
            report($e);

            DB::transaction(function () use ($invitation, $e) {
                $invitation->forceFill(['revoked_at' => now()])->save();
                Audit::record('invitation.email_failed', $invitation, metadata: ['error' => $e->getMessage()]);
            });

            return response()->json(['message' => 'We couldn’t send the invitation email. Please try again.'], 503);
        }

        return InvitationResource::make($invitation)
            ->additional(['accept_url' => $acceptUrl])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Cancel a pending invitation so its link stops working. The row is kept
     * (marked revoked) so the audit trail still points at something real.
     */
    public function destroy(Invitation $invitation): JsonResponse
    {
        Gate::authorize('manage-members');

        if ($invitation->accepted_at !== null) {
            return response()->json(['message' => 'This invitation has already been accepted.'], 409);
        }

        if ($invitation->revoked_at === null) {
            DB::transaction(function () use ($invitation) {
                $invitation->forceFill(['revoked_at' => now()])->save();
                Audit::record('invitation.revoked', $invitation, before: [
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                ]);
            });
        }

        return response()->json(null, 204);
    }
}
