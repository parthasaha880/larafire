<?php

namespace Larafire\Database\Seeders;

use Illuminate\Database\Seeder;
use Larafire\Support\FakeData;

class FirewallDemoSeeder extends Seeder
{
    public function run(): void
    {
        $result = app(FakeData::class)->load();

        if (isset($this->command)) {
            $this->command->getOutput()->writeln(sprintf(
                '  <info>Larafire fake data:</info> %d IPs, %d logs',
                $result['ips'],
                $result['logs'],
            ));
        }
    }
}
