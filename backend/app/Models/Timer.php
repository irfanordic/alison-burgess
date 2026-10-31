<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone's running timer. Stopping it turns it into a TimeEntry. */
#[Fillable(['matter_id', 'description'])]
class Timer extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime'];
    }

    public function elapsedSeconds(): int
    {
        return max(0, (int) $this->started_at->diffInSeconds(now()));
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }
}
