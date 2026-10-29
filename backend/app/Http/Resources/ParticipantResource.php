<?php

namespace App\Http\Resources;

use App\Models\MatterParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MatterParticipant
 */
class ParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'notes' => $this->notes,
            'contact' => $this->whenLoaded('contact', fn () => [
                'id' => $this->contact->id,
                'display_name' => $this->contact->display_name,
                'type' => $this->contact->type,
                'email' => $this->contact->email,
                'phone' => $this->contact->phone,
                'archived' => $this->contact->archived_at !== null,
            ]),
        ];
    }
}
