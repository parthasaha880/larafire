<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Larafire\Database\Factories\FirewallLogFactory;

class FirewallLog extends Model
{
    /** @use HasFactory<FirewallLogFactory> */
    use HasFactory;

    protected static function newFactory(): FirewallLogFactory
    {
        return FirewallLogFactory::new();
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ip',
        'level',
        'middleware',
        'channel',
        'user_id',
        'url',
        'method',
        'user_agent',
        'request',
        'headers',
        'response_code',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request' => 'array',
            'headers' => 'array',
            'response_code' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(larafire_user_model());
    }
}
