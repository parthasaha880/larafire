<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ larafire_t('Checking your browser') }} · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .card { width: min(440px, calc(100% - 32px)); background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 10px 40px rgba(15, 23, 42, .08); text-align: center; }
        h1 { font-size: 1.25rem; margin: 16px 0 8px; }
        p { color: #475569; font-size: .95rem; line-height: 1.5; margin: 0 0 16px; }
        .spinner { width: 44px; height: 44px; margin: 0 auto; border-radius: 50%; border: 4px solid #e2e8f0; border-top-color: #0ea5e9; animation: spin 1s linear infinite; }
        .shield { width: 48px; height: 48px; margin: 0 auto; color: #0ea5e9; }
        .bar { height: 6px; background: #e2e8f0; border-radius: 3px; overflow: hidden; margin: 16px 0 0; }
        .bar span { display: block; height: 100%; width: 0; background: #0ea5e9; transition: width .2s; }
        .error { color: #b91c1c; background: #fef2f2; border-radius: 8px; padding: 8px 12px; font-size: .9rem; margin-bottom: 16px; }
        button { margin-top: 12px; border: 0; border-radius: 8px; background: #0ea5e9; color: #fff; padding: 10px 20px; font-size: .95rem; cursor: pointer; }
        small { display: block; margin-top: 20px; color: #94a3b8; font-size: .78rem; }
        .captcha { display: flex; justify-content: center; margin: 8px 0; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #e2e8f0; }
            .card { background: #1e293b; box-shadow: none; }
            p { color: #94a3b8; }
            .bar, .spinner { border-color: #334155; background: #334155; }
        }
    </style>
    @if ($captcha)
        <script src="{{ $captcha['script'] }}" async defer></script>
    @endif
</head>
<body>
<main class="card">
    @if ($captcha)
        <svg class="shield" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
    @else
        <div class="spinner" aria-hidden="true"></div>
    @endif

    <h1>{{ larafire_t('Checking your browser') }}</h1>

    @if ($failed)
        <div class="error">{{ larafire_t('The check did not pass. Please try again.') }}</div>
    @endif

    <form method="POST" action="{{ $action }}" id="larafire-check">
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="nonce" value="">
        <input type="hidden" name="webdriver" value="0">
        <input type="hidden" name="return" value="{{ request()->getRequestUri() }}">

        @if ($captcha)
            <p>{{ larafire_t('Please confirm you are not a robot to continue to :app.', ['app' => config('app.name')]) }}</p>
            <div class="captcha"><div class="{{ $captcha['class'] }}" data-sitekey="{{ $siteKey }}" data-callback="larafireCaptchaDone"></div></div>
            <noscript><p>{{ larafire_t('Please turn on JavaScript to continue.') }}</p></noscript>
        @else
            <p>{{ larafire_t('This takes a moment and happens only once. You will continue to :app automatically.', ['app' => config('app.name')]) }}</p>
            <div class="bar"><span id="larafire-progress"></span></div>
            <noscript><p>{{ larafire_t('Please turn on JavaScript to continue.') }}</p></noscript>
        @endif
    </form>

    <small>{{ larafire_t('Protected by LaraFire') }}</small>
</main>

<script>
(function () {
    var form = document.getElementById('larafire-check');
    form.webdriver.value = navigator.webdriver ? '1' : '0';

    window.larafireCaptchaDone = function () { form.submit(); };

    @if (! $captcha)
    var token = form.token.value;
    var prefix = '{{ str_repeat('0', $difficulty) }}';
    var bar = document.getElementById('larafire-progress');
    var expected = Math.pow(16, prefix.length);

    // SubtleCrypto exists only on HTTPS pages and localhost; plain HTTP uses this small SHA-256.
    function sha256Plain(ascii) {
        function rightRotate(value, amount) { return (value >>> amount) | (value << (32 - amount)); }
        var maxWord = Math.pow(2, 32), result = '', words = [], asciiBitLength = ascii.length * 8;
        var hash = sha256Plain.h = sha256Plain.h || [], k = sha256Plain.k = sha256Plain.k || [], primeCounter = k.length;
        var isComposite = {};
        for (var candidate = 2; primeCounter < 64; candidate++) {
            if (! isComposite[candidate]) {
                for (var i = 0; i < 313; i += candidate) { isComposite[i] = candidate; }
                hash[primeCounter] = (Math.pow(candidate, .5) * maxWord) | 0;
                k[primeCounter++] = (Math.pow(candidate, 1 / 3) * maxWord) | 0;
            }
        }
        ascii += '\x80';
        while (ascii.length % 64 - 56) { ascii += '\x00'; }
        for (i = 0; i < ascii.length; i++) { words[i >> 2] |= ascii.charCodeAt(i) << ((3 - i) % 4) * 8; }
        words[words.length] = ((asciiBitLength / maxWord) | 0);
        words[words.length] = (asciiBitLength);
        hash = hash.slice(0, 8);
        for (var j = 0; j < words.length;) {
            var w = words.slice(j, j += 16), oldHash = hash;
            for (i = 0; i < 64; i++) {
                var w15 = w[i - 15], w2 = w[i - 2], a = hash[0], e = hash[4];
                var temp1 = hash[7] + (rightRotate(e, 6) ^ rightRotate(e, 11) ^ rightRotate(e, 25)) + ((e & hash[5]) ^ ((~e) & hash[6])) + k[i]
                    + (w[i] = (i < 16) ? w[i] : (w[i - 16] + (rightRotate(w15, 7) ^ rightRotate(w15, 18) ^ (w15 >>> 3)) + w[i - 7] + (rightRotate(w2, 17) ^ rightRotate(w2, 19) ^ (w2 >>> 10))) | 0);
                var temp2 = (rightRotate(a, 2) ^ rightRotate(a, 13) ^ rightRotate(a, 22)) + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));
                hash = [(temp1 + temp2) | 0].concat(hash);
                hash[4] = (hash[4] + temp1) | 0;
            }
            for (i = 0; i < 8; i++) { hash[i] = (hash[i] + oldHash[i]) | 0; }
        }
        for (i = 0; i < 8; i++) {
            for (j = 3; j + 1; j--) { var b = (hash[i] >> (j * 8)) & 255; result += ((b < 16) ? 0 : '') + b.toString(16); }
        }
        return result;
    }

    async function sha256(text) {
        if (window.crypto && crypto.subtle) {
            var digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
            return Array.from(new Uint8Array(digest)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        }
        return sha256Plain(text);
    }

    async function solve() {
        for (var nonce = 0; ; nonce++) {
            var candidate = nonce.toString(36);
            if ((await sha256(token + candidate)).startsWith(prefix)) {
                form.nonce.value = candidate;
                bar.style.width = '100%';
                form.submit();
                return;
            }
            if (nonce % 500 === 0) {
                bar.style.width = Math.min(95, (nonce / expected) * 100) + '%';
                await new Promise(function (resolve) { setTimeout(resolve, 0); });
            }
        }
    }

    setTimeout(solve, 400);
    @endif
})();
</script>
</body>
</html>
