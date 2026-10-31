<?php

namespace App\Models;

use App\Enums\TimeRounding;
use App\Support\DefaultDeadlineRules;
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

    /** Mirrors the column default, so a new firm reads "up" before it's re-fetched. */
    protected $attributes = ['time_rounding' => 'up'];

    protected function casts(): array
    {
        return [
            'reminder_offsets' => 'array',
            'time_rounding' => TimeRounding::class,
        ];
    }

    protected static function booted(): void
    {
        // Every firm starts with a sensible pipeline for each practice area…
        static::created(function (Firm $firm): void {
            foreach (DefaultStages::all() as $area => $names) {
                foreach ($names as $index => $name) {
                    $stage = new Stage(['practice_area' => $area, 'name' => $name, 'position' => $index + 1]);
                    $stage->firm_id = $firm->id;
                    $stage->save();
                }
            }

            // …and the Massachusetts starter deadline rules (unverified until a lawyer checks them).
            foreach (DefaultDeadlineRules::all() as $rule) {
                $stageName = $rule['stage'];
                unset($rule['stage']);
                $model = new DeadlineRule($rule + ['jurisdiction' => 'MA']);
                $model->firm_id = $firm->id;
                $model->stage_id = $stageName === null ? null : $firm->stages()
                    ->withoutGlobalScopes()
                    ->where('practice_area', $rule['practice_area'])
                    ->where('name', $stageName)
                    ->value('id');
                $model->save();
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

    /** @return HasMany<DeadlineRule, $this> */
    public function deadlineRules(): HasMany
    {
        return $this->hasMany(DeadlineRule::class);
    }

    /** @return HasMany<RateTier, $this> */
    public function rateTiers(): HasMany
    {
        return $this->hasMany(RateTier::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')->withPivot('role')->withTimestamps();
    }
}
