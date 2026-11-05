<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\PasswordResetLinkRequested;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /** Public account forms that get the 'auth-forms' rate limit. */
    private const LIMITED_FORMS = ['auth/register', 'auth/forgot-password', 'auth/reset-password'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Same answer for known and unknown addresses (no account enumeration).
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkRequested::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkRequested::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The reset email links to the frontend's page, which posts the new password back to us.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => rtrim(config('app.frontend_url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                // Per account, whatever IP the request claims. The visitor's IP comes from
                // X-Forwarded-For, which a caller who reaches the server directly can fake, so
                // the per-IP limit alone could be dodged with a new fake IP each try (lesson 26).
                Limit::perMinute(10)->by('account|'.$email),
                Limit::perHour(50)->by('account-hour|'.$email),
            ];
        });

        // Sign-up and password reset are public forms. Without a limit, a script could create
        // thousands of firms or flood someone's inbox with reset emails (security review, lesson 26).
        RateLimiter::for('auth-forms', function (Request $request) {
            if (! $request->isMethod('POST') || ! in_array($request->path(), self::LIMITED_FORMS, true)) {
                return Limit::none();
            }

            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('ip|'.$request->path().'|'.$request->ip()),
                Limit::perHour(10)->by('email|'.$request->path().'|'.$email), // one address, many IPs
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
