<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\DashboardSummary;
use Larafire\Support\LarafireVersion;

class DashboardCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:dashboard
                            {--json : Print the numbers as JSON (for scripts and monitoring)}';

    protected $description = 'Show the LaraFire dashboard summary and Firewall Health checks';

    private const ICONS = [
        'ok' => '<fg=green>✔</>',
        'warn' => '<fg=yellow>!</>',
        'critical' => '<fg=red>✖</>',
    ];

    public function handle(DashboardSummary $summary): int
    {
        $stats = $summary->stats();
        $health = $summary->health($stats);

        if ($this->option('json')) {
            $this->line((string) json_encode(['stats' => $stats, 'health' => $health], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('  <options=bold>LaraFire v'.LarafireVersion::current().' · Overview</>   <fg=gray>'.now()->format('M j, Y g:i A').'</>');
        $this->newLine();

        $this->card('WAF Status', $stats['enabled'] ? '<fg=green;options=bold>On</>' : '<fg=red;options=bold>Off</>', 'Master protection switch');
        $this->card('Attacks Today', $this->number($stats['logs_today'], $stats['logs_today'] > 0 ? 'red' : null), $stats['logs_hour'].' last hour');
        $this->card('Blocked IPs', $this->number($stats['blacklist'], $stats['blacklist'] > 0 ? 'yellow' : null), $stats['whitelist'].' whitelisted');
        $this->card('Active Rules', $this->number($stats['active_rules']), 'of '.$stats['detectable_rules'].' detection middleware');

        $color = ['ok' => 'green', 'warn' => 'yellow', 'critical' => 'red'][$health['status']] ?? 'white';
        $this->newLine();
        $this->line(sprintf(
            '  <options=bold>Firewall Health</>  <fg=%s;options=bold>%d</>/100  <fg=%s>%s</>  %s  <fg=gray>%d%% cov. · %d /hr</>',
            $color,
            $health['score'],
            $color,
            $health['label'],
            $this->bar($health['score'], $color),
            $health['coverage'] ?? 0,
            $stats['logs_hour'],
        ));
        $this->newLine();

        $width = max(array_map(static fn (array $check): int => mb_strlen($check['label']), $health['checks']));

        foreach ($health['checks'] as $check) {
            $this->line(sprintf(
                '  %s  %s  <fg=gray>%s</>',
                self::ICONS[$check['status']] ?? ' ',
                str_pad($check['label'], $width),
                $check['detail'],
            ));
        }

        $this->newLine();

        return self::SUCCESS;
    }

    private function card(string $label, string $value, string $hint): void
    {
        $this->line(sprintf('  %s %s  <fg=gray>%s</>', str_pad($label, 14), $this->pad($value, 6), $hint));
    }

    private function number(int $value, ?string $color = null): string
    {
        $text = number_format($value);

        return $color !== null ? "<fg={$color};options=bold>{$text}</>" : "<options=bold>{$text}</>";
    }

    /** Pads by visible width: console style tags take no room on screen. */
    private function pad(string $styled, int $width): string
    {
        $visible = mb_strlen(preg_replace('/<[^>]*>/', '', $styled) ?? $styled);

        return $styled.str_repeat(' ', max(0, $width - $visible));
    }

    private function bar(int $score, string $color, int $width = 20): string
    {
        $filled = (int) round(max(0, min(100, $score)) / 100 * $width);

        return '<fg='.$color.'>'.str_repeat('█', $filled).'</><fg=gray>'.str_repeat('░', $width - $filled).'</>';
    }
}
