<?php

namespace App\Http\Resources;

use App\Models\Task;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $dueOn = $this->due_on?->format('Y-m-d');

        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'title' => $this->title,
            'due_on' => $dueOn,
            'days_until' => $dueOn === null ? null : (int) CarbonImmutable::parse(BusinessDate::today())->diffInDays($dueOn, false),
            'done' => $this->isDone(),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->whenLoaded('completer', fn () => $this->completer?->name),
        ];
    }
}
