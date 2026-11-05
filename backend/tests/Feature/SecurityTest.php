<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Concerns\BelongsToFirm;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * App-wide security guards from the M7 security review (lesson 26). Each one
 * checks a rule for *every* route, so a route added next year is covered too.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    /** Routes anyone may call without logging in, each with the reason it's safe. */
    private const PUBLIC_ROUTES = [
        '/' => 'Laravel welcome page, no data',
        'up' => 'health check for the host',
        'api/health' => 'health check: status words only',
        'api/auth/options' => 'which login buttons to show',
        'api/cron/run' => 'needs the CRON_SECRET header; 404 without it',
        'api/document-versions/{id}/download' => 'signed 5-minute link',
        'api/exports/{id}/download' => 'signed 5-minute link',
        'api/invitations/{token}' => 'the secret token is the credential',
        'api/invitations/{token}/accept' => 'the secret token is the credential',
        'auth/google/redirect' => 'starts Google sign-in',
        'auth/google/callback' => 'checks the one-time state',
        'gmail/callback' => 'checks the session and one-time state itself',
        'sanctum/csrf-cookie' => 'hands out the CSRF cookie',
        'mcp' => 'POST needs a Bearer token (Sanctum, mcp:use ability); GET and DELETE only answer 405',
        '_boost/browser-logs' => 'development tool; not installed in production (composer --no-dev)',
    ];

    /** @return list<Route> */
    private function appRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $route) => is_string($route->getAction('controller')) && str_starts_with($route->getAction('controller'), 'App\\'),
        ));
    }

    /**
     * A route like /api/matters/{matter} loads the Matter with id {matter}. Firm-owned
     * models use BelongsToFirm, whose global scope makes another firm's id a 404.
     * A model without it would hand any logged-in user another firm's record.
     */
    public function test_every_record_loaded_from_a_url_is_limited_to_the_users_firm(): void
    {
        $checked = 0;
        foreach ($this->appRoutes() as $route) {
            [$class, $method] = explode('@', $route->getAction('controller')) + [1 => '__invoke'];
            $bound = [];
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class) && in_array($parameter->getName(), $route->parameterNames(), true)) {
                    $bound[] = $type->getName();
                    $this->assertContains(BelongsToFirm::class, class_uses_recursive($type->getName()),
                        "{$route->uri()} loads {$type->getName()}, which isn't limited to one firm.");
                    $checked++;
                }
            }
            // Two records in one URL (/matters/{matter}/participants/{participant}): the second must belong to the first.
            if (count($bound) > 1) {
                $this->assertTrue($route->enforcesScopedBindings(), "{$route->uri()} must use ->scopeBindings().");
            }
        }

        $this->assertGreaterThan(20, $checked); // the check really ran
    }

    public function test_every_route_needs_a_login_unless_it_is_on_the_public_list(): void
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $needsLogin = collect($middleware)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || str_contains($m, 'Authenticate:')));
            $guestOnly = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'guest'));
            if ($needsLogin || $guestOnly || str_starts_with($route->uri(), 'storage/')) {
                continue; // guest-only = Fortify's login/sign-up forms, which are rate-limited (below)
            }

            $this->assertArrayHasKey($route->uri(), self::PUBLIC_ROUTES, "/{$route->uri()} is public. Add a login, or add it to PUBLIC_ROUTES with the reason it's safe.");
        }
    }

    public function test_local_files_are_never_served_by_laravels_storage_route(): void
    {
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->assertFalse(config('filesystems.disks.documents.serve') ?? false);
    }

    public function test_api_answers_carry_safety_headers_and_are_not_cached(): void
    {
        $owner = $this->member(Role::Owner);
        Contact::factory()->for($owner->currentFirm)->create();

        $response = $this->actingAs($owner)->getJson('/api/contacts')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    /** X-Forwarded-For can be faked by anyone who reaches the server directly. */
    public function test_password_guessing_is_limited_per_account_even_with_faked_ips(): void
    {
        $user = $this->member(Role::Lawyer);

        foreach (range(1, 10) as $i) {
            $this->withHeader('X-Forwarded-For', "203.0.113.{$i}")
                ->postJson('/auth/login', ['email' => $user->email, 'password' => 'wrong-guess'])
                ->assertUnprocessable();
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.99')
            ->postJson('/auth/login', ['email' => $user->email, 'password' => 'wrong-guess'])
            ->assertTooManyRequests();
    }

    public function test_sign_up_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/auth/register', ['email' => "spam{$i}@example.test"])->assertUnprocessable(); // invalid, but counted
        }

        $this->postJson('/auth/register', ['email' => 'spam6@example.test'])->assertTooManyRequests();
    }

    public function test_password_reset_requests_are_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/auth/forgot-password', ['email' => 'victim@example.test'])->assertOk(); // same answer as for a real account
        }

        $this->postJson('/auth/forgot-password', ['email' => 'victim@example.test'])->assertTooManyRequests();
    }
}
