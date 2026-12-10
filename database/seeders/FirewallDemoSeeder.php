<?php

namespace Larafire\Database\Seeders;

use Illuminate\Database\Seeder;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;

class FirewallDemoSeeder extends Seeder
{
    public function run(): void
    {
        $userId = larafire_user_model()::query()->value('id');
        $baseUrl = rtrim((string) config('app.url', url('/')), '/');

        FirewallIp::factory()
            ->whitelist()
            ->count(5)
            ->create(['created_by' => $userId]);

        FirewallIp::factory()
            ->blacklist()
            ->count(12)
            ->create(['created_by' => $userId]);

        // A few fixed, recognizable entries for demos.
        FirewallIp::query()->updateOrCreate(
            ['ip' => '203.0.113.10', 'type' => FirewallIp::TYPE_BLACKLIST],
            [
                'reason' => 'Demo: persistent SQLi scanner',
                'blocked_until' => now()->addDays(2),
                'is_manual' => true,
                'created_by' => $userId,
            ],
        );

        FirewallIp::query()->updateOrCreate(
            ['ip' => '198.51.100.25', 'type' => FirewallIp::TYPE_WHITELIST],
            [
                'reason' => 'Demo: trusted office network',
                'blocked_until' => null,
                'is_manual' => true,
                'created_by' => $userId,
            ],
        );

        FirewallLog::factory()
            ->count(40)
            ->create();

        FirewallLog::factory()->count(8)->create([
            'middleware' => 'sqli',
            'level' => 'high',
            'ip' => '203.0.113.10',
            'url' => $baseUrl.'/search?id=1+UNION+SELECT+null--',
            'method' => 'GET',
            'response_code' => 403,
        ]);

        FirewallLog::factory()->count(5)->create([
            'middleware' => 'xss',
            'level' => 'medium',
            'url' => $baseUrl.'/comment',
            'method' => 'POST',
            'request' => ['body' => '<script>alert("xss")</script>'],
        ]);

        FirewallLog::factory()->count(5)->create([
            'middleware' => 'login',
            'level' => 'medium',
            'url' => $baseUrl.'/login',
            'method' => 'POST',
            'request' => ['email' => 'attacker@example.com'],
        ]);
    }
}
