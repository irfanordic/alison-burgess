<?php

namespace Tests\Feature;

use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Matter;
use App\Models\RateTier;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
        $this->travelTo('2026-11-04 15:00:00'); // a Wednesday afternoon in Boston
    }

    private function matter(PayerType $payer = PayerType::PrivateHourly, ?RateTier $tier = null, ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['payer_type' => $payer, 'rate_tier_id' => $tier?->id]);
    }

    private function tier(string $name, int $cents, bool $default = false, ?User $user = null): RateTier
    {
        $tier = new RateTier(['name' => $name, 'hourly_rate_cents' => $cents]);
        $tier->firm_id = ($user ?? $this->lawyer)->current_firm_id;
        $tier->is_default = $default;
        $tier->save();

        return $tier;
    }

    private function entry(Matter $matter, User $user, array $attributes = []): TimeEntry
    {
        $entry = new TimeEntry($attributes + ['worked_on' => '2026-11-03', 'minutes' => 60, 'description' => 'Drafted the petition', 'billable' => true]);
        $entry->matter_id = $matter->id;
        $entry->user_id = $user->id;
        $entry->firm_id = $matter->firm_id;
        $entry->rate_cents = $attributes['rate_cents'] ?? 25000;
        $entry->save();

        return $entry;
    }

    public function test_logging_time_rounds_it_up_and_takes_the_matters_rate(): void
    {
        $matter = $this->matter(tier: $this->tier('Reduced', 15000));
        $this->tier('Standard', 25000, default: true);

        $this->postJson('/api/time-entries', [
            'matter_id' => $matter->id,
            'worked_on' => '2026-11-04',
            'minutes' => 43,
            'description' => 'Called Dr. Patel about the medical certificate',
        ])
            ->assertCreated()
            ->assertJsonPath('data.minutes', 48)
            ->assertJsonPath('data.hours', '0.8')
            ->assertJsonPath('data.billable', true)
            ->assertJsonPath('data.rate_cents', 15000)
            ->assertJsonPath('data.amount_cents', 12000)
            ->assertJsonPath('data.user.name', $this->lawyer->name);

        $entry = TimeEntry::sole();
        $this->assertSame($this->lawyer->id, $entry->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'time_entry.created', 'subject_id' => $entry->id, 'user_id' => $this->lawyer->id]);
    }

    public function test_without_a_matter_tier_the_firm_default_applies_then_zero(): void
    {
        $matter = $this->matter();
        $payload = ['matter_id' => $matter->id, 'worked_on' => '2026-11-04', 'minutes' => 60, 'description' => 'Reviewed the inventory'];

        $this->postJson('/api/time-entries', $payload)->assertJsonPath('data.rate_cents', 0);

        $this->tier('Standard', 25000, default: true);
        $this->postJson('/api/time-entries', $payload)->assertJsonPath('data.rate_cents', 25000);
    }

    public function test_a_paralegal_logs_time_but_sees_no_rates_and_cant_set_one(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($paralegal);
        $matter = $this->matter();
        $payload = ['matter_id' => $matter->id, 'worked_on' => '2026-11-04', 'minutes' => 30, 'description' => 'Ordered death certificates'];

        $this->postJson('/api/time-entries', $payload + ['rate_cents' => 100])
            ->assertJsonValidationErrors(['rate_cents' => 'Only people who handle billing can change the rate.']);

        $this->postJson('/api/time-entries', $payload)
            ->assertCreated()
            ->assertJsonMissingPath('data.rate_cents')
            ->assertJsonMissingPath('data.amount_cents');

        $this->getJson("/api/matters/{$matter->id}/time-entries")
            ->assertOk()
            ->assertJsonPath('totals.hours', '0.5')
            ->assertJsonMissingPath('totals.billable_amount_cents');
    }

    public function test_pro_bono_time_is_never_billable_and_flat_fee_time_starts_unbilled(): void
    {
        $proBono = $this->matter(PayerType::ProBono);
        $payload = ['matter_id' => $proBono->id, 'worked_on' => '2026-11-04', 'minutes' => 60, 'description' => 'Hearing prep'];

        $this->postJson('/api/time-entries', $payload + ['billable' => true])
            ->assertJsonValidationErrors(['billable' => 'Time on a pro bono matter can’t be billed.']);
        $this->postJson('/api/time-entries', $payload)->assertJsonPath('data.billable', false);

        $flatFee = $this->matter(PayerType::PrivateFlatFee);
        $this->postJson('/api/time-entries', ['matter_id' => $flatFee->id] + $payload)->assertJsonPath('data.billable', false);
        $this->postJson('/api/time-entries', ['matter_id' => $flatFee->id, 'billable' => true] + $payload)->assertJsonPath('data.billable', true);
    }

    public function test_what_a_valid_entry_needs(): void
    {
        $this->postJson('/api/time-entries', [])
            ->assertJsonValidationErrors(['matter_id', 'worked_on', 'minutes', 'description' => 'Describe the work. It appears on the client’s bill.']);

        $this->postJson('/api/time-entries', ['matter_id' => $this->matter()->id, 'worked_on' => '2026-11-05', 'minutes' => 1441, 'description' => 'x'])
            ->assertJsonValidationErrors([
                'worked_on' => 'Time can’t be logged for a day that hasn’t happened yet.',
                'minutes' => 'One entry can’t be longer than 24 hours.',
            ]);
    }

    public function test_time_cant_be_logged_on_another_firms_matter(): void
    {
        $theirs = $this->matter(user: $this->member(Role::Owner));

        $this->postJson('/api/time-entries', ['matter_id' => $theirs->id, 'worked_on' => '2026-11-04', 'minutes' => 60, 'description' => 'x'])
            ->assertJsonValidationErrors(['matter_id' => 'Choose one of your firm’s matters.']);
        $this->getJson("/api/matters/{$theirs->id}/time-entries")->assertNotFound();
        $this->putJson('/api/time-entries/'.$this->entry($theirs, $this->lawyer)->id, ['minutes' => 6])->assertNotFound();
    }

    public function test_people_correct_their_own_entries_but_not_a_colleagues(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $matter = $this->matter();
        $lawyersEntry = $this->entry($matter, $this->lawyer);
        $ownEntry = $this->entry($matter, $paralegal, ['minutes' => 30]);
        $this->actingAs($paralegal);

        $this->putJson("/api/time-entries/{$lawyersEntry->id}", ['minutes' => 6])->assertForbidden();
        $this->deleteJson("/api/time-entries/{$lawyersEntry->id}")->assertForbidden();

        $this->putJson("/api/time-entries/{$ownEntry->id}", ['minutes' => 40, 'description' => 'Ordered certificates and filed the request'])
            ->assertOk()
            ->assertJsonPath('data.minutes', 42)
            ->assertJsonPath('data.can_edit', true);

        $log = AuditLog::latest('id')->first();
        $this->assertSame('time_entry.updated', $log->action);
        $this->assertSame(['minutes' => 30, 'description' => 'Drafted the petition'], $log->before);
    }

    public function test_billing_can_correct_anyones_rate_and_moving_an_entry_takes_the_new_matters_rate(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $entry = $this->entry($this->matter(), $paralegal, ['rate_cents' => 25000]);

        $this->putJson("/api/time-entries/{$entry->id}", ['rate_cents' => 9500])
            ->assertOk()
            ->assertJsonPath('data.rate_cents', 9500)
            ->assertJsonPath('data.amount_cents', 9500);

        $reduced = $this->matter(tier: $this->tier('Reduced', 15000));
        $this->putJson("/api/time-entries/{$entry->id}", ['matter_id' => $reduced->id])
            ->assertOk()
            ->assertJsonPath('data.matter.id', $reduced->id)
            ->assertJsonPath('data.rate_cents', 15000);

        $proBono = $this->matter(PayerType::ProBono);
        $this->putJson("/api/time-entries/{$entry->id}", ['matter_id' => $proBono->id])->assertJsonPath('data.billable', false);
    }

    public function test_deleting_hides_the_entry_but_keeps_the_record(): void
    {
        $matter = $this->matter();
        $entry = $this->entry($matter, $this->lawyer);

        $this->deleteJson("/api/time-entries/{$entry->id}")->assertNoContent();

        $this->getJson("/api/matters/{$matter->id}/time-entries")->assertJsonCount(0, 'data');
        $this->assertSoftDeleted($entry);
        $this->assertDatabaseHas('audit_logs', ['action' => 'time_entry.deleted', 'subject_id' => $entry->id]);
    }

    public function test_matter_totals_count_only_billable_time_towards_the_amount(): void
    {
        $matter = $this->matter();
        $this->entry($matter, $this->lawyer, ['minutes' => 78, 'rate_cents' => 25000]);
        $this->entry($matter, $this->lawyer, ['minutes' => 6, 'rate_cents' => 12555]);
        $this->entry($matter, $this->lawyer, ['minutes' => 60, 'billable' => false]);

        $this->getJson("/api/matters/{$matter->id}/time-entries")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('totals.hours', '2.4')
            ->assertJsonPath('totals.billable_hours', '1.4')
            ->assertJsonPath('totals.billable_amount_cents', 32500 + 1256);
    }

    public function test_raising_a_tiers_rate_leaves_logged_time_at_its_old_rate(): void
    {
        $tier = $this->tier('Standard', 25000, default: true);
        $matter = $this->matter(tier: $tier);
        $this->postJson('/api/time-entries', ['matter_id' => $matter->id, 'worked_on' => '2026-11-04', 'minutes' => 60, 'description' => 'Drafting']);

        $tier->update(['hourly_rate_cents' => 30000]);

        $this->assertSame(25000, TimeEntry::sole()->rate_cents);
    }

    public function test_the_time_page_shows_your_week_unless_another_person_or_period_is_asked_for(): void
    {
        $colleague = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $matter = $this->matter();
        $this->entry($matter, $this->lawyer, ['worked_on' => '2026-11-02']); // Monday this week
        $this->entry($matter, $this->lawyer, ['worked_on' => '2026-11-01']); // last Sunday
        $this->entry($matter, $colleague, ['worked_on' => '2026-11-03']);

        $this->getJson('/api/time-entries')
            ->assertOk()
            ->assertJsonPath('from', '2026-11-02')
            ->assertJsonPath('to', '2026-11-08')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.matter.reference', $matter->reference);

        $this->getJson('/api/time-entries?from=2026-10-26')->assertJsonPath('to', '2026-11-01')->assertJsonCount(1, 'data');
        $this->getJson("/api/time-entries?user_id={$colleague->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_edit', true);
        $this->getJson('/api/time-entries?user_id='.$this->member(Role::Lawyer)->id)->assertJsonValidationErrors('user_id');
        $this->getJson('/api/time-entries?from=2026-01-01&to=2026-11-01')->assertUnprocessable()->assertJsonPath('message', 'Pick a period of three months or less.');
    }
}
