<?php

namespace App\Mcp\Tools;

use App\Models\Deadline;
use App\Models\Event;
use App\Models\Matter;
use App\Models\MatterParticipant;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_matter')]
#[Description('One matter in full: its stage, the people on it and their roles, every deadline (with the rule it came from and whether a lawyer confirmed it), open tasks and upcoming hearings or meetings. Needs the matter’s reference, e.g. "2026-0007" (find it with search_matters).')]
#[IsReadOnly]
class GetMatter extends FirmTool
{
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'reference' => $schema->string()->description('The matter reference, e.g. "2026-0007".')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $input = $request->validate(['reference' => ['required', 'string', 'max:20']]);

        $matter = Matter::query()
            ->where('reference', $input['reference'])
            ->with(['stage:id,name', 'responsibleUser:id,name', 'participants.contact:id,display_name'])
            ->first();

        if ($matter === null) {
            return Response::error("No matter with reference {$input['reference']} in this firm. Use search_matters to find it.");
        }

        $today = BusinessDate::today();

        return Response::json([
            'reference' => $matter->reference,
            'title' => $matter->title,
            'practice_area' => $matter->practice_area->label(),
            'stage' => $matter->stage?->name,
            'status' => $matter->status,
            'docket_number' => $matter->docket_number,
            'responsible_lawyer' => $matter->responsibleUser?->name,
            'opened_on' => $matter->opened_on?->format('Y-m-d'),
            'closed_on' => $matter->closed_on?->format('Y-m-d'),
            // Names and roles only: no contact details, dates of birth or notes.
            'people' => $matter->participants->map(fn (MatterParticipant $participant) => [
                'name' => $participant->contact->display_name,
                'role' => $participant->role->label(),
            ])->values()->all(),
            'deadlines' => $matter->deadlines()->orderByRaw('due_on asc nulls first')->get()
                ->map(fn (Deadline $deadline) => [
                    'title' => $deadline->title,
                    'due_on' => $deadline->due_on?->format('Y-m-d'),
                    'status' => $deadline->status(),
                    'whose_job' => $deadline->owner->label(),
                    'rule' => $deadline->ruleSummary(),
                    'source' => $deadline->source_citation,
                ])->all(),
            'open_tasks' => $matter->tasks()->whereNull('completed_at')->with('assignee:id,name')->orderByRaw('due_on asc nulls last')->get()
                ->map(fn (Task $task) => [
                    'title' => $task->title,
                    'due_on' => $task->due_on?->format('Y-m-d'),
                    'assignee' => $task->assignee?->name,
                ])->all(),
            'upcoming_events' => $matter->events()->active()->where('date', '>=', $today)->orderBy('date')->orderBy('starts_at')->get()
                ->map(fn (Event $event) => [
                    'title' => $event->title,
                    'kind' => $event->kind->label(),
                    'date' => $event->date?->format('Y-m-d'),
                    'starts_at' => Event::clock($event->starts_at),
                    'location' => $event->location,
                ])->all(),
        ]);
    }
}
