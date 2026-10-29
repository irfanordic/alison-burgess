<?php

namespace App\Actions;

use App\Models\Contact;
use App\Models\MatterParticipant;
use Illuminate\Support\Collection;

/**
 * Searches the current firm's contacts — including archived ones, because
 * former clients count (Rule 1.9) — for each party in a conflict check.
 *
 * Matching uses Postgres trigram word similarity, so typos and partial names
 * still match ("Rivira" ≈ "Rivera"). The threshold is tuned for recall: an
 * extra "possible" match costs a lawyer seconds; a missed conflict can cost
 * them their license.
 */
class SearchForConflicts
{
    /** word_similarity() at or above this counts as a match (measured on real names). */
    public const THRESHOLD = 0.4;

    /** At or above this (but not identical) a match is labelled "strong". */
    public const STRONG = 0.7;

    private const MAX_HITS_PER_PARTY = 25;

    /**
     * @param  list<array{name: string, email?: string|null}>  $parties
     * @return list<array{party: array{name: string, email: string|null}, hits: list<array<string, mixed>>}>
     */
    public function handle(array $parties): array
    {
        return array_map(fn (array $party) => [
            'party' => ['name' => $party['name'], 'email' => $party['email'] ?? null],
            'hits' => $this->hitsFor($party['name'], $party['email'] ?? null),
        ], $parties);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hitsFor(string $name, ?string $email): array
    {
        $aliasScore = '(select coalesce(max(word_similarity(?, a)), 0) from jsonb_array_elements_text(aliases) a)';
        $bestAlias = '(select a from jsonb_array_elements_text(aliases) a order by word_similarity(?, a) desc limit 1)';
        $email = $email !== null ? strtolower(trim($email)) : null;

        // The tenant scope (BelongsToFirm) limits this to the current firm.
        $rows = Contact::query()
            ->select(['id', 'type', 'display_name', 'email', 'archived_at'])
            ->selectRaw('word_similarity(?, display_name) as name_score', [$name])
            ->selectRaw("{$aliasScore} as alias_score", [$name])
            ->selectRaw("{$bestAlias} as best_alias", [$name])
            // A bare null parameter has no type in Postgres, so decide the email column in PHP.
            ->when(
                $email !== null,
                fn ($query) => $query->selectRaw('lower(email) = ? as email_match', [$email]),
                fn ($query) => $query->selectRaw('false as email_match'),
            )
            ->where(function ($query) use ($name, $email, $aliasScore) {
                $query->whereRaw('word_similarity(?, display_name) >= ?', [$name, self::THRESHOLD])
                    ->orWhereRaw("{$aliasScore} >= ?", [$name, self::THRESHOLD]);

                if ($email !== null) {
                    $query->orWhereRaw('lower(email) = ?', [$email]);
                }
            })
            ->get();

        $roles = $this->rolesFor($rows->pluck('id'));

        return $rows
            ->map(fn (Contact $contact) => $this->describe($contact, $name) + ['matters' => $roles->get($contact->id, [])])
            ->sortByDesc('score')
            ->take(self::MAX_HITS_PER_PARTY)
            ->values()
            ->all();
    }

    /**
     * Each contact's roles across all matters, keyed by contact id — so the
     * lawyer sees "client in 2026-0001 (closed)", not just a name.
     *
     * @param  Collection<int, int>  $contactIds
     * @return Collection<int, list<array<string, string>>>
     */
    private function rolesFor(Collection $contactIds): Collection
    {
        return MatterParticipant::query()
            ->whereIn('contact_id', $contactIds)
            ->with('matter:id,reference,title,status')
            ->get()
            ->groupBy('contact_id')
            ->map(fn (Collection $participations) => $participations->map(fn (MatterParticipant $participation) => [
                'reference' => $participation->matter->reference,
                'title' => $participation->matter->title,
                'status' => $participation->matter->status,
                'role' => $participation->role->label(),
            ])->values()->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Contact $contact, string $name): array
    {
        $nameScore = (float) $contact->name_score;
        $aliasScore = (float) $contact->alias_score;

        [$matchedOn, $matchedValue, $score] = match (true) {
            (bool) $contact->email_match => ['email', $contact->email, 1.0],
            $aliasScore > $nameScore => ['alias', $contact->best_alias, $aliasScore],
            default => ['name', $contact->display_name, $nameScore],
        };

        $exact = $matchedOn === 'email' || mb_strtolower(trim($matchedValue)) === mb_strtolower(trim($name));

        return [
            'contact_id' => $contact->id,
            'display_name' => $contact->display_name,
            'type' => $contact->type,
            'archived' => $contact->archived_at !== null,
            'matched_on' => $matchedOn,
            'matched_value' => $matchedValue,
            'score' => round($score, 2),
            'strength' => match (true) {
                $exact => 'exact',
                $score >= self::STRONG => 'strong',
                default => 'possible',
            },
        ];
    }
}
