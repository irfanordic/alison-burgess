<?php

namespace Tests\Feature;

use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProBonoReportTest extends TestCase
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

    private function matter(PayerType $payer = PayerType::ProBono, ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['payer_type' => $payer]);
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

    public function test_a_paralegal_cant_see_the_report(): void
    {
        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);

        $this->actingAs($paralegal)->getJson('/api/reports/pro-bono')->assertForbidden();
    }

    public function test_it_adds_up_only_pro_bono_time_in_the_period(): void
    {
        // A pro bono matter with two entries this year: 60 + 18 minutes = 1.3 hours.
        $proBono = $this->matter();
        $this->entry($proBono, $this->lawyer, ['minutes' => 60, 'worked_on' => '2026-03-10']);
        $this->entry($proBono, $this->lawyer, ['minutes' => 18, 'worked_on' => '2026-11-03']);

        // Things that must NOT count:
        $this->entry($proBono, $this->lawyer, ['minutes' => 120, 'worked_on' => '2025-12-31']);  // last year
        $this->entry($this->matter(PayerType::PrivateHourly), $this->lawyer, ['minutes' => 240]);  // a paying client

        $this->getJson('/api/reports/pro-bono')
            ->assertOk()
            ->assertJsonPath('from', '2026-01-01')
            ->assertJsonPath('to', '2026-12-31')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.matter.id', $proBono->id)
            ->assertJsonPath('data.0.hours', '1.3')
            ->assertJsonPath('total.minutes', 78)
            ->assertJsonPath('total.hours', '1.3');
    }

    public function test_deleted_time_is_left_out(): void
    {
        $proBono = $this->matter();
        $this->entry($proBono, $this->lawyer, ['minutes' => 60]);
        $this->entry($proBono, $this->lawyer, ['minutes' => 30])->delete();

        $this->getJson('/api/reports/pro-bono')->assertJsonPath('total.minutes', 60);
    }

    public function test_another_firms_pro_bono_time_is_left_out(): void
    {
        $otherLawyer = $this->member(Role::Lawyer);   // no firm given, so a brand-new firm
        $theirMatter = $this->matter(user: $otherLawyer);
        $this->entry($theirMatter, $otherLawyer, ['minutes' => 600]);

        $this->getJson('/api/reports/pro-bono')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('total.minutes', 0);
    }
}
