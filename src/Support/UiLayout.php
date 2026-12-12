<?php

namespace Larafire\Support;

/**
 * Resolves which admin chrome Firewall pages should use.
 *
 * auto        — Foundation / host layout when present, else package standalone
 * standalone  — Larafire's self-contained Blade shell
 * foundation  — force <x-module-layout>
 * {view}      — any Blade view that @yields content (and optionally breadcrumb)
 */
final class UiLayout
{
    public const MODE_AUTO = 'auto';

    public const MODE_STANDALONE = 'standalone';

    public const MODE_FOUNDATION = 'foundation';

    /** The host app's own <x-app-layout> (its CSS, sidebar and navbar). */
    public const MODE_HOST = 'host';

    private ?string $resolvedHostSlot = null;

    public function configured(): string
    {
        $value = strtolower(trim((string) config('firewall.ui.layout', self::MODE_AUTO)));

        return $value !== '' ? $value : self::MODE_AUTO;
    }

    /**
     * Resolved driver: standalone | foundation | view
     */
    public function driver(): string
    {
        $configured = $this->configured();

        if ($configured === self::MODE_STANDALONE) {
            return self::MODE_STANDALONE;
        }

        if ($configured === self::MODE_HOST) {
            return $this->hostComponent() !== null ? self::MODE_HOST : self::MODE_STANDALONE;
        }

        if ($configured === self::MODE_FOUNDATION) {
            return $this->moduleLayoutAvailable() ? self::MODE_FOUNDATION : self::MODE_STANDALONE;
        }

        if ($configured !== self::MODE_AUTO) {
            return 'view';
        }

        if ($this->shouldPreferHostChrome()) {
            return self::MODE_FOUNDATION;
        }

        $hostView = $this->hostView();

        if ($hostView !== null) {
            return 'view';
        }

        return self::MODE_STANDALONE;
    }

    public function usesHostChrome(): bool
    {
        return $this->driver() !== self::MODE_STANDALONE;
    }

    /**
     * When true, Larafire must not register unprefixed Blade components
     * so the host theme (Foundation) owns x-page-header, x-form-section, etc.
     */
    public function deferComponentsToHost(): bool
    {
        $own = config('firewall.ui.own_components');

        if ($own === true || $own === 'package') {
            return false;
        }

        if ($own === false || $own === 'host') {
            return true;
        }

        // Host layout mode: keep LaraFire's components as a fallback. The host's own
        // resources/views/components (same names) still win wherever they exist.
        if ($this->driver() === self::MODE_HOST) {
            return false;
        }

        return $this->usesHostChrome();
    }

    /**
     * Layout body view included from firewall::layouts.master.
     */
    public function bodyView(): string
    {
        return match ($this->driver()) {
            self::MODE_FOUNDATION => 'firewall::layouts.foundation',
            self::MODE_HOST => 'firewall::layouts.host',
            'view' => (string) $this->hostView(),
            default => 'firewall::layouts.standalone',
        };
    }

    public function hostView(): ?string
    {
        $configured = $this->configured();

        if (! in_array($configured, [self::MODE_AUTO, self::MODE_STANDALONE, self::MODE_FOUNDATION, self::MODE_HOST], true)) {
            return $configured;
        }

        $explicit = trim((string) config('firewall.ui.host_view', ''));

        return $explicit !== '' ? $explicit : null;
    }

    public function hostComponent(): ?string
    {
        return app(HostThemeDetector::class)->layoutComponent();
    }

    /**
     * Named slot of the host layout that prints breadcrumbs (null = none).
     */
    public function hostSlot(): ?string
    {
        $configured = strtolower(trim((string) config('firewall.ui.host_slot', 'auto')));

        if ($configured === 'none' || $configured === 'false') {
            return null;
        }

        if ($configured !== '' && $configured !== 'auto') {
            return $configured;
        }

        if ($this->resolvedHostSlot === null) {
            $component = $this->hostComponent();
            $this->resolvedHostSlot = ($component ? app(HostThemeDetector::class)->breadcrumbSlot($component) : null) ?? '';
        }

        return $this->resolvedHostSlot !== '' ? $this->resolvedHostSlot : null;
    }

    public function moduleRoute(): string
    {
        return (string) config('firewall.ui.module_route', 'admin.firewall.dashboard');
    }

    public function moduleLabel(): string
    {
        $label = config('firewall.ui.module_label');

        if (is_string($label) && $label !== '') {
            return $label;
        }

        return (string) __('firewall::menu.firewall');
    }

    public function moduleLayoutAvailable(): bool
    {
        return class_exists(\Mrj\Foundation\View\Components\ModuleLayout::class)
            || $this->foundationPresent();
    }

    public function shouldPreferHostChrome(): bool
    {
        if ($this->moduleLayoutAvailable()) {
            return true;
        }

        return $this->foundationPresent();
    }

    public function foundationPresent(): bool
    {
        return app(FoundationDetector::class)->present();
    }

    /**
     * Horizontal action row that works on Bootstrap (`d-flex`) and Tailwind (`flex`).
     */
    public function actionsClass(): string
    {
        return 'larafire-actions d-inline-flex inline-flex flex-row flex-wrap align-items-center items-center gap-2';
    }

    /**
     * Dual utility classes so both CSS-grid hosts (Foundation/Tailwind)
     * and Bootstrap hosts layout correctly without branching in every view.
     */
    public function gridClass(string $gap = '4'): string
    {
        // Bootstrap hosts/shell: Bootstrap's own .gap-N utility would add gaps on top of the
        // row gutters (4 × col-md-3 + gaps > 100%) and wrap the last column — gutters only.
        if (! $this->usesCssGridUtilities()) {
            return 'larafire-grid row g-3';
        }

        return "larafire-grid grid grid-cols-12 gap-{$gap} row g-3";
    }

    /**
     * Foundation/Tailwind hosts lay pages out with CSS-grid utilities; Bootstrap ones with rows.
     */
    public function usesCssGridUtilities(): bool
    {
        return $this->driver() === self::MODE_FOUNDATION;
    }

    /**
     * Dual column classes for any host.
     *
     * Mobile is always full width; `$md` is the desktop span (1–12).
     * `$span` is kept for call-site readability and equals `$md` when omitted.
     */
    public function colClass(int $span = 12, ?int $md = null): string
    {
        $md = max(1, min(12, $md ?? $span));

        if (! $this->usesCssGridUtilities()) {
            return $md >= 12 ? 'larafire-col col-12' : "larafire-col col-12 col-md-{$md}";
        }

        if ($md >= 12) {
            return 'larafire-col col-span-12 col-12';
        }

        // CSS-grid/Tailwind + Bootstrap together → whichever the host ships wins.
        return "larafire-col col-span-12 md:col-span-{$md} col-12 col-md-{$md}";
    }

    /**
     * Normalize Phosphor icon classes for every host.
     *
     * Foundation / Phosphor 2 require BOTH the weight class and the glyph:
     *   "ph ph-plus"  ✅    "ph-plus"  ❌ (blank icon)
     */
    public function icon(?string $icon): string
    {
        $icon = trim((string) $icon);

        if ($icon === '') {
            return 'ph ph-circle';
        }

        // Already normalized ("ph ph-plus", "ph-bold ph-plus", …).
        if (preg_match('/\bph(?:-(?:bold|fill|light|thin|duotone))?\b/', $icon)
            && preg_match('/\bph-[a-z0-9-]+\b/', $icon)) {
            // Ensure the regular weight class "ph" is present when only "ph-name" + extras.
            if (! preg_match('/(?:^|\s)ph(?:\s|$)/', $icon)
                && ! preg_match('/\bph-(?:bold|fill|light|thin|duotone)\b/', $icon)) {
                return 'ph '.$icon;
            }

            return preg_replace('/\s+/', ' ', $icon) ?? $icon;
        }

        // Bare glyph: "ph-plus" or "plus"
        if (str_starts_with($icon, 'ph-')) {
            return 'ph '.$icon;
        }

        return 'ph ph-'.$icon;
    }
}
