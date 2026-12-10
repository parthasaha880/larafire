<?php

namespace Larafire\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Larafire\Models\FirewallLog;

class AttackDetected
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public FirewallLog $log) {}
}
