<?php

namespace Tests\Feature;

use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Matter;
use App\Models\RateTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateTierTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member(Role::Owner);
        $this->actingAs($this->owner);
    }

    public function test_the_owner_sets_up_tiers_and_the_first_one_is_the_default(): void
    {
        $this->postJson('/api/rate-tiers', ['name' => 'Standard', 'hourly_rate_cents' => 25000])
            ->assertCreated()
            ->assertJsonPath('data.0.name', 'Standard')
            ->assertJsonPath('data.0.is_default', true);

        $this->postJson('/api/rate-tiers', ['name' => 'Reduced — below income threshold', 'hourly_rate_cents' => 15000])
            ->assertJsonPath('data.1.is_default', false);

        $reduced = RateTier::where('name', 'like', 'Reduced%')->sole();
        $this->putJson("/api/rate-tiers/{$reduced->id}", ['name' => $reduced->name, 'hourly_rate_cents' => 14000, 'is_default' => true])
            ->assertOk()
            ->assertJsonPath('data.0.id', $reduced->id)
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.1.is_default', false);

        $log = AuditLog::where('action', 'rate_tier.updated')->sole();
        $this->assertEqualsCanonicalizing(['hourly_rate_cents' => 14000, 'is_default' => true], $log->after);
    }

    public function test_lawyers_can_see_the_rates_but_only_owners_change_them_and_paralegals_see_nothing(): void
    {
        $lawyer = $this->member(Role::Lawyer, $this->owner->currentFirm);
        $this->actingAs($lawyer)->getJson('/api/rate-tiers')->assertOk()->assertJsonPath('rounding', 'up');
        $this->postJson('/api/rate-tiers', ['name' => 'Standard', 'hourly_rate_cents' => 25000])->assertForbidden();
        $this->putJson('/api/settings/time-rounding', ['rounding' => 'down'])->assertForbidden();

        $paralegal = $this->member(Role::Paralegal, $this->owner->currentFirm);
        $this->actingAs($paralegal)->getJson('/api/rate-tiers')->assertForbidden();
    }

    public function test_names_must_be_unique_among_active_tiers(): void
    {
        $this->postJson('/api/rate-tiers', ['name' => 'Standard', 'hourly_rate_cents' => 25000]);
        $this->postJson('/api/rate-tiers', ['name' => 'Reduced', 'hourly_rate_cents' => 15000]);

        $this->postJson('/api/rate-tiers', ['name' => 'Reduced', 'hourly_rate_cents' => 12000])->assertJsonValidationErrors('name');

        $this->postJson('/api/rate-tiers/'.RateTier::where('name', 'Reduced')->value('id').'/archive')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/rate-tiers', ['name' => 'Reduced', 'hourly_rate_cents' => 12000])->assertCreated();
    }

    public function test_the_default_tier_cant_be_archived(): void
    {
        $this->postJson('/api/rate-tiers', ['name' => 'Standard', 'hourly_rate_cents' => 25000]);

        $this->postJson('/api/rate-tiers/'.RateTier::sole()->id.'/archive')
            ->assertConflict()
            ->assertJsonPath('message', 'Make another tier the default before archiving this one.');
    }

    public function test_another_firms_tier_is_not_found(): void
    {
        $other = $this->member(Role::Owner);
        $tier = new RateTier(['name' => 'Theirs', 'hourly_rate_cents' => 1]);
        $tier->firm_id = $other->current_firm_id;
        $tier->save();

        $this->putJson("/api/rate-tiers/{$tier->id}", ['name' => 'Mine', 'hourly_rate_cents' => 2])->assertNotFound();
    }

    public function test_the_owner_chooses_how_time_is_rounded(): void
    {
        $this->putJson('/api/settings/time-rounding', ['rounding' => 'nearest'])->assertOk()->assertJsonPath('rounding', 'nearest');
        $this->putJson('/api/settings/time-rounding', ['rounding' => 'sideways'])->assertJsonValidationErrors('rounding');

        $this->assertDatabaseHas('audit_logs', ['action' => 'firm.time_rounding_changed']);
    }

    public function test_a_matters_tier_is_set_by_billing_people_and_hidden_from_paralegals(): void
    {
        $this->postJson('/api/rate-tiers', ['name' => 'Reduced', 'hourly_rate_cents' => 15000]);
        $tier = RateTier::sole();
        $matter = Matter::factory()->for($this->owner->currentFirm)->create(['payer_type' => PayerType::PrivateHourly]);
        $edit = ['title' => $matter->title, 'practice_area' => 'estate_planning', 'payer_type' => 'private_hourly'];

        $this->putJson("/api/matters/{$matter->id}", $edit + ['rate_tier_id' => $tier->id])
            ->assertOk()
            ->assertJsonPath('data.rate_tier.name', 'Reduced');
        // "Who set the tier" is answered by the audit log.
        $this->assertSame(['rate_tier_id' => $tier->id], AuditLog::where('action', 'matter.updated')->sole()->after);

        $paralegal = $this->member(Role::Paralegal, $this->owner->currentFirm);
        $this->actingAs($paralegal)->getJson("/api/matters/{$matter->id}")->assertOk()->assertJsonMissingPath('data.rate_tier');
        $this->putJson("/api/matters/{$matter->id}", $edit + ['rate_tier_id' => null])
            ->assertJsonValidationErrors(['rate_tier_id' => 'Only people who handle billing can set the rate tier.']);
        // Editing other fields leaves the tier alone.
        $this->putJson("/api/matters/{$matter->id}", ['title' => 'Renamed'] + $edit)->assertOk();
        $this->assertSame($tier->id, $matter->fresh()->rate_tier_id);
    }

    public function test_an_archived_tier_stays_on_its_matters_but_cant_be_newly_chosen(): void
    {
        $this->postJson('/api/rate-tiers', ['name' => 'Standard', 'hourly_rate_cents' => 25000]);
        $this->postJson('/api/rate-tiers', ['name' => 'Old reduced', 'hourly_rate_cents' => 12000]);
        $old = RateTier::where('name', 'Old reduced')->sole();
        $keeps = Matter::factory()->for($this->owner->currentFirm)->create(['rate_tier_id' => $old->id]);
        $other = Matter::factory()->for($this->owner->currentFirm)->create();
        $this->postJson("/api/rate-tiers/{$old->id}/archive");
        $edit = ['practice_area' => 'estate_planning', 'payer_type' => 'private_hourly', 'rate_tier_id' => $old->id];

        $this->putJson("/api/matters/{$keeps->id}", ['title' => 'Still reduced'] + $edit)->assertOk();
        $this->putJson("/api/matters/{$other->id}", ['title' => 'Newly reduced'] + $edit)
            ->assertJsonValidationErrors(['rate_tier_id' => 'Choose one of your firm’s rate tiers.']);
    }
}
