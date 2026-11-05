<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetMatter;
use App\Mcp\Tools\SearchMatters;
use App\Mcp\Tools\UpcomingDeadlines;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Our MCP server: the "menu" of tools an AI assistant may use, for the firm
 * of whoever owns the access token. Read-only for now.
 *
 * The instructions are sent to the assistant when it connects, like a short
 * briefing before it starts.
 */
#[Name('Alison Burgess')]
#[Version('0.1.0')]
#[Instructions(<<<'MARKDOWN'
    Practice management for a solo lawyer (estate planning, probate, guardianship and mental-health defense in Massachusetts).
    All data belongs to the user's law firm and is confidential.

    - Start with search_matters or upcoming_deadlines, then get_matter for details.
    - Deadlines with status "unconfirmed" or "needs_review" were computed by a rule and have not been checked by a lawyer. Always say so; never present them as certain.
    - Never calculate a court deadline yourself. Report the dates the tools return.
    - These tools only read data. To change anything, the user does it in the app.
    MARKDOWN)]
class FirmServer extends Server
{
    /** What an access token must be allowed to do to use this server. */
    public const TOKEN_ABILITY = 'mcp:use';

    protected array $tools = [
        SearchMatters::class,
        GetMatter::class,
        UpcomingDeadlines::class,
    ];
}
