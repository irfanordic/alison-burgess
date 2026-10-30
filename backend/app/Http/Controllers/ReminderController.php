<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bell in the top bar: your own reminders only. The tenant scope limits
 * rows to your firm; mine() also limits them to you — a colleague's reminders
 * are "not found", not "forbidden".
 */
class ReminderController extends Controller
{
    /** GET /api/reminders — the newest 20, and how many are unread. */
    public function index(Request $request): JsonResponse
    {
        $reminders = $this->mine($request)
            ->with('matter:id,reference,title')
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'unread_count' => $this->mine($request)->whereNull('read_at')->count(),
            'data' => $reminders->map(fn (Reminder $reminder) => [
                'id' => $reminder->id,
                'kind' => $reminder->kind(),
                'title' => $reminder->title,
                'when' => $reminder->whenLabel(),
                'due_on' => $reminder->due_on->format('Y-m-d'),
                'read' => $reminder->read_at !== null,
                'created_at' => $reminder->created_at->toIso8601String(),
                'matter' => ['id' => $reminder->matter->id, 'reference' => $reminder->matter->reference, 'title' => $reminder->matter->title],
            ]),
        ]);
    }

    /** POST /api/reminders/{id}/read */
    public function read(Request $request, int $id): JsonResponse
    {
        $this->mine($request)->findOrFail($id)->forceFill(['read_at' => now()])->save();

        return response()->json(['unread_count' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    /** POST /api/reminders/read-all */
    public function readAll(Request $request): JsonResponse
    {
        $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    /** @return Builder<Reminder> */
    private function mine(Request $request): Builder
    {
        return Reminder::query()->where('user_id', $request->user()->id);
    }
}
