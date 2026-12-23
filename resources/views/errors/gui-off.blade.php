<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ larafire_t('Web interface is off · LaraFire') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f1f5f9; color: #0f172a;
               font: 15px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .box { max-width: 560px; margin: 1.5rem; padding: 2rem; background: #fff; border-radius: 12px;
               box-shadow: 0 1px 3px rgba(15, 23, 42, .08), 0 8px 24px rgba(15, 23, 42, .06); }
        img { height: 40px; width: auto; display: block; margin-bottom: 1.25rem; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { margin: 0 0 1rem; color: #475569; }
        pre { margin: 0 0 1rem; padding: .75rem 1rem; background: #0f172a; color: #e2e8f0; border-radius: 8px; font-size: .85rem; overflow-x: auto; }
        .ok { display: inline-block; padding: .15rem .6rem; border-radius: 999px; background: #dcfce7; color: #166534; font-size: .8rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="box">
        @if ($logo = larafire_logo_src())
            <img src="{{ $logo }}" alt="{{ larafire_t('LaraFire') }}" width="200" height="66">
        @endif
        <h1>{{ larafire_t('The LaraFire web interface is turned off') }}</h1>
        <p>{{ larafire_t('This app manages LaraFire from the terminal (CLI mode). The firewall still protects the site; only these admin pages are off.') }}</p>
        <p>{{ larafire_t('To turn the web interface back on, run on the server:') }}</p>
        <pre>php artisan larafire:mode gui --enable</pre>
        <span class="ok">{{ larafire_t('Protection is still on') }}</span>
    </div>
</body>
</html>
