<?php

namespace App\Http\Resources;

use App\Enums\ParticipantRole;
use App\Models\Matter;
use App\Models\MatterParticipant;
use App\Support\BusinessDate;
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
            'flat_fee_cents' => $this->when((bool) $request->user()?->can('view-billing'), $this->flat_fee_cents),
            // Which rates apply is billing information.
            'rate_tier' => $this->when(
                $request->user()?->can('view-billing') && $this->relationLoaded('rateTier'),
                fn () => $this->rateTier ? ['id' => $this->rateTier->id, 'name' => $this->rateTier->name, 'hourly_rate_cents' => $this->rateTier->hourly_rate_cents] : null,
            ),
            'status' => $this->status,
            'stage_id' => $this->stage_id,
            'stage' => $this->whenLoaded('stage', fn () => $this->stage ? ['id' => $this->stage->id, 'name' => $this->stage->name] : null),
            // Newest history row first: when it entered its current stage, and the full trail on the detail page.
            'stage_entered_at' => $this->whenLoaded('stageChanges', fn () => $this->stageChanges->first()?->created_at->toIso8601String()),
            // Calendar days in the firm's time zone (entered yesterday evening = 1 day, not 0.2).
            'days_in_stage' => $this->whenLoaded('stageChanges', fn () => ($entered = $this->stageChanges->first()?->created_at)
                ? (int) $entered->setTimezone(BusinessDate::timezone())->startOfDay()->diffInDays(BusinessDate::now()->startOfDay())
                : null),
            'stage_history' => $this->whenLoaded('stageChanges', fn () => $this->stageChanges->map(fn ($change) => [
                'from' => $change->from_name,
                'to' => $change->to_name,
                'by' => $change->relationLoaded('changer') ? $change->changer?->name : null,
                'at' => $change->created_at->toIso8601String(),
            ])->values()),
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
