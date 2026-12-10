<?php

namespace Larafire\Database\Seeders;

use Illuminate\Database\Seeder;
use Larafire\Services\FirewallRuleService;

class FirewallDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FirewallDemoSeeder::class);

        app(FirewallRuleService::class)->generateDefaults();
    }
}
