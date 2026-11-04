<?php

namespace App\Http\Middleware;

use App\Mcp\Servers\FirmServer;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a real access token with the "mcp:use" ability may use the MCP server.
 *
 * Sanctum's own ability check lets a logged-in browser session through (it
 * treats a session as "allowed everything"). The /mcp route has no session
 * today, so that can't happen, but we don't want security to hang on a
 * routing detail: this says "token, or nothing" explicitly.
 */
class RequireMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            abort(401, 'An MCP access token is required.');
        }

        if (! $token->can(FirmServer::TOKEN_ABILITY)) {
            abort(403, 'This token is not allowed to use the MCP server.');
        }

        return $next($request);
    }
}
