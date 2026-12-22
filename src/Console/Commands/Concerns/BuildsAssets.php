<?php

namespace Larafire\Console\Commands\Concerns;

use Larafire\Support\AssetBuilder;

/**
 * After the starter-kit sidebar changes: rebuild the app's assets, so one command is enough.
 */
trait BuildsAssets
{
    /**
     * @param  bool|null  $build  true: build without asking; false: only say how; null: ask.
     */
    protected function rebuildAssets(?bool $build = null): void
    {
        $builder = new AssetBuilder;

        if (! $builder->hasBuildScript()) {
            return;
        }

        $rust = $builder->rustTools();
        $this->components->twoColumnDetail('Build tools', $rust === []
            ? 'JavaScript only (no Rust)'
            : implode(', ', $rust).' <fg=gray>(Rust)</>');

        if ($build === null) {
            $build = $this->input->isInteractive()
                && $this->confirm('Rebuild your assets now ('.$builder->command().') so the sidebar shows Firewall?', true);
        }

        if (! $build) {
            $this->line('  Rebuild your assets to see it: <options=bold>'.$builder->command().'</> (or keep the dev server running).');

            return;
        }

        if (! $builder->nodeAvailable()) {
            $this->components->warn($builder->packageManager().' was not found. Run '.$builder->command().' yourself.');

            return;
        }

        $this->components->info('Running '.$builder->command().' …');
        $result = $builder->build(function (string $chunk): void {
            $this->output->write($chunk, false, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        });
        $this->newLine();

        if ($result['ok']) {
            $this->components->info($result['single_thread']
                ? 'Assets built (with one thread, because the Rust thread pool could not start on this machine).'
                : 'Assets built. Reload your app to see Firewall in the sidebar.');

            return;
        }

        $this->components->error('The build failed. The output above shows why.');
        if ($rust !== [] && ! $result['single_thread'] && AssetBuilder::threadPoolFailure($result['output'])) {
            $this->line('  To build with one thread yourself: <options=bold>'.$builder->singleThreadCommand().'</>');
        } else {
            $this->line('  Fix it and run <options=bold>'.$builder->command().'</> again. LaraFire\'s sidebar change is already saved.');
        }
    }
}
