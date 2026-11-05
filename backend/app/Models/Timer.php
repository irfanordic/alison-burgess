<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone's running (or paused) timer. Stopping it turns it into a TimeEntry.
 *
 * started_at: when the work began (dates the entry). running_since: when the
 * current stretch began, or null while paused. accumulated_seconds: earlier stretches.
 */
#[Fillable(['matter_id', 'description'])]
class Timer extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'running_since' => 'immutable_datetime', 'accumulated_seconds' => 'integer'];
    }

    public function isPaused(): bool
    {
        return $this->running_since === null;
    }

    public function elapsedSeconds(): int
    {
        $current = $this->running_since === null ? 0 : (int) $this->running_since->diffInSeconds(now());

        return max(0, $this->accumulated_seconds + $current);
    }

    /** Bank the current stretch and stop counting. */
    public function pause(): void
    {
        if ($this->isPaused()) {
            return;
        }
        $this->accumulated_seconds = $this->elapsedSeconds();
        $this->running_since = null;
    }

    /** Start counting again from now. */
    public function resume(): void
    {
        if (! $this->isPaused()) {
            return;
        }
        $this->running_since = now();
    }

    /**
     * "It's actually been 45 minutes": set the elapsed time, keeping it paused or running.
     * If that reaches back before the start, the work began earlier, so move the start too.
     */
    public function correctElapsed(int $seconds): void
    {
        $this->accumulated_seconds = $seconds;
        if (! $this->isPaused()) {
            $this->running_since = now();
        }
        $earliest = now()->subSeconds($seconds)->toImmutable();
        if ($earliest->lessThan($this->started_at)) {
            $this->started_at = $earliest;
        }
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }
}
