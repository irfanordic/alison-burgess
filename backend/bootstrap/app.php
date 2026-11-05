<?php

use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Lets the Next.js frontend use cookie sessions (Sanctum SPA auth) on /api routes.
        $middleware->statefulApi();

        // nosniff, no framing, no-store for logged-in answers (lesson 26).
        $middleware->append(SecurityHeaders::class);

        // When deployed, requests reach us through proxies (Vercel's /backend rewrite, then
        // Render's load balancer). Trusting their X-Forwarded-* headers lets Laravel see
        // the real scheme (https) and the visitor's IP (for rate limits) instead of the proxy's.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));

        // JSON callers get 409 instead of a redirect when already logged in.
        $middleware->alias(['guest' => RedirectIfAuthenticated::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
