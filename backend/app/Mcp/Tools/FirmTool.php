<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * The base for every tool on our MCP server.
 *
 * An AI assistant (Claude Desktop, Claude Code, ...) calls a tool with some
 * arguments; `handle()` runs. It does the same three things for every tool,
 * so no tool can forget them:
 *
 * 1. checks the token's user still belongs to a firm (else: refuse);
 * 2. writes an audit log row ("Claude, acting for Alison, read matter 2026-0007");
 * 3. hands over to the tool's own `run()`.
 *
 * Firm isolation needs no extra code here: the models' FirmScope already limits
 * every query to the token user's current firm, exactly as for the website.
 */
abstract class FirmTool extends Tool
{
    /** Builds the answer. Only data the assistant needs: no notes, contact details or money. */
    abstract protected function run(Request $request, User $user): Response;

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->currentRole() === null) {
            throw new AuthorizationException('This account is not a member of a firm.');
        }

        Audit::record('mcp.tool_called', metadata: [
            'tool' => $this->name(),
            'arguments' => $request->all(),
        ]);

        return $this->run($request, $user);
    }
}
