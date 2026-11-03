<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\SyncGmailMailbox;
use App\Models\GmailAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CronTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_a_configured_secret_the_endpoint_does_not_exist(): void
    {
        config(['services.cron.secret' => '']);

        $this->postJson('/api/cron/run', [], ['Authorization' => 'Bearer '])->assertNotFound();
    }

    public function test_a_wrong_secret_is_refused_and_runs_nothing(): void
    {
        config(['services.cron.secret' => 'right-secret']);
        Queue::fake([SyncGmailMailbox::class]);
        $this->connectedMailbox();

        $this->postJson('/api/cron/run', [], ['Authorization' => 'Bearer wrong-secret'])->assertUnauthorized();
        $this->postJson('/api/cron/run')->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_the_right_secret_runs_the_scheduled_work(): void
    {
        config(['services.cron.secret' => 'right-secret']);
        Queue::fake([SyncGmailMailbox::class]);
        $account = $this->connectedMailbox();

        $this->postJson('/api/cron/run', [], ['Authorization' => 'Bearer right-secret'])->assertOk();

        Queue::assertPushed(SyncGmailMailbox::class, fn ($job) => $job->gmailAccountId === $account->id);
    }

    public function test_demo_data_is_only_added_to_an_empty_database(): void
    {
        $this->artisan('demo:seed-if-empty')->assertSuccessful();
        $users = User::count();
        $this->assertGreaterThan(0, $users);

        $this->artisan('demo:seed-if-empty')->expectsOutput('The database already has users; demo data not added.')->assertSuccessful();
        $this->assertSame($users, User::count());
    }

    private function connectedMailbox(): GmailAccount
    {
        $user = $this->member(Role::Lawyer);
        $account = new GmailAccount;
        $account->forceFill([
            'firm_id' => $user->current_firm_id, 'user_id' => $user->id, 'email' => 'alison@gmail.test',
            'access_token' => 'a', 'refresh_token' => 'r', 'token_expires_at' => now()->addHour(),
        ])->save();

        return $account;
    }
}
