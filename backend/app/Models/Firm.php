<?php

namespace App\Models;

use App\Support\DefaultStages;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Firm extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Every firm starts with a sensible pipeline for each practice area.
        static::created(function (Firm $firm): void {
            foreach (DefaultStages::all() as $area => $names) {
                foreach ($names as $index => $name) {
                    $stage = new Stage(['practice_area' => $area, 'name' => $name, 'position' => $index + 1]);
                    $stage->firm_id = $firm->id;
                    $stage->save();
                }
            }
        });
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<Stage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')->withPivot('role')->withTimestamps();
    }
}
