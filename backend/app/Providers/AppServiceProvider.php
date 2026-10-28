<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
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
        //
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
    }
}
