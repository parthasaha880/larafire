<?php

namespace Larafire\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Larafire\Models\FirewallRule;

/**
 * @extends Factory<FirewallRule>
 */
class FirewallRuleFactory extends Factory
{
    protected $model = FirewallRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group' => fake()->randomElement(['xss', 'sqli', 'lfi', 'php', 'url', 'bot']),
            'name' => fake()->sentence(3),
            'action' => FirewallRule::ACTION_BLOCK,
            'match_type' => FirewallRule::MATCH_REGEX,
            'pattern' => '#example'.fake()->numerify('###').'#i',
            'is_enabled' => true,
            'is_default' => false,
            'sort_order' => 0,
            'created_by' => null,
        ];
    }
}
