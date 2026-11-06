<?php

namespace App\Http\Controllers;

use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\RateTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OnboardingController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('manage-firm-settings');

        $user = $request->user();
        $firm = $user->currentFirm;

        return response()->json(['data' => [
            'rates' => RateTier::query()->active()->exists(),
            'invoice_details' => $firm->invoice_address !== null,
            'gmail' => GmailAccount::query()->where('user_id', $user->id)->exists(),
            'first_matter' => Matter::query()->exists(),
        ]]);
    }
}
