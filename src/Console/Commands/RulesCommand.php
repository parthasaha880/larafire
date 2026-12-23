<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallRuleTransfer;

class RulesCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:rules
                            {action=list : list, export, import, enable, disable or update}
                            {file? : JSON file to export to or import from}
                            {--group= : Only this group (sqli, xss, custom, …)}
                            {--id=* : Rule IDs for enable / disable}
                            {--force : update: check now, even on a weekly schedule, and reinstall the CRS}
                            {--quiet-when-unused : update: say nothing when no update source is set}';

    protected $description = 'List, export, import, enable or disable firewall rules; update them from the CRS and the rule feed';

    /** The scheduler's daily "update --quiet-when-unused" keeps running in GUI-only mode. */
    protected function allowedWhenCliOff(): bool
    {
        return $this->argument('action') === 'update' && (bool) $this->option('quiet-when-unused');
    }

    public function handle(FirewallRuleTransfer $transfer): int
    {
        $group = $this->option('group') ?: null;

        return match (strtolower((string) $this->argument('action'))) {
            'export' => $this->export($transfer, $group),
            'import' => $this->import($transfer),
            'enable' => $this->toggle(true, $group),
            'disable' => $this->toggle(false, $group),
            'update' => $this->update(),
            default => $this->list($group),
        };
    }

    /**
     * Automatic rule updates (scheduled daily): new CRS releases and the rule feed.
     */
    private function update(): int
    {
        $results = app(\Larafire\Services\RuleUpdater::class)->run((bool) $this->option('force'));

        if ($results === []) {
            if (! $this->option('quiet-when-unused')) {
                $this->line('No rule updates are set up (Rules → Core Rule Set: automatic CRS updates or a rule feed).');
            }

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($results as $source => $result) {
            $failed = $failed || ! $result['ok'];
            $result['ok'] ? $this->info($result['message']) : $this->error(ucfirst($source).': '.$result['message']);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function list(?string $group): int
    {
        $rows = FirewallRule::query()
            ->when($group, fn ($q) => $q->where('group', $group))
            ->orderBy('group')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (FirewallRule $r): array => [
                $r->id, $r->group, mb_strimwidth($r->name, 0, 34, '…'), $r->action,
                mb_strimwidth((string) $r->pattern, 0, 44, '…'), $r->is_enabled ? 'on' : 'off', (int) ($r->hits ?? 0),
            ])->all();

        $this->table(['#', 'Group', 'Name', 'Action', 'Pattern / conditions', 'State', 'Hits'], $rows);

        return self::SUCCESS;
    }

    private function export(FirewallRuleTransfer $transfer, ?string $group): int
    {
        $json = (string) json_encode($transfer->export($group), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $file = $this->argument('file');

        if ($file === null) {
            $this->line($json);

            return self::SUCCESS;
        }

        file_put_contents($file, $json.PHP_EOL);
        $this->components->info('Rules exported to '.$file);

        return self::SUCCESS;
    }

    private function import(FirewallRuleTransfer $transfer): int
    {
        $file = (string) $this->argument('file');

        if ($file === '' || ! is_file($file)) {
            $this->error('Give the JSON file to import: php artisan larafire:rules import rules.json');

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data)) {
            $this->error('The file is not valid JSON.');

            return self::FAILURE;
        }

        $result = $transfer->import($data);
        $this->components->info(sprintf('Imported: %d added, %d already existed, %d not valid.', $result['created'], $result['skipped'], $result['invalid']));

        return self::SUCCESS;
    }

    private function toggle(bool $on, ?string $group): int
    {
        $ids = array_filter(array_map('intval', (array) $this->option('id')));

        if ($ids === [] && $group === null) {
            $this->error('Name rules with --id=12 (repeatable) or a whole group with --group=xss.');

            return self::FAILURE;
        }

        // Through the models, so each change is in the rule's version history.
        $count = 0;
        FirewallRule::query()
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->when($group, fn ($q) => $q->where('group', $group))
            ->where('is_enabled', ! $on)
            ->each(function (FirewallRule $rule) use ($on, &$count): void {
                $rule->update(['is_enabled' => $on]);
                $count++;
            });

        $this->components->info(sprintf('%s %d rule(s).', $on ? 'Enabled' : 'Disabled', $count));

        return self::SUCCESS;
    }
}
