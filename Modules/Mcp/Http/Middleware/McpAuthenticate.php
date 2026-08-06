<?php

namespace Modules\Mcp\Http\Middleware;

use App\User;
use Closure;
use Illuminate\Http\Request;
use Modules\Mcp\Entities\McpToken;

/**
 * FreeScout core ships no API-key auth (only a session-scoped TokenAuth for the
 * in-app shell), so MCP clients authenticate with a bearer token issued from
 * Manage > MCP Server. The token maps to a FreeScout user; all tool calls run
 * with that user's mailbox access and permissions.
 */
class McpAuthenticate
{
    public function handle(Request $request, Closure $next)
    {
        $header = (string) $request->header('Authorization', '');

        if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches)) {
            return $this->unauthorized($request, 'Missing or malformed Authorization header. Expected: Bearer <token>.');
        }

        $token = trim($matches[1]);
        $tokenHash = hash('sha256', $token);

        $mcpToken = McpToken::where('token_hash', $tokenHash)->first();

        if (!$mcpToken) {
            return $this->unauthorized($request, 'Invalid MCP token.');
        }

        $user = $mcpToken->user;

        if (!$user || (int) $user->status !== User::STATUS_ACTIVE) {
            return $this->unauthorized($request, 'The user associated with this token is not active.');
        }

        $mcpToken->last_used_at = now();
        $mcpToken->save();

        // No session is started (route runs outside the "web" middleware group),
        // so this only resolves the user for the lifetime of this request.
        auth()->setUser($user);
        $request->attributes->set('mcp_user', $user);

        return $next($request);
    }

    protected function unauthorized(Request $request, $message)
    {
        $id = null;
        $payload = json_decode($request->getContent(), true);
        if (is_array($payload) && array_key_exists('id', $payload)) {
            $id = $payload['id'];
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32001, 'message' => $message],
        ], 401);
    }
}
