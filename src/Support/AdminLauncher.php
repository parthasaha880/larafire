<?php

namespace Larafire\Support;

use Illuminate\Http\Request;
use Larafire\Models\FirewallSetting;
use Symfony\Component\HttpFoundation\Response;

/**
 * A small "Firewall" button in the corner of the host app's own pages, with the LaraFire pages the
 * signed-in user may open. It makes the admin reachable in any Laravel app (Blade, Livewire,
 * Inertia/Vue/React) without editing the app's sidebar.
 *
 * It is added to full HTML pages only (never JSON, Inertia visits, downloads or redirects), only for
 * users with access, and never on LaraFire's own pages, which have their menu. The markup lives in a
 * shadow root, so the app's CSS cannot restyle it and it cannot restyle the app.
 */
final class AdminLauncher
{
    public const POSITIONS = ['bottom-right', 'bottom-left'];

    /** Settings → Admin shortcut, else FIREWALL_LAUNCHER (auto: on unless the app's menu lists Firewall). */
    public static function enabled(): bool
    {
        if (! LarafireModes::gui()) {
            return false; // CLI mode only: the admin pages are off
        }

        $saved = FirewallSetting::getValue('ui.launcher');

        if (is_array($saved) && array_key_exists('value', $saved)) {
            return (bool) $saved['value'];
        }

        return self::configDefault();
    }

    public static function configDefault(): bool
    {
        $configured = config('firewall.ui.launcher', 'auto');

        if (is_bool($configured)) {
            return $configured;
        }

        $flag = filter_var($configured, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $flag ?? ! self::hostMenuListsFirewall();
    }

    public static function position(): string
    {
        $saved = data_get(FirewallSetting::getValue('ui.launcher'), 'position');
        $position = is_string($saved) && $saved !== '' ? $saved : (string) config('firewall.ui.launcher_position', 'bottom-right');

        return in_array($position, self::POSITIONS, true) ? $position : 'bottom-right';
    }

    /**
     * Apps whose own sidebar already has Firewall: Foundation, the nwidart Modules/Firewall bridge
     * (included by sidebars that loop over modules) and the "Customized Menus" role layout.
     */
    public static function hostMenuListsFirewall(): bool
    {
        try {
            if (app(FoundationDetector::class)->present()) {
                return true;
            }

            if (class_exists(\Nwidart\Modules\Facades\Module::class)) {
                $module = \Nwidart\Modules\Facades\Module::find('Firewall');

                if ($module !== null && $module->isEnabled()) {
                    return true;
                }
            }

            if (StarterKitMenu::installed()) {
                return true;
            }

            return is_array(config('rolepermission.customized-menu'));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Called for every handled request (RequestHandled event).
     */
    public static function handle(Request $request, Response $response): void
    {
        try {
            if (! self::wantsLauncher($request, $response) || ! self::enabled()) {
                return;
            }

            $items = FirewallMenu::items($request->user());

            if ($items === []) {
                return;
            }

            $content = (string) $response->getContent();
            $at = strripos($content, '</body>');

            if ($at === false) {
                return;
            }

            $response->setContent(substr($content, 0, $at).self::html($items).substr($content, $at));

            if ($response->headers->has('Content-Length')) {
                $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
            }
        } catch (\Throwable) {
            // Never break the app's page over a shortcut button.
        }
    }

    private static function wantsLauncher(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->header('X-Inertia')
            || $request->header('X-Livewire') || $request->header('Purpose') === 'prefetch') {
            return false;
        }

        if ($response->getStatusCode() !== 200 || $response->isRedirection()
            || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            || $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return false;
        }

        $type = (string) $response->headers->get('Content-Type', '');

        if ($type !== '' && ! str_contains(strtolower($type), 'text/html')) {
            return false;
        }

        if ($request->routeIs('admin.firewall.*') || $request->user() === null) {
            return false;
        }

        $paths = array_filter(array_map('trim', explode(',', (string) config('firewall.ui.launcher_paths', ''))));

        return $paths === [] || $request->is(...$paths);
    }

    /**
     * @param  list<array{key: string, label: string, url: string, route: string, icon: string}>  $items
     */
    public static function html(array $items): string
    {
        $e = static fn (string $value): string => e($value);
        $nonce = self::nonce();
        $nonceAttr = $nonce !== null ? ' nonce="'.$e($nonce).'"' : '';
        $left = self::position() === 'bottom-left';
        $dir = larafire_dir();
        $title = larafire_t('Firewall');

        $links = '';
        foreach ($items as $item) {
            $links .= '<a href="'.$e($item['url']).'" part="link">'.self::icon($item['icon']).'<span>'.$e($item['label']).'</span></a>';
        }

        $side = $left ? 'left' : 'right';

        $css = <<<CSS
:host{all:initial;position:fixed;bottom:20px;{$side}:20px;z-index:2147483000;font:500 14px/1.4 ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#0f172a}
details{position:relative}
summary{list-style:none;display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;background:#0f172a;color:#fff;cursor:pointer;box-shadow:0 8px 24px rgba(15,23,42,.25);user-select:none}
summary::-webkit-details-marker{display:none}
summary:hover{background:#1e293b}
summary:focus-visible,a:focus-visible{outline:2px solid #f97316;outline-offset:2px}
summary svg{color:#fb923c}
svg{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
nav{position:absolute;bottom:calc(100% + 10px);{$side}:0;min-width:210px;max-width:min(280px,calc(100vw - 40px));padding:6px;border-radius:14px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 18px 40px rgba(15,23,42,.18)}
nav header{padding:8px 10px 6px;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#64748b}
a{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;color:#0f172a;text-decoration:none;white-space:nowrap}
a span{overflow:hidden;text-overflow:ellipsis}
a:hover{background:#f1f5f9}
a svg{color:#475569}
@media (prefers-color-scheme:dark){nav{background:#0f172a;border-color:#334155}a{color:#e2e8f0}a:hover{background:#1e293b}a svg{color:#94a3b8}nav header{color:#94a3b8}}
@media print{:host{display:none}}
CSS;

        $shield = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>';

        // Declarative shadow DOM; the script also attaches it where the page was swapped in by
        // JavaScript (Livewire wire:navigate, Turbo), and closes the menu on outside click / Esc.
        $script = <<<'JS'
(function(){if(window.customElements&&!customElements.get('larafire-launcher')){customElements.define('larafire-launcher',class extends HTMLElement{connectedCallback(){var t=this.querySelector('template');if(!this.shadowRoot&&t){this.attachShadow({mode:'open'}).appendChild(t.content.cloneNode(true));}if(t){t.remove();}}});}
if(window.__larafireLauncher){return;}window.__larafireLauncher=1;var close=function(ev){document.querySelectorAll('larafire-launcher').forEach(function(l){var d=l.shadowRoot&&l.shadowRoot.querySelector('details');if(d&&d.open&&(ev.type==='keydown'?ev.key==='Escape':ev.composedPath().indexOf(l)<0)){d.open=false;}});};document.addEventListener('click',close);document.addEventListener('keydown',close);})();
JS;

        return '<larafire-launcher data-larafire-launcher dir="'.$e($dir).'">'
            .'<template shadowrootmode="open"><style'.$nonceAttr.'>'.$css.'</style>'
            .'<details><summary aria-label="'.$e($title).'" title="'.$e($title).'">'.$shield.'<span>'.$e($title).'</span></summary>'
            .'<nav aria-label="'.$e($title).'"><header>'.$e($title).'</header>'.$links.'</nav></details></template>'
            .'</larafire-launcher><script'.$nonceAttr.'>'.$script.'</script>';
    }

    private static function nonce(): ?string
    {
        try {
            $nonce = class_exists(\Illuminate\Support\Facades\Vite::class) ? \Illuminate\Support\Facades\Vite::cspNonce() : null;

            return is_string($nonce) && $nonce !== '' ? $nonce : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function icon(string $name): string
    {
        $paths = match ($name) {
            'gauge' => '<path d="M4 16a8 8 0 1 1 16 0"/><path d="M12 16l4-5"/>',
            'shield-plus' => '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M12 9v6M9 12h6"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
            'history' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v4h4M12 8v4l3 2"/>',
            'list' => '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
            'chart' => '<path d="M3 20h18M7 16v-5M12 16V6M17 16v-8"/>',
            'gear' => '<circle cx="12" cy="12" r="3.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
            'book' => '<path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5z"/><path d="M5 19.5A1.5 1.5 0 0 0 6.5 21H19"/>',
            default => '<circle cx="12" cy="12" r="3"/>',
        };

        return '<svg viewBox="0 0 24 24" aria-hidden="true">'.$paths.'</svg>';
    }
}
