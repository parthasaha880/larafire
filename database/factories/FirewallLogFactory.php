<?php

namespace Larafire\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Larafire\Models\FirewallLog;

/**
 * @extends Factory<FirewallLog>
 */
class FirewallLogFactory extends Factory
{
    protected $model = FirewallLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $middleware = fake()->randomElement([
            'ip', 'agent', 'bot', 'lfi', 'php', 'referrer', 'rfi',
            'session', 'sqli', 'swear', 'url', 'xss', 'login',
        ]);

        $method = fake()->randomElement(['GET', 'POST', 'PUT', 'DELETE']);
        $path = fake()->randomElement([
            '/login',
            '/api/users',
            '/admin/settings',
            '/wp-admin/install.php',
            '/.env',
            '/search?q='.urlencode('<script>alert(1)</script>'),
            '/products?id=1+OR+1=1',
            '/download?file=../../etc/passwd',
            '/register',
            '/api/v1/auth/token',
        ]);

        return [
            'ip' => fake()->ipv4(),
            'level' => fake()->randomElement(['low', 'medium', 'high']),
            'middleware' => $middleware,
            'channel' => fake()->randomElement(['web', 'mobile', 'api']),
            'user_id' => null,
            'url' => rtrim((string) config('app.url', 'http://localhost'), '/').$path,
            'method' => $method,
            'user_agent' => fake()->userAgent(),
            'request' => [
                'q' => fake()->optional()->word(),
                'id' => fake()->optional()->numerify('##'),
            ],
            'headers' => [
                'accept' => 'text/html,application/xhtml+xml',
                'user-agent' => fake()->userAgent(),
                'referer' => fake()->optional()->url(),
            ],
            'response_code' => 403,
            'created_at' => fake()->dateTimeBetween('-14 days', 'now'),
            'updated_at' => now(),
        ];
    }
}
