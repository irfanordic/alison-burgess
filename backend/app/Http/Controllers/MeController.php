<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who is logged in, which firm they're working in, and what they may do.
 * The frontend uses "abilities" only to hide buttons; the backend still
 * checks every request with the same gates.
 */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user()->load('memberships', 'currentFirm');
        $role = $user->currentRole();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            ],
            'firm' => $user->currentFirm ? [
                'id' => $user->currentFirm->id,
                'name' => $user->currentFirm->name,
            ] : null,
            'role' => $role?->value,
            'abilities' => $role?->abilities() ?? [],
        ]);
    }
}
