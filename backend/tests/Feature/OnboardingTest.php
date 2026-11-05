<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\RateTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->member(Role::Owner);
        $this->actingAs($this->owner);
    }

    public function test_a_lawyer_cant_see_the_checklist(): void
    {
        $lawyer = $this->member(Role::Lawyer, $this->owner->currentFirm);

        $this->actingAs($lawyer)->getJson('/api/onboarding')->assertForbidden();

    }

    public function test_a_brand_new_firm_has_nothing_done(): void
    {

        $this->getJson('/api/onboarding')->assertOk()->assertExactJson(['data' => [
            'rates' => false,
            'gmail' => false,
            'invoice_details' => false,
            'first_matter' => false,
        ]]);
    }

    public function test_each_step_ticks_itself_off(): void
    {
        $firm = $this->owner->currentFirm;
        RateTier::forceCreate(['firm_id' => $firm->id, 'name' => 'Standard', 'hourly_rate_cents' => 25000, 'is_default' => true]);
        $firm->forceFill(['invoice_address' => "100 Example Street\nQuincy, MA 02169"])->save();
        GmailAccount::forceCreate(['firm_id' => $firm->id, 'user_id' => $this->owner->id, 'email' => 'owner@gmail.test', 'access_token' => 'secret-access', 'refresh_token' => 'secret-refresh', 'token_expires_at' => now()->addHour()]);
        Matter::factory()->for($firm)->create();

        $this->getJson('/api/onboarding')->assertOk()
            ->assertJsonPath('data.rates', true)
            ->assertJsonPath('data.invoice_details', true)
            ->assertJsonPath('data.gmail', true)
            ->assertJsonPath('data.first_matter', true);
    }

    public function test_another_firms_matter_doesnt_count(): void
    {
        $stranger = $this->member(Role::Owner); // no firm given, so a brand-new, different firm
        Matter::factory()->for($stranger->currentFirm)->create();

        $this->getJson('/api/onboarding')->assertOk()->assertJsonPath('data.first_matter', false);
    }
}
