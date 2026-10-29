<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated as BaseRedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The "guest" middleware (used by Fortify's login and register routes).
 *
 * Laravel's version always answers an already-logged-in visitor with a redirect.
 * Our frontend calls these routes with fetch() through a proxy, and following
 * that redirect lands on the API's own origin, which the browser blocks (CORS).
 * JSON callers get a plain 409 instead, which the frontend can act on.
 */
class RedirectIfAuthenticated extends BaseRedirectIfAuthenticated
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if ($request->expectsJson()) {
            foreach ($guards ?: [null] as $guard) {
                if (Auth::guard($guard)->check()) {
                    return response()->json(['message' => 'You are already logged in.'], 409);
                }
            }
        }

        return parent::handle($request, $next, ...$guards);
    }
}
