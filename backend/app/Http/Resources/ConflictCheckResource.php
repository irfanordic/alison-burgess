<?php

namespace App\Http\Resources;

use App\Models\ConflictCheck;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConflictCheck
 */
class ConflictCheckResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'parties' => $this->parties,
            'results' => $this->when($request->routeIs('conflict-checks.show', 'conflict-checks.store', 'conflict-checks.decide'), $this->results),
            'hit_count' => $this->hit_count,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator->name),
            'created_at' => $this->created_at->toIso8601String(),
            'decision' => $this->decision?->value,
            'decision_note' => $this->decision_note,
            'decided_by' => $this->whenLoaded('decider', fn () => $this->decider?->name),
            'decided_at' => $this->decided_at?->toIso8601String(),
        ];
    }
}
