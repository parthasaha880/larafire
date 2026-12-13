<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ larafire_t('Sign-in required · LaraFire') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f1f5f9; color: #0f172a;
               font: 15px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .box { max-width: 560px; margin: 1.5rem; padding: 2rem; background: #fff; border-radius: 12px;
               box-shadow: 0 1px 3px rgba(15, 23, 42, .08), 0 8px 24px rgba(15, 23, 42, .06); }
        img { height: 40px; width: auto; display: block; margin-bottom: 1.25rem; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { margin: 0 0 1rem; color: #475569; }
        code { background: #f1f5f9; padding: .1rem .35rem; border-radius: 4px; font-size: .85em; color: #0f172a; }
        ol { margin: 0; padding-left: 1.25rem; color: #475569; }
        li { margin-bottom: .4rem; }
    </style>
</head>
<body>
    <div class="box">
        @if ($logo = larafire_logo_src())
            <img src="{{ $logo }}" alt="{{ larafire_t('LaraFire') }}" width="200" height="66">
        @endif
        <h1>{{ larafire_t('Sign in to open the firewall admin') }}</h1>
        <p>{!! larafire_t('The LaraFire admin is only for signed-in users, but this app has no login page yet (no route named <code>login</code>). Your site is still protected; only this admin screen is waiting for a sign-in page.') !!}</p>
        <ol>
            <li>{!! larafire_t('Add a login page, for example a Laravel starter kit or <code>laravel/fortify</code>, with a route named <code>login</code>.') !!}</li>
            <li>{!! larafire_t('Limit who can manage the firewall: :setting in :file.', ['setting' => '<code>FIREWALL_ADMINS=you@example.com</code>', 'file' => '<code>.env</code>']) !!}</li>
            <li>{!! larafire_t('Sign in, then open :path again.', ['path' => '<code>'.e('/'.request()->path()).'</code>']) !!}</li>
        </ol>
    </div>
</body>
</html>
