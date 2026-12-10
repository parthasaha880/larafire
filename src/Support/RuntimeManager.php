<?php

namespace Larafire\Support;

use Larafire\Enums\RuntimeFlavor;

final class RuntimeManager
{
    public function __construct(private readonly RuntimeDetector $detector) {}

    public function flavor(): RuntimeFlavor
    {
        return RuntimeFlavor::tryFrom((string) config('firewall.runtime.flavor', 'auto'))
            ?? RuntimeFlavor::Auto;
    }

    public function engine(): RuntimeFlavor
    {
        $configured = RuntimeFlavor::tryFrom((string) config('firewall.runtime.engine', ''));

        if ($configured !== null && $configured !== RuntimeFlavor::Auto) {
            if ($configured === RuntimeFlavor::Laravel) {
                return RuntimeFlavor::Laravel;
            }

            if ($this->detector->binaryExists($configured->value)) {
                return $configured;
            }

            if (config('firewall.runtime.fallback_to_laravel', true)) {
                return RuntimeFlavor::Laravel;
            }

            return $configured;
        }

        return $this->detector->resolve($this->flavor());
    }

    public function usesNativeEngine(): bool
    {
        return in_array($this->engine(), [RuntimeFlavor::Go, RuntimeFlavor::Rust], true);
    }

    public function binaryPath(): ?string
    {
        $engine = $this->engine();

        if ($engine === RuntimeFlavor::Laravel) {
            return null;
        }

        return $this->detector->binaryPath($engine->value);
    }
}
