<?php

use App\Http\Middleware\RequireMcpToken;
use App\Mcp\Servers\FirmServer;
use Laravel\Mcp\Facades\Mcp;

/*
| MCP servers: endpoints that AI assistants (Claude Desktop, Claude Code, ...)
| talk to. Loaded by the laravel/mcp package, outside the "api" group, so there
| is no session here: only a Bearer access token with the "mcp:use" ability
| works (issue one with `php artisan mcp:token`).
*/

Mcp::web('/mcp', FirmServer::class)
    ->middleware(['auth:sanctum', RequireMcpToken::class, 'throttle:60,1']);
