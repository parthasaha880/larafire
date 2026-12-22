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

        $config = $this->ruleConfig();

        // A search engine's name is checked against its reverse DNS: fake crawlers are blocked,
        // real ones are marked so the automation rule and the browser check let them through.
        if (($config['verify_crawlers'] ?? true) && \Larafire\Services\CrawlerVerifier::claimed($ua) !== null) {
            $real = app(\Larafire\Services\CrawlerVerifier::class)->verify($request->ip(), $ua);

            if ($real === true) {
                $request->attributes->set('larafire.verified_crawler', true);

                return false;
            }

            if ($real === false && ! app()->environment('local')) {
                $request->attributes->set('larafire.fake_bot', true);
                $this->detail($request, 'Fake crawler: '.\Larafire\Services\CrawlerVerifier::claimed($ua).' from an IP that is not the search engine\'s');

                return true;
            }
        }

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
