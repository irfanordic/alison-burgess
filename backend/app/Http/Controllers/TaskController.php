<?php

namespace App\Http\Controllers;

use App\Http\Resources\TaskResource;
use App\Models\Matter;
use App\Models\Task;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tasks on a matter. Every member of the firm may add, edit and tick them off.
 */
class TaskController extends Controller
{
    /** GET /api/matters/{matter}/tasks — open tasks first (soonest first), then done ones. */
    public function index(Matter $matter): AnonymousResourceCollection
    {
        $tasks = $matter->tasks()
            ->with(['assignee:id,name', 'completer:id,name'])
            ->orderByRaw('completed_at is not null')
            ->orderByRaw('due_on asc nulls last')
            ->orderBy('id')
            ->get();

        return TaskResource::collection($tasks);
    }

    public function store(Request $request, Matter $matter): JsonResponse
    {
        if (! $matter->isOpen()) {
            return response()->json(['message' => 'A closed matter can’t get new tasks.'], 409);
        }

        $data = $request->validate($this->rules($request));

        $task = DB::transaction(function () use ($request, $matter, $data) {
            $task = new Task($data);
            $task->matter_id = $matter->id;
            $task->created_by = $request->user()->id;
            $task->save();

            Audit::record('task.created', $task, after: Arr::only($task->getAttributes(), ['matter_id', 'title', 'due_on', 'assigned_to']));

            return $task;
        });

        return TaskResource::make($task->load(['assignee:id,name']))->response()->setStatusCode(201);
    }

    /** PUT /api/tasks/{task} — edit any of title, due_on, assigned_to, and tick off / reopen with `done`. */
    public function update(Request $request, Task $task): TaskResource|JsonResponse
    {
        if (! $task->matter->isOpen()) {
            return response()->json(['message' => 'This matter is closed.'], 409);
        }

        $data = $request->validate($this->rules($request, partial: true) + ['done' => ['sometimes', 'boolean']]);

        DB::transaction(function () use ($request, $task, $data) {
            $task->fill(Arr::except($data, 'done'));

            // $request->boolean(): "1", "true" and true all mean done (validation alone keeps them as sent).
            if (array_key_exists('done', $data) && $request->boolean('done') !== $task->isDone()) {
                $task->forceFill($request->boolean('done')
                    ? ['completed_at' => now(), 'completed_by' => $request->user()->id]
                    : ['completed_at' => null, 'completed_by' => null]);
            }

            if (! $task->isDirty()) {
                return;
            }

            $original = $task->getRawOriginal();
            $task->save();
            $changed = array_keys(Arr::except($task->getChanges(), ['updated_at', 'completed_by']));

            $action = match (true) {
                $changed === ['completed_at'] && $task->isDone() => 'task.completed',
                $changed === ['completed_at'] => 'task.reopened',
                default => 'task.updated',
            };

            Audit::record($action, $task, before: Arr::only($original, $changed), after: Arr::only($task->getAttributes(), $changed));
        });

        return TaskResource::make($task->load(['assignee:id,name', 'completer:id,name']));
    }

    /** @return array<string, array<mixed>> */
    private function rules(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:200'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            // Only someone in this firm can be given the task (no guessing user IDs).
            'assigned_to' => ['nullable', 'integer', Rule::exists('memberships', 'user_id')->where('firm_id', $request->user()->current_firm_id)],
        ];
    }
}
