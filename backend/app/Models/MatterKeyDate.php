<?php

namespace App\Models;

use App\Enums\TriggerDate;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['firm_id', 'matter_id', 'key', 'date'])]
class MatterKeyDate extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return ['key' => TriggerDate::class, 'date' => 'date:Y-m-d'];
    }
}
