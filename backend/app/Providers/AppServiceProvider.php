<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Support\Gmail\FakeGmail;
use App\Support\Gmail\Gmail;
use App\Support\Gmail\GoogleGmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Real Gmail, or the pretend mailbox for demos (never in production).
        $this->app->bind(Gmail::class, function () {
            $config = config('services.google');

            if (config('services.gmail.driver') === 'fake' && ! $this->app->isProduction()) {
                return new FakeGmail($config['redirect']);
            }

            return new GoogleGmail((string) $config['client_id'], (string) $config['client_secret'], $config['redirect']);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One gate per ability, answered by the user's role in their current firm.
        foreach (Role::ABILITIES as $ability) {
            Gate::define($ability, fn (User $user) => $user->currentRole()?->allows($ability) ?? false);
        }

        // Long passwords; in production also reject ones seen in known data breaches.
        Password::defaults(function () {
            $rule = Password::min(12);

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // N+1 guard (lesson 24): on your laptop and in tests, reading a relation that
        // wasn't eager-loaded on a list of models throws, so the mistake shows up in a
        // test instead of as a slow page for a firm with 2,000 matters. On servers it
        // stays off: a missing ->with() should make a page slower, never break it.
        Model::preventLazyLoading($this->app->environment('local', 'testing'));
    }
}
