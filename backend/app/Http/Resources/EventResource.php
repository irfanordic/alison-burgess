<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'title' => $this->title,
            'date' => $this->date->format('Y-m-d'),
            'starts_at' => Event::clock($this->starts_at), // local time at the firm, e.g. "09:00"
            'ends_at' => Event::clock($this->ends_at),
            'location' => $this->location,
            'cancelled' => $this->isCancelled(),
        ];
    }
}
