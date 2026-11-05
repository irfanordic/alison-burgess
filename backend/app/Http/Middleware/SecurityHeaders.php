<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safety headers on every backend response (security review, lesson 26).
 *
 * The browser normally reaches us through the frontend's /backend proxy, and the
 * frontend sets its own headers for pages (next.config.ts). These cover the API
 * answers themselves, including file downloads.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        // Never guess a file's type: a "PDF" must not be run as a web page.
        $headers->set('X-Content-Type-Options', 'nosniff');
        // Nobody may show our responses inside their own page (clickjacking).
        $headers->set('X-Frame-Options', 'DENY');
        if (str_contains((string) $headers->get('Content-Type'), 'json')) {
            // Data, never a page: forbid it from loading or running anything. (Not on PDFs,
            // where it could get in the way of the browser's built-in viewer.)
            $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }
        // Don't tell other sites which of our URLs someone came from (they can contain matter ids).
        $headers->set('Referrer-Policy', 'no-referrer');

        // Client data must not be kept in a shared computer's browser cache or by a proxy.
        if ($request->user() !== null) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
