<?php

namespace App\Models;

use App\Enums\ParticipantRole;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['matter_id', 'contact_id', 'role', 'notes'])]
class MatterParticipant extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return ['role' => ParticipantRole::class];
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
