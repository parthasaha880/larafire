<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Risk score of one IP: grows with its attacks and fades over time (see ReputationService).
 */
class FirewallIpScore extends Model
{
    protected $table = 'firewall_ip_scores';

    /**
     * @var list<string>
     */
    protected $fillable = ['ip', 'score', 'attacks', 'rules', 'stages', 'last_attack_at', 'banned_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'float',
            'attacks' => 'integer',
            'rules' => 'array',
            'stages' => 'array',
            'last_attack_at' => 'datetime',
            'banned_at' => 'datetime',
        ];
    }

    public static function tableExists(): bool
    {
        static $known = null;

        if ($known !== null) {
            return $known;
        }

        try {
            return $known = (bool) Cache::remember('larafire.ip_scores.table', now()->addMinutes(10), static fn (): bool => Schema::hasTable('firewall_ip_scores'));
        } catch (\Throwable) {
            return $known = false;
        }
    }
}
