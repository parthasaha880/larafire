<?php

namespace Larafire\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Larafire\Models\FirewallIp;

/**
 * @extends Factory<FirewallIp>
 */
class FirewallIpFactory extends Factory
{
    protected $model = FirewallIp::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement([FirewallIp::TYPE_BLACKLIST, FirewallIp::TYPE_WHITELIST]);

        return [
            'ip' => fake()->unique()->ipv4(),
            'type' => $type,
            'reason' => fake()->randomElement([
                'Brute-force login attempts',
                'SQLi scanner detected',
                'XSS payload in query string',
                'Known malicious host',
                'Office VPN gateway',
                'CI runner allowlist',
                'Auto-blocked by firewall',
                'Manual security review',
            ]),
            'blocked_until' => $type === FirewallIp::TYPE_BLACKLIST
                ? fake()->optional(0.6)->dateTimeBetween('now', '+7 days')
                : null,
            'is_manual' => fake()->boolean(70),
            'created_by' => null,
        ];
    }

    public function blacklist(): static
    {
        return $this->state(fn (): array => [
            'type' => FirewallIp::TYPE_BLACKLIST,
            'blocked_until' => fake()->optional(0.5)->dateTimeBetween('now', '+3 days'),
        ]);
    }

    public function whitelist(): static
    {
        return $this->state(fn (): array => [
            'type' => FirewallIp::TYPE_WHITELIST,
            'blocked_until' => null,
            'is_manual' => true,
            'reason' => fake()->randomElement([
                'Office VPN gateway',
                'CI runner allowlist',
                'Trusted partner IP',
                'Developer home IP',
            ]),
        ]);
    }
}
