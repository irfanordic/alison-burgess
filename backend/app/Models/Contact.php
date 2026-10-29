<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'type', 'first_name', 'last_name', 'organization_name', 'aliases',
    'email', 'phone', 'address_line1', 'address_line2', 'city', 'state',
    'postal_code', 'date_of_birth', 'notes',
])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToFirm, HasFactory;

    public const TYPE_PERSON = 'person';

    public const TYPE_ORGANIZATION = 'organization';

    protected $attributes = ['aliases' => '[]'];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'date_of_birth' => 'date:Y-m-d',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact): void {
            $contact->display_name = $contact->isPerson()
                ? trim("{$contact->first_name} {$contact->last_name}")
                : (string) $contact->organization_name;
        });
    }

    public function isPerson(): bool
    {
        return $this->type === self::TYPE_PERSON;
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Case-insensitive "contains" search on name, former names (aliases) and email.
     * The trigram index on display_name keeps this fast as the table grows.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like) {
            $query->where('display_name', 'ilike', $like)
                ->orWhere('email', 'ilike', $like)
                ->orWhereRaw('aliases::text ilike ?', [$like]);
        });
    }

    /**
     * Every role this contact has had, in every matter.
     *
     * @return HasMany<MatterParticipant, $this>
     */
    public function participations(): HasMany
    {
        return $this->hasMany(MatterParticipant::class);
    }
}
