<?php

namespace App\Http\Resources;

use App\Models\Stage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Stage
 */
class StageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'practice_area' => $this->practice_area->value,
            'name' => $this->name,
            'position' => $this->position,
            'matter_count' => $this->whenCounted('matters'),
        ];
    }
}
