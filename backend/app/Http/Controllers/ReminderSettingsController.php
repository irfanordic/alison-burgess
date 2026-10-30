<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** When the firm gets reminded: days before a due date. Everyone can read; owners change it. */
class ReminderSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['offsets' => $this->offsets($request)]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('manage-firm-settings');

        $data = $request->validate([
            'offsets' => ['required', 'array', 'min:1', 'max:6'],
            'offsets.*' => ['integer', 'distinct', 'min:0', 'max:60'],
        ], ['offsets.required' => 'Pick at least one reminder.', 'offsets.min' => 'Pick at least one reminder.']);

        $firm = $request->user()->currentFirm;
        $before = $this->offsets($request);
        $after = collect($data['offsets'])->map(fn ($days) => (int) $days)->sortDesc()->values()->all();

        DB::transaction(function () use ($firm, $before, $after) {
            $firm->forceFill(['reminder_offsets' => $after])->save();
            Audit::record('firm.reminder_offsets_changed', $firm, before: ['offsets' => $before], after: ['offsets' => $after]);
        });

        return response()->json(['offsets' => $after]);
    }

    /** @return list<int> */
    private function offsets(Request $request): array
    {
        return array_map('intval', $request->user()->currentFirm->reminder_offsets ?? [7, 1, 0]);
    }
}
