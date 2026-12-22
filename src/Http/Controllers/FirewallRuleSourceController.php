<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\Crs\CrsImporter;
use Larafire\Services\Crs\CrsSource;
use Larafire\Services\RuleUpdater;
use Larafire\Support\FirewallSchema;

/**
 * Rules from outside: the OWASP Core Rule Set (upload or download, paranoia level, mode, anomaly
 * threshold) and automatic updates (CRS releases and a rule feed URL).
 */
class FirewallRuleSourceController extends Controller
{
    public function crsImport(Request $request, CrsImporter $importer, CrsSource $source): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);
        abort_unless(FirewallSchema::ready(), 409, 'Run php artisan migrate first.');

        $request->validate([
            'files' => ['nullable', 'array', 'max:100'],
            'files.*' => ['file', 'max:20480'],
            'download' => ['nullable', 'boolean'],
        ]);

        @set_time_limit(300);

        try {
            if ($request->boolean('download')) {
                $result = $importer->update(true);
                $message = $result['message'];
            } else {
                $files = $source->fromUploads((array) $request->file('files', []));

                if ($files === []) {
                    return redirect()->back()->withErrors(['crs' => larafire_t('Choose the CRS rule files (.conf and .data), or a .zip / .tar.gz of a CRS release.')]);
                }

                $message = $importer->import($files)['message'];
            }
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->withErrors(['crs' => larafire_t('Core Rule Set import failed: :error', ['error' => $e->getMessage()])]);
        }

        return redirect()->route('admin.firewall.rules.index', ['tab' => 'crs'])->with('success', $message);
    }

    public function crsSettings(Request $request, CrsImporter $importer, RuleUpdater $updater): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);

        $data = $request->validate([
            'paranoia' => ['required', 'integer', 'between:1,4'],
            'mode' => ['required', Rule::in(CrsImporter::MODES)],
            'threshold' => ['required', 'integer', 'between:1,1000'],
            'auto_update' => ['nullable', 'boolean'],
        ]);

        $switched = $importer->setParanoia((int) $data['paranoia']);
        $importer->setMode($data['mode']);

        $old = (array) FirewallSetting::getValue('anomaly', []);
        if ((int) ($old['threshold'] ?? 0) !== (int) $data['threshold']) {
            FirewallSetting::putValue('anomaly', ['threshold' => (int) $data['threshold']]);
            FirewallAuditLog::record('setting.anomaly', 'Anomaly threshold set to '.(int) $data['threshold'], 'setting', 'anomaly', $old, ['threshold' => (int) $data['threshold']]);
        }

        $updater->save(['crs' => $request->boolean('auto_update')]);

        return redirect()->route('admin.firewall.rules.index', ['tab' => 'crs'])->with('success', $switched > 0
            ? larafire_t('Core Rule Set settings saved; :count rules switched on or off.', ['count' => $switched])
            : larafire_t('Core Rule Set settings saved.'));
    }

    public function crsRemove(CrsImporter $importer): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);

        $count = $importer->remove();

        return redirect()->route('admin.firewall.rules.index')->with('success', larafire_t(':count Core Rule Set rules removed.', ['count' => $count]));
    }

    public function feedSave(Request $request, RuleUpdater $updater): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);

        $data = $request->validate([
            'feed_url' => ['nullable', 'url', 'starts_with:http://,https://', 'max:500'],
            'feed_secret' => ['nullable', 'string', 'max:200'],
            'frequency' => ['required', Rule::in(RuleUpdater::FREQUENCIES)],
            'remove_secret' => ['nullable', 'boolean'],
        ]);

        $old = $updater->settings();
        $secret = trim((string) ($data['feed_secret'] ?? ''));
        $updater->save([
            'feed_url' => trim((string) ($data['feed_url'] ?? '')),
            'feed_secret' => $request->boolean('remove_secret') ? '' : ($secret !== '' ? 'enc:'.Crypt::encryptString($secret) : $old['feed_secret']),
            'frequency' => $data['frequency'],
        ]);
        FirewallAuditLog::record('setting.rule_updates', 'Rule feed settings changed', 'setting', RuleUpdater::SETTING,
            ['feed_url' => $old['feed_url'], 'frequency' => $old['frequency']],
            ['feed_url' => trim((string) ($data['feed_url'] ?? '')), 'frequency' => $data['frequency']]);

        if ($request->boolean('pull') && trim((string) ($data['feed_url'] ?? '')) !== '') {
            return $this->feedPull($updater);
        }

        return redirect()->route('admin.firewall.rules.index', ['tab' => 'crs'])->with('success', larafire_t('Rule update settings saved.'));
    }

    public function feedPull(RuleUpdater $updater): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);
        abort_unless(FirewallSchema::ready(), 409, 'Run php artisan migrate first.');

        try {
            $message = $updater->pullFeed()['message'];
        } catch (\Throwable $e) {
            return redirect()->route('admin.firewall.rules.index', ['tab' => 'crs'])->withErrors(['feed' => $e->getMessage()]);
        }

        return redirect()->route('admin.firewall.rules.index', ['tab' => 'crs'])->with('success', $message);
    }
}
