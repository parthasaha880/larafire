{{--
    The app's own colours, radius and font on LaraFire's layout (Settings → Appearance).
    Tokens come from the app's resources/css/app.css (shadcn names), see Larafire\Support\HostTheme.
--}}
<style>
    {!! \Larafire\Support\HostTheme::css() !!}
    html.lf-themed {
        --lf-ink: var(--foreground);
        --lf-muted: var(--muted-foreground);
        --lf-panel: var(--card, var(--background));
        --lf-line: var(--border);
        --lf-accent: var(--primary);
        --lf-accent-soft: var(--accent, var(--muted));
        --lf-bg: var(--background);
        --lf-sidebar: var(--sidebar, var(--sidebar-background, var(--background)));
        --lf-sidebar-text: var(--sidebar-foreground, var(--foreground));
        --lf-sidebar-active: var(--sidebar-accent-foreground, var(--foreground));
        --lf-sidebar-hover: var(--sidebar-accent, var(--muted));
        --lf-sidebar-line: var(--sidebar-border, var(--border));
        --lf-radius: var(--radius, .5rem);
        --bs-body-bg: var(--background);
        --bs-body-color: var(--foreground);
        --bs-emphasis-color: var(--foreground);
        --bs-secondary-color: var(--muted-foreground);
        --bs-tertiary-bg: var(--muted);
        --bs-secondary-bg: var(--muted);
        --bs-border-color: var(--border);
        --bs-border-color-translucent: var(--border);
        --bs-border-radius: var(--lf-radius);
        --bs-border-radius-lg: calc(var(--lf-radius) + 4px);
        --bs-border-radius-sm: calc(var(--lf-radius) - 2px);
        --bs-link-color: var(--foreground);
        --bs-link-hover-color: var(--foreground);
        --bs-link-color-rgb: currentColor;
        --bs-heading-color: var(--foreground);
        --bs-focus-ring-color: color-mix(in srgb, var(--ring, var(--primary)) 25%, transparent);
    }
    html.lf-themed body {
        font-family: var(--lf-font, 'Instrument Sans', system-ui, sans-serif);
        background: var(--lf-sidebar);
        color: var(--foreground);
        -webkit-font-smoothing: antialiased;
    }

    /* Inset layout, like the starter kits: the page is a rounded panel beside the sidebar. */
    html.lf-themed .lf-shell { min-height: 100vh; }
    html.lf-themed .lf-sidebar {
        background: var(--lf-sidebar);
        color: var(--lf-sidebar-text);
        border-right: 0;
        display: flex; flex-direction: column;
        padding: .75rem .5rem;
        position: sticky; top: 0; height: 100vh; overflow-y: auto;
    }
    html.lf-themed .lf-brand { color: var(--lf-sidebar-text); border-bottom: 0; padding: .5rem .5rem 1rem; margin-bottom: .25rem; }
    html.lf-themed .lf-brand-mark {
        background: var(--primary);
        color: var(--primary-foreground);
        box-shadow: none; border-radius: calc(var(--lf-radius) + 2px);
        width: 2rem; height: 2rem; font-size: 1.05rem;
    }
    html.lf-themed .lf-brand-title { font-weight: 600; letter-spacing: 0; }
    html.lf-themed .lf-brand-sub { color: var(--lf-muted); }
    html.lf-themed .lf-nav .nav-section { color: var(--lf-muted); text-transform: none; letter-spacing: 0; font-size: .75rem; font-weight: 500; padding: .5rem .5rem .35rem; }
    html.lf-themed .lf-nav a {
        color: var(--lf-sidebar-text); border-radius: var(--lf-radius);
        padding: .45rem .5rem; margin-bottom: .1rem; font-size: .875rem; font-weight: 400;
    }
    html.lf-themed .lf-nav a:hover { background: var(--lf-sidebar-hover); color: var(--lf-sidebar-active); }
    html.lf-themed .lf-nav a.active { background: var(--lf-sidebar-hover); color: var(--lf-sidebar-active); box-shadow: none; font-weight: 500; }
    html.lf-themed .lf-nav a i { font-size: 1rem; opacity: 1; }
    html.lf-themed .lf-nav .nav-section:not(:first-child) { margin-top: .75rem; }
    html.lf-themed .lf-nav .lf-nav-badge { background: color-mix(in srgb, var(--destructive, #dc2626) 12%, transparent); color: var(--destructive, #dc2626); }
    html.lf-themed .lf-sidebar-footer { margin-top: auto; padding-top: .75rem; }
    html.lf-themed .lf-back {
        display: flex; align-items: center; gap: .5rem; padding: .45rem .5rem; border-radius: var(--lf-radius);
        color: var(--lf-sidebar-text); text-decoration: none; font-size: .875rem;
    }
    html.lf-themed .lf-back:hover { background: var(--lf-sidebar-hover); color: var(--lf-sidebar-active); }
    html.lf-themed .lf-main {
        background: var(--background);
        margin: .5rem .5rem .5rem 0;
        border-radius: calc(var(--lf-radius) + 4px);
        box-shadow: 0 1px 2px rgba(0, 0, 0, .06);
        min-height: calc(100vh - 1rem);
        overflow: hidden;
    }
    html.lf-themed[dir="rtl"] .lf-main { margin: .5rem 0 .5rem .5rem; }
    html.lf-themed .lf-topbar { border-bottom: 1px solid var(--border); padding: .9rem 1.5rem; margin-bottom: 1.25rem; }
    html.lf-themed .lf-breadcrumbs { color: var(--lf-muted); }
    html.lf-themed .lf-breadcrumbs a { color: var(--foreground); }
    @media (max-width: 991.98px) {
        html.lf-themed .lf-main, html.lf-themed[dir="rtl"] .lf-main { margin: 0 .5rem .5rem; }
        html.lf-themed .lf-sidebar { position: static; height: auto; }
        html.lf-themed .lf-sidebar-footer { margin-top: 0; width: 100%; }
    }

    /* Bootstrap pieces in the app's colours. */
    html.lf-themed .card { --bs-card-bg: var(--card, var(--background)); --bs-card-color: var(--card-foreground, var(--foreground)); --bs-card-border-color: var(--border); --bs-card-cap-bg: transparent; --bs-card-border-radius: calc(var(--lf-radius) + 4px); }
    html.lf-themed .btn-primary, html.lf-themed .btn-dark {
        --bs-btn-bg: var(--primary); --bs-btn-border-color: var(--primary); --bs-btn-color: var(--primary-foreground);
        --bs-btn-hover-bg: color-mix(in srgb, var(--primary) 88%, var(--background)); --bs-btn-hover-border-color: var(--bs-btn-hover-bg); --bs-btn-hover-color: var(--primary-foreground);
        --bs-btn-active-bg: var(--bs-btn-hover-bg); --bs-btn-active-border-color: var(--bs-btn-hover-bg); --bs-btn-active-color: var(--primary-foreground);
        --bs-btn-disabled-bg: var(--primary); --bs-btn-disabled-border-color: var(--primary); --bs-btn-disabled-color: var(--primary-foreground);
    }
    html.lf-themed .btn-light, html.lf-themed .btn-outline-secondary, html.lf-themed .btn-outline-primary {
        --bs-btn-bg: var(--background); --bs-btn-color: var(--foreground); --bs-btn-border-color: var(--border);
        --bs-btn-hover-bg: var(--accent, var(--muted)); --bs-btn-hover-color: var(--accent-foreground, var(--foreground)); --bs-btn-hover-border-color: var(--border);
        --bs-btn-active-bg: var(--accent, var(--muted)); --bs-btn-active-color: var(--foreground); --bs-btn-active-border-color: var(--border);
    }
    html.lf-themed .btn { --bs-btn-border-radius: var(--lf-radius); --bs-btn-font-weight: 500; }
    html.lf-themed .form-control, html.lf-themed .form-select {
        background-color: var(--background); color: var(--foreground); border-color: var(--input, var(--border)); border-radius: var(--lf-radius);
    }
    html.lf-themed .form-control:focus, html.lf-themed .form-select:focus, html.lf-themed .form-check-input:focus {
        border-color: var(--ring, var(--primary)); box-shadow: 0 0 0 3px color-mix(in srgb, var(--ring, var(--primary)) 20%, transparent);
    }
    html.lf-themed .form-check-input:checked { background-color: var(--primary); border-color: var(--primary); }
    html.lf-themed .table { --bs-table-bg: transparent; --bs-table-color: var(--foreground); --bs-table-border-color: var(--border); --bs-table-striped-bg: var(--muted); --bs-table-hover-bg: var(--muted); }
    html.lf-themed .larafire-channel-table thead th { background: var(--muted); color: var(--foreground); }
    html.lf-themed .larafire-channel-table thead th + th { border-inline-start-color: var(--border); }
    /* Dark mode: LaraFire's own dark rules read these names (as on Limitless hosts). */
    html.lf-themed.dark { --body-color: var(--foreground); --gray-200: var(--card, var(--background)); }
    html.lf-themed.dark .larafire-dashboard h5.text-sky-900 { color: var(--foreground) !important; }
    html.lf-themed.dark .larafire-overview-logo, html.lf-themed.dark .larafire-brand-logo,
    html.lf-themed.dark .lf-manual-logo, html.lf-themed.dark .lf-report-logo {
        box-sizing: content-box; background: #fff; border-radius: var(--lf-radius); padding: 2px 8px;
    }
    html.lf-themed .text-muted { color: var(--muted-foreground) !important; }
    html.lf-themed .dropdown-menu, html.lf-themed .modal-content { --bs-dropdown-bg: var(--popover, var(--background)); --bs-modal-bg: var(--popover, var(--background)); --bs-dropdown-link-hover-bg: var(--accent, var(--muted)); --bs-dropdown-border-color: var(--border); border-color: var(--border); }
    html.lf-themed .page-link { --bs-pagination-color: var(--foreground); --bs-pagination-active-bg: var(--primary); --bs-pagination-active-border-color: var(--primary); --bs-pagination-active-color: var(--primary-foreground); }
</style>
