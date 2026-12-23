<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\Request;
use Larafire\Mcp\McpMonitor;
use Larafire\Mcp\McpServer;
use Larafire\Support\LarafireMcp;
use Symfony\Component\HttpFoundation\Response;

/**
 * The MCP endpoint, Streamable HTTP transport: JSON-RPC messages are POSTed and answered with JSON.
 * Stateless (no Mcp-Session-Id) and without server-sent streams, which the protocol allows.
 * AuthenticateFirewallApi has already checked the token.
 */
class FirewallMcpController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if (! LarafireMcp::enabled() || ! LarafireMcp::httpEnabled()) {
            $message = LarafireMcp::enabled()
                ? 'The HTTP channel of the LaraFire MCP server is off (Settings → MCP server).'
                : 'The LaraFire MCP server is off (Settings → MCP server).';
            McpMonitor::refused($request, 404, $message);

            return response()->json(['message' => $message], 404);
        }

        // Protect against DNS rebinding: a browser page on another site may not call it.
        $origin = rtrim(strtolower((string) $request->headers->get('Origin', '')), '/');
        if ($origin !== '' && $origin !== 'null' && $origin !== rtrim(strtolower($request->getSchemeAndHttpHost()), '/') && ! in_array($origin, LarafireMcp::allowedOrigins(), true)) {
            McpMonitor::refused($request, 403, 'Origin not allowed: '.$origin);

            return response()->json(['message' => 'Origin not allowed. Add it to FIREWALL_MCP_ORIGINS.'], 403);
        }

        if (! $request->isMethod('POST')) {
            // No server-initiated stream and no sessions to end.
            return response()->json(['message' => 'Send JSON-RPC messages with POST.'], 405, ['Allow' => 'POST']);
        }

        $version = $request->headers->get('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, LarafireMcp::PROTOCOL_VERSIONS, true)) {
            return response()->json(['message' => 'Unsupported MCP-Protocol-Version: '.$version.'. Supported: '.implode(', ', LarafireMcp::PROTOCOL_VERSIONS).'.'], 400);
        }

        $body = json_decode((string) $request->getContent(), true);
        if (! is_array($body)) {
            return response()->json(McpServer::parseError(), 400);
        }

        $user = $request->attributes->has('larafire.api_user') ? $request->user() : null;
        $server = (new McpServer($user))->monitor([
            'transport' => 'http',
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 150) ?: null,
            'user_name' => $user !== null ? (string) ($user->name ?? $user->email ?? ('#'.$user->getAuthIdentifier())) : 'LaraFire token',
        ]);
        $request->attributes->set('larafire.mcp', true);

        if (array_is_list($body) && $body !== []) {
            // A batch (protocol 2025-03-26).
            $answers = array_values(array_filter(array_map(fn ($message) => $server->handle($message), $body)));

            return $answers === [] ? response('', 202) : response()->json($answers);
        }

        $answer = $server->handle($body);

        return $answer === null ? response('', 202) : response()->json($answer, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
