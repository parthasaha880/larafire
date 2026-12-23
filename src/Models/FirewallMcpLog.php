<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One message to the LaraFire MCP server, or one refused connection. Written by McpMonitor.
 */
class FirewallMcpLog extends Model
{
    public const UPDATED_AT = null;

    public const OK = 'ok';

    public const ERROR = 'error';

    public const DENIED = 'denied';

    protected $table = 'firewall_mcp_logs';

    /** @var list<string> */
    protected $fillable = [
        'transport', 'client', 'method', 'target', 'arguments', 'status', 'message',
        'duration_ms', 'ip', 'user_name', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'at' => $this->created_at?->toIso8601String(),
            'transport' => $this->transport,
            'client' => $this->client,
            'account' => $this->user_name,
            'ip' => $this->ip,
            'method' => $this->method,
            'target' => $this->target,
            'arguments' => $this->arguments,
            'status' => $this->status,
            'message' => $this->message,
            'duration_ms' => $this->duration_ms,
        ];
    }
}
