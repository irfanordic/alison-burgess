<?php

namespace App\Http\Controllers;

use App\Actions\AcceptInvitation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Endpoints for the person receiving an invitation. They aren't a member yet,
 * so these are public: the secret token in the link is the credential.
 */
class PublicInvitationController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $invitation = Invitation::findUsableByToken($token) ?? $this->invalid();
        $invitation->load('firm:id,name', 'inviter:id,name');

        return response()->json([
            'firm' => ['name' => $invitation->firm->name],
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'invited_by' => $invitation->inviter->name,
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'account_exists' => $this->userWithEmail($invitation->email) !== null,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $acceptInvitation): JsonResponse
    {
        $invitation = Invitation::findUsableByToken($token) ?? $this->invalid();
        $current = $request->user();
        $existing = $this->userWithEmail($invitation->email);

        if ($current && strtolower($current->email) !== $invitation->email) {
            return $this->conflict("This invitation is for {$invitation->email}. Log out, then open the link again.");
        }

        if ($existing && ! $current) {
            return $this->conflict("An account for {$invitation->email} already exists. Log in, then open the link again.");
        }

        $newAccount = $existing ? [] : $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $user = $acceptInvitation->handle($invitation, $existing, $newAccount) ?? $this->invalid();

        if (! $current) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return response()->json(['firm' => ['id' => $user->current_firm_id, 'name' => $invitation->firm->name]]);
    }

    private function userWithEmail(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [strtolower($email)])->first();
    }

    /** Same response for unknown, expired, revoked and used links — reveal nothing. */
    private function invalid(): never
    {
        abort(response()->json(['message' => 'This invitation link is invalid or has expired.'], 404));
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 409);
    }
}
