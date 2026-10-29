<?php

namespace App\Http\Resources;

use App\Enums\ParticipantRole;
use App\Models\Matter;
use App\Models\MatterParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Matter
 */
class MatterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'practice_area' => $this->practice_area->value,
            'practice_area_label' => $this->practice_area->label(),
            'payer_type' => $this->payer_type->value,
            'payer_type_label' => $this->payer_type->label(),
            'status' => $this->status,
            'stage' => $this->stage,
            'docket_number' => $this->docket_number,
            'description' => $this->description,
            'opened_on' => $this->opened_on->format('Y-m-d'),
            'closed_on' => $this->closed_on?->format('Y-m-d'),
            'closing_reason' => $this->closing_reason,
            'responsible_user' => $this->whenLoaded('responsibleUser', fn () => $this->responsibleUser
                ? ['id' => $this->responsibleUser->id, 'name' => $this->responsibleUser->name]
                : null),
            'conflict_check' => $this->whenLoaded('conflictCheck', fn () => $this->conflictCheck
                ? ['id' => $this->conflictCheck->id, 'decision' => $this->conflictCheck->decision?->value]
                : null),
            'clients' => $this->whenLoaded('participants', fn () => $this->participants
                ->filter(fn (MatterParticipant $participant) => $participant->role === ParticipantRole::Client)
                ->map(fn (MatterParticipant $participant) => $participant->contact?->display_name)
                ->values()),
            'participants' => ParticipantResource::collection($this->whenLoaded('participants')),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
