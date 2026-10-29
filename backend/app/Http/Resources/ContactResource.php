<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contact
 */
class ContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'display_name' => $this->display_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'organization_name' => $this->organization_name,
            'aliases' => $this->aliases,
            'email' => $this->email,
            'phone' => $this->phone,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postal_code,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'notes' => $this->notes,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'matters' => $this->whenLoaded('participations', fn () => $this->participations->map(fn ($participation) => [
                'matter_id' => $participation->matter->id,
                'reference' => $participation->matter->reference,
                'title' => $participation->matter->title,
                'status' => $participation->matter->status,
                'role' => $participation->role->value,
                'role_label' => $participation->role->label(),
            ])->values()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
