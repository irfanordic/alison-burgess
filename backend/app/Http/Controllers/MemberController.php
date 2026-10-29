<?php

namespace App\Http\Controllers;

use App\Http\Resources\InvitationResource;
use App\Http\Resources\MemberResource;
use App\Models\Invitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MemberController extends Controller
{
    /**
     * Everyone in the current firm can see the team. Only those who can manage
     * members also see pending invitations.
     */
    public function index(Request $request): JsonResponse
    {
        $memberships = $request->user()->currentFirm->memberships()
            ->with('user:id,name,email')
            ->oldest()
            ->get();

        $invitations = Gate::allows('manage-members')
            ? Invitation::query()->pending()->with('inviter:id,name')->latest()->get()
            : null;

        return response()->json([
            'members' => MemberResource::collection($memberships),
            'invitations' => $invitations ? InvitationResource::collection($invitations) : null,
        ]);
    }
}
