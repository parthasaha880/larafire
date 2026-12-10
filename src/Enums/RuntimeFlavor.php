<?php

namespace Larafire\Enums;

enum RuntimeFlavor: string
{
    case Auto = 'auto';
    case Laravel = 'laravel';
    case Go = 'go';
    case Rust = 'rust';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Auto detect (default)',
            self::Laravel => 'Laravel',
            self::Go => 'Laravel with GO',
            self::Rust => 'Laravel with RUST',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Auto => 'Pick Go or Rust when a binary is present; otherwise pure Laravel PHP.',
            self::Laravel => 'Pure PHP WAF middleware (no native sidecar).',
            self::Go => 'Laravel admin UI + Go WAF engine sidecar.',
            self::Rust => 'Laravel admin UI + Rust WAF engine sidecar.',
        };
    }

    /**
     * Effective engine after resolving auto.
     */
    public function engine(): self
    {
        return $this === self::Auto ? self::Laravel : $this;
    }
}
