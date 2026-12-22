<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Support\AdminLauncher;
use Larafire\Support\StarterKitMenu;

/**
 * How the LaraFire admin is reached in this app, and the lines that add a Firewall entry to the
 * app's own sidebar (Vue / React starter kits, Livewire Flux, Blade). Changes files only with
 * --install / --remove (see StarterKitMenu).
 */
final class MenuCommand extends Command
{
    use Concerns\BuildsAssets;

    protected $signature = 'larafire:menu
                            {--install : Add Firewall to the starter-kit sidebar (Vue, React or Livewire Flux)}
                            {--remove : Take that Firewall entry out again}
                            {--build : Rebuild the app assets afterwards without asking}
                            {--no-build : Do not rebuild the app assets}';

    protected $description = 'Show how to add LaraFire to this app\'s own menu';

    public function handle(): int
    {
        if ($this->option('install') || $this->option('remove')) {
            return $this->patchSidebar((bool) $this->option('remove'));
        }

        $prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');
        $url = '/'.($prefix === '' ? 'firewall' : $prefix.'/firewall');

        $this->components->info('LaraFire admin: '.$url);

        $hostMenu = AdminLauncher::hostMenuListsFirewall();
        $this->components->twoColumnDetail('App menu already lists Firewall', $hostMenu ? '<fg=green>yes</>' : 'no');
        $this->components->twoColumnDetail('Shortcut button on your pages', $this->launcherState());

        if (class_exists(\Inertia\Inertia::class)) {
            $this->components->twoColumnDetail('Inertia prop "larafire"', config('firewall.ui.inertia_share', true)
                ? '<fg=green>shared</> (null for users without access)'
                : 'off (FIREWALL_INERTIA_SHARE=false)');
        }

        if ($hostMenu) {
            $this->newLine();
            $this->line('  Nothing to add: your sidebar shows Firewall for users with access.');

            return self::SUCCESS;
        }

        $this->newLine();
        if (($kit = StarterKitMenu::detect()) !== null) {
            $this->line('  Add Firewall to your sidebar automatically: <options=bold>php artisan larafire:menu --install</>');
            $this->line('  ('.\Larafire\Support\StarterKitMenu::relative($kit['file']).'; undo with --remove). Or add these lines yourself:');
        } else {
            $this->line('  The shortcut button needs no changes. To list Firewall in your own sidebar as well:');
        }
        $this->newLine();

        foreach ($this->snippets() as [$title, $file, $code]) {
            $this->components->twoColumnDetail('<options=bold>'.$title.'</>', $file);
            $this->line($code);
            $this->newLine();
        }

        $this->line('  Then you can turn the button off in Settings → Admin shortcut, or with FIREWALL_LAUNCHER=false.');

        return self::SUCCESS;
    }

    private function patchSidebar(bool $remove): int
    {
        $kit = StarterKitMenu::detect();

        if ($kit === null) {
            $this->components->warn('No starter-kit sidebar found (AppSidebar.vue, app-sidebar.tsx or a Flux sidebar.blade.php). Run php artisan larafire:menu for the lines to add yourself.');

            return self::FAILURE;
        }

        $file = \Larafire\Support\StarterKitMenu::relative($kit['file']);
        $result = $remove ? StarterKitMenu::remove() : StarterKitMenu::install();

        match ($result) {
            'added' => $this->components->info('Firewall added to '.$file.'. The original is in storage/app/larafire/backups.'),
            'present' => $this->components->info('Firewall is already in '.$file.'.'),
            'removed' => $this->components->info('Firewall removed from '.$file.'.'),
            'absent' => $this->components->info('There is no LaraFire entry in '.$file.'.'),
            default => $this->components->warn('Could not patch '.$file.' safely (it differs from the starter kit). Run php artisan larafire:menu for the lines to add yourself.'),
        };

        if (in_array($result, ['added', 'removed'], true) && StarterKitMenu::needsBuild($kit['kind'])) {
            $this->rebuildAssets($this->option('no-build') ? false : ($this->option('build') ? true : null));
        }

        if ($result === 'added') {
            $this->line('  The corner shortcut button now stays off unless you turn it on in Settings → Admin shortcut.');
        }

        return in_array($result, ['added', 'present', 'removed', 'absent'], true) ? self::SUCCESS : self::FAILURE;
    }

    private function launcherState(): string
    {
        try {
            $on = AdminLauncher::enabled();
        } catch (\Throwable) {
            $on = AdminLauncher::configDefault();
        }

        return $on ? '<fg=green>on</> ('.AdminLauncher::position().')' : 'off';
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function snippets(): array
    {
        $js = resource_path('js');
        $found = [];

        foreach (['components/AppSidebar.vue' => 'vue', 'components/app-sidebar.tsx' => 'react', 'components/AppSidebar.tsx' => 'react'] as $file => $kind) {
            if (is_file($js.'/'.$file)) {
                $found[] = [$kind === 'vue' ? 'Inertia + Vue' : 'Inertia + React', 'resources/js/'.$file, $kind === 'vue' ? $this->vue() : $this->react()];
            }
        }

        foreach (['components/layouts/app/sidebar.blade.php', 'layouts/app/sidebar.blade.php'] as $file) {
            if (is_file(resource_path('views/'.$file))) {
                $found[] = ['Livewire (Flux)', 'resources/views/'.$file, $this->flux()];
            }
        }

        if ($found === [] && class_exists(\Inertia\Inertia::class)) {
            $found[] = ['Inertia + Vue', 'your sidebar component', $this->vue()];
            $found[] = ['Inertia + React', 'your sidebar component', $this->react()];
        }

        $found[] = ['Any Blade layout', 'your sidebar / navigation view', $this->blade()];

        return $found;
    }

    private function vue(): string
    {
        return <<<'TXT'
    import { usePage } from '@inertiajs/vue3';
    import { ShieldCheck } from 'lucide-vue-next';
    import { computed } from 'vue';

    const page = usePage();
    const navItems = computed<NavItem[]>(() => {
        const firewall = page.props.larafire as { label: string; url: string } | null;
        return firewall ? [...mainNavItems, { title: firewall.label, href: firewall.url, icon: ShieldCheck }] : mainNavItems;
    });

    <!-- in the template: :items="mainNavItems"  →  :items="navItems" -->
TXT;
    }

    private function react(): string
    {
        return <<<'TXT'
    import { usePage } from '@inertiajs/react';
    import { ShieldCheck } from 'lucide-react';

    const { larafire } = usePage<{ larafire: { label: string; url: string } | null }>().props;
    const navItems = larafire ? [...mainNavItems, { title: larafire.label, href: larafire.url, icon: ShieldCheck }] : mainNavItems;

    // then: <NavMain items={mainNavItems} />  →  <NavMain items={navItems} />
TXT;
    }

    private function flux(): string
    {
        return <<<'TXT'
    @if ($lfMenu = \Larafire\Support\FirewallMenu::items())
        <flux:navlist.item icon="shield-check" :href="$lfMenu[0]['url']" :current="request()->routeIs('admin.firewall.*')">
            {{ larafire_t('Firewall') }}
        </flux:navlist.item>
    @endif
TXT;
    }

    private function blade(): string
    {
        return <<<'TXT'
    @foreach (\Larafire\Support\FirewallMenu::items() as $item)
        <a href="{{ $item['url'] }}" @class(['active' => request()->routeIs($item['route'])])>{{ $item['label'] }}</a>
    @endforeach
TXT;
    }
}
