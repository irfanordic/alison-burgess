<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'name' => $this->name,
            'folder' => $this->folder,
            'original_held_at' => $this->original_held_at,
            'archived' => $this->isArchived(),
            // Newest first; versions[0] is the current file.
            'versions' => $this->versions->map(fn (DocumentVersion $version) => [
                'id' => $version->id,
                'version' => $version->version,
                'original_name' => $version->original_name,
                'mime_type' => $version->mime_type,
                'size' => $version->size,
                'uploaded_by' => $version->uploader?->name,
                'uploaded_at' => $version->created_at->toIso8601String(),
            ])->all(),
        ];
    }
}
