<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An hourly rate the firm charges ("Standard", "Reduced — below income threshold", "CPCS"). */
#[Fillable(['name', 'hourly_rate_cents'])]
class RateTier extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return [
            'hourly_rate_cents' => 'integer',
            'is_default' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** The firm's default tier: used for matters that don't name one. */
    public static function firmDefault(): ?self
    {
        return static::query()->active()->where('is_default', true)->first();
    }
}
