<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Adds "where firm_id = <current firm>" to every query on a tenant model.
 *
 * Fail-closed: with no current firm (logged out, queue job, console command)
 * the query matches nothing. Code that legitimately needs every firm's rows
 * must opt out explicitly with ->withoutGlobalScope(FirmScope::class).
 */
class FirmScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $firmId = Auth::user()?->current_firm_id;

        if ($firmId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('firm_id'), $firmId);
    }
}
