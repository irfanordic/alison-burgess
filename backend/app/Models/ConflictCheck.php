<?php

namespace App\Models;

use App\Enums\ConflictDecision;
use App\Models\Concerns\BelongsToFirm;
use Database\Factories\ConflictCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['created_by', 'subject', 'parties', 'results', 'hit_count'])]
class ConflictCheck extends Model
{
    /** @use HasFactory<ConflictCheckFactory> */
    use BelongsToFirm, HasFactory;

    protected function casts(): array
    {
        return [
            'parties' => 'array',
            'results' => 'array',
            'decision' => ConflictDecision::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function isDecided(): bool
    {
        return $this->decision !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
