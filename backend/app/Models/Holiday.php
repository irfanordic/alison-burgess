<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A court holiday. Global reference data: shared by every firm, so no firm_id. */
#[Fillable(['jurisdiction', 'date', 'name'])]
class Holiday extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
