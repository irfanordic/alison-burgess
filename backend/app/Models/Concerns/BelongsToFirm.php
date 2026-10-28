<?php

namespace App\Models\Concerns;

use App\Models\Firm;
use App\Models\Scopes\FirmScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Makes a model tenant-owned: queries only ever see the current firm's rows,
 * and new rows are stamped with the current firm automatically.
 */
trait BelongsToFirm
{
    public static function bootBelongsToFirm(): void
    {
        static::addGlobalScope(new FirmScope);

        static::creating(function ($model) {
            $model->firm_id ??= Auth::user()?->current_firm_id;
        });
    }

    /** @return BelongsTo<Firm, $this> */
    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }
}
