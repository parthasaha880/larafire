<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\HandlesFirewallIps;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Services\FirewallConfig;

class IpSearchCommand extends Command
{
    use Concerns\RespectsCliMode;
    use HandlesFirewallIps;

    protected $signature = 'larafire:ipsearch
                            {ip : IPv4 or IPv6 address to check}';

    protected $description = 'Check whether an IP is whitelisted, blocked or not listed, and its attack history';

    public function handle(FirewallConfig $config): int
    {
        if (($ip = $this->ipArgument()) === null) {
            return self::INVALID;
        }

        $allowEntry = FirewallIp::query()->whitelist()->where('ip', $ip)->first();
        $allow = $allowEntry !== null && ! $allowEntry->isExpired() ? $allowEntry : null;
        $blocks = FirewallIp::query()->blacklist()->where('ip', $ip)->get();
        $activeBlock = $blocks->first(fn (FirewallIp $entry): bool => ! $entry->isExpired());
        $fromEnv = $this->inConfigWhitelist($ip);

        $this->newLine();

        if ($fromEnv || $allow !== null) {
            $this->line('  <fg=black;bg=green;options=bold> ALLOWED </> <options=bold>'.$ip.'</> is whitelisted: it skips every firewall rule.');
        } elseif ($activeBlock !== null) {
            $this->line('  <fg=white;bg=red;options=bold> BLOCKED </> <options=bold>'.$ip.'</> gets the block response on every request.');
        } else {
            $this->line('  <fg=black;bg=gray;options=bold> NOT LISTED </> <options=bold>'.$ip.'</> is on no list: its requests are inspected by the firewall rules.');
        }

        $this->newLine();

        if ($fromEnv) {
            $this->components->twoColumnDetail('Whitelist (.env)', 'FIREWALL_WHITELIST');
        }

        if ($allowEntry !== null) {
            $this->components->twoColumnDetail(
                $allowEntry->isExpired() ? 'Whitelist (expired)' : 'Whitelist',
                ($allowEntry->blocked_until === null
                    ? 'always'
                    : ($allowEntry->isExpired() ? 'ended ' : 'until ').$allowEntry->blocked_until->format('M j, Y g:i A').' ('.$allowEntry->blocked_until->diffForHumans().')')
                .' · '.($allowEntry->reason ?: '—').' · added '.$allowEntry->created_at?->format('M j, Y')
            );
        }

        foreach ($blocks as $entry) {
            $this->components->twoColumnDetail($entry->isExpired() ? 'Blocklist (expired)' : 'Blocklist', $this->describeBlock($entry));
        }

        if (($fromEnv || $allow !== null) && $activeBlock !== null) {
            $this->components->warn('It is also on the blocklist, but the whitelist wins. Run larafire:ipunblock '.$ip.' to tidy up.');
        }

        try {
            $changes = \Larafire\Models\FirewallIpHistory::query()->forIp($ip)->count();
            $lastChange = \Larafire\Models\FirewallIpHistory::query()->forIp($ip)->latest('id')->first();
        } catch (\Throwable) {
            $changes = 0; // history table not migrated yet
            $lastChange = null;
        }

        if ($lastChange !== null) {
            $this->components->twoColumnDetail('List history', $changes.' change'.($changes === 1 ? '' : 's').' · last: '
                .$lastChange->action.' ('.$lastChange->type.') '.$lastChange->created_at?->diffForHumans().' by '.$lastChange->actorLabel());
        }

        $logs = FirewallLog::query()->where('ip', $ip);
        $total = (clone $logs)->count();

        if ($total === 0) {
            $this->components->twoColumnDetail('Attack log', 'no blocked requests recorded');
            $this->newLine();

            return self::SUCCESS;
        }

        $labels = $config->ruleLabels();
        $last = (clone $logs)->latest('id')->first();
        $topRule = (clone $logs)->selectRaw('middleware, COUNT(*) as hits')->groupBy('middleware')->orderByDesc('hits')->first();

        $this->components->twoColumnDetail('Blocked requests', number_format($total).' total · '
            .number_format((clone $logs)->where('created_at', '>=', now()->subDays(7))->count()).' in the last 7 days · '
            .number_format((clone $logs)->where('level', 'high')->count()).' high severity');
        $this->components->twoColumnDetail('Most triggered rule', $labels[$topRule?->middleware] ?? strtoupper((string) $topRule?->middleware));
        $this->components->twoColumnDetail('Last seen', $last?->created_at?->format('M j, Y g:i A').' · '.strtoupper((string) $last?->method).' '.str($last?->url)->limit(60));
        $this->newLine();

        return self::SUCCESS;
    }
}
