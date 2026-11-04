<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Document;
use App\Models\Matter;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/search?q=rivera — the search box in the top bar (F9).
 *
 * One request, four small queries: contacts, matters, documents and tasks,
 * a few of each. It's for jumping somewhere fast; each list page still has its
 * own search with paging. BelongsToFirm's global scope keeps every query
 * inside the current firm, exactly like the list pages.
 */
class SearchController extends Controller
{
    /** Per group. Enough to spot the right one; "see all" goes to the list page. */
    public const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);
        $term = trim($validated['q']);
        $like = '%'.addcslashes($term, '%_\\').'%';

        $contacts = Contact::query()->active()->search($term)
            ->orderBy('display_name')
            ->limit(self::LIMIT)
            ->get(['id', 'type', 'display_name', 'email']);

        // Closed matters too: "the Rivera estate from 2019" is a common search. Open ones first.
        $matters = Matter::query()->search($term)
            ->orderByRaw('case when status = ? then 0 else 1 end', [Matter::STATUS_OPEN])
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'reference', 'title', 'docket_number', 'status']);

        $documents = Document::query()->active()
            ->where('name', 'ilike', $like)
            ->with('matter:id,reference,title')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'matter_id', 'name', 'folder']);

        // Open tasks first, soonest due first; finished ones after.
        $tasks = Task::query()
            ->where('title', 'ilike', $like)
            ->with('matter:id,reference,title')
            ->orderByRaw('completed_at is not null')
            ->orderByRaw('due_on is null')
            ->orderBy('due_on')
            ->limit(self::LIMIT)
            ->get(['id', 'matter_id', 'title', 'due_on', 'completed_at']);

        return response()->json([
            'query' => $term,
            'contacts' => $contacts->map(fn (Contact $contact) => [
                'id' => $contact->id,
                'type' => $contact->type,
                'name' => $contact->display_name,
                'email' => $contact->email,
            ]),
            'matters' => $matters->map(fn (Matter $matter) => [
                'id' => $matter->id,
                'reference' => $matter->reference,
                'title' => $matter->title,
                'docket_number' => $matter->docket_number,
                'status' => $matter->status,
            ]),
            'documents' => $documents->map(fn (Document $document) => [
                'id' => $document->id,
                'name' => $document->name,
                'folder' => $document->folder,
                'matter' => self::matterSummary($document->matter),
            ]),
            'tasks' => $tasks->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'due_on' => $task->due_on?->toDateString(),
                'done' => $task->completed_at !== null,
                'matter' => self::matterSummary($task->matter),
            ]),
        ]);
    }

    /** @return array{id: int, reference: string, title: string} */
    private static function matterSummary(Matter $matter): array
    {
        return ['id' => $matter->id, 'reference' => $matter->reference, 'title' => $matter->title];
    }
}
