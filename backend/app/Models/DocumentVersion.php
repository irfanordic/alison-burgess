<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One uploaded file. Versions are never changed after they're written: a
 * replacement is a new version, so the history stays trustworthy.
 */
class DocumentVersion extends Model
{
    use BelongsToFirm;

    public const UPDATED_AT = null;

    /** Everything is set by DocumentController from the uploaded file, never from request input. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
