<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Bot extends AbstractFirewallMiddleware
{
    protected string $middleware = 'bot';

    protected function attackDetected(Request $request): bool
    {
        $ua = (string) $request->userAgent();
        if ($ua === '') {
            return false;
        }

        $config = $this->config->middleware($this->middleware);
        $crawlers = (array) ($config['crawlers'] ?? []);
        $block = (array) ($crawlers['block'] ?? []);
        $allow = (array) ($crawlers['allow'] ?? []);

        foreach ($block as $bot) {
            if ($bot !== '' && stripos($ua, (string) $bot) !== false) {
                return true;
            }
        }

        $looksLikeBot = (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests|scrapy/i', $ua);
        if (! $looksLikeBot) {
            return false;
        }

        if ($allow === []) {
            return false;
        }

        foreach ($allow as $bot) {
            if ($bot !== '' && stripos($ua, (string) $bot) !== false) {
                return false;
            }
        }

        return true;
    }
}
