<?php

namespace Larafire\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An IP was put on the block list automatically: by a check's auto-block, a custom rule with the
 * Temporary ban action, or the risk score. Manual blocks in the admin do not fire it.
 */
class IpBanned
{
    use Dispatchable;

    public function __construct(
        public string $ip,
        public string $reason,
        public ?\DateTimeInterface $until,
        public string $source,
    ) {}
}
