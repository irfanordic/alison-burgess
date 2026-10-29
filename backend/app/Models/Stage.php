<?php

namespace App\Models;

use App\Enums\PracticeArea;
use App\Models\Concerns\BelongsToFirm;
use Database\Factories\StageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['practice_area', 'name', 'position'])]
class Stage extends Model
{
    /** @use HasFactory<StageFactory> */
    use BelongsToFirm, HasFactory;

    protected function casts(): array
    {
        return ['practice_area' => PracticeArea::class];
    }

    /**
     * Stages of one practice area, left to right.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForArea(Builder $query, PracticeArea|string $area): void
    {
        $query->where('practice_area', $area instanceof PracticeArea ? $area->value : $area)->orderBy('position');
    }

    /** @return HasMany<Matter, $this> */
    public function matters(): HasMany
    {
        return $this->hasMany(Matter::class);
    }
}
