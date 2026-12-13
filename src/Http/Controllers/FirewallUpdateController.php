<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Larafire\Services\LarafireUpdateService;
use Larafire\Support\FirewallAccess;
use Throwable;

/**
 * JSON endpoints behind Settings → Updates. The browser drives the steps one by one,
 * so each step after the download runs on the freshly installed package code.
 */
class FirewallUpdateController extends Controller
{
    public function __construct(private readonly LarafireUpdateService $updates) {}

    public function status(): JsonResponse
    {
        $this->authorizeUpdates();

        return response()->json($this->updates->status(false, true) + ['progress' => $this->updates->progress()]);
    }

    public function check(): JsonResponse
    {
        $this->authorizeUpdates();

        return response()->json($this->updates->status(true) + [
            'plan' => $this->updates->plan(),
            'progress' => $this->updates->progress(),
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $this->authorizeUpdates();

        return $this->attempt(function () use ($request) {
            $user = $request->user();
            $this->updates->start($user?->email ?? $user?->name ?? (string) $user?->getAuthIdentifier());

            return $this->updates->progress();
        });
    }

    public function step(string $step): JsonResponse
    {
        $this->authorizeUpdates();

        return $this->attempt(function () use ($step) {
            // Run outside this request. Composer can take longer than the web server timeout.
            $this->updates->dispatchStep($step);

            return $this->updates->progress();
        });
    }

    /**
     * "What's new": release notes from the installed version up to the latest one.
     * Readable by everyone who sees the update banner, not only those who may install.
     */
    public function notes(\Larafire\Services\ReleaseNotes $notes): JsonResponse
    {
        abort_unless(FirewallAccess::checkAny(auth()->user(), ['Edit Firewall Settings', 'View Firewall Dashboard', 'View Firewall Logs']), 403);

        $status = $this->updates->status(allowRemote: false);
        $latest = $status['latest'] ?? null;

        if ($latest === null || empty($status['available'])) {
            return response()->json(['from' => $status['current'], 'to' => $latest, 'entries' => [], 'source' => null, 'url' => null, 'error' => null]);
        }

        $repository = $this->updates->latest(allowRemote: false)['repository'] ?? null;

        return response()->json($notes->between((string) $status['current'], (string) $latest, $repository));
    }

    public function progress(): JsonResponse
    {
        $this->authorizeUpdates();

        return response()->json($this->updates->progress());
    }

    public function rollback(): JsonResponse
    {
        $this->authorizeUpdates();

        return $this->attempt(function () {
            $this->updates->dispatchRollback();

            return $this->updates->progress();
        });
    }

    public function dismiss(): JsonResponse
    {
        $this->authorizeUpdates();
        $this->updates->dismiss();

        return response()->json(['ok' => true]);
    }

    private function attempt(callable $callback): JsonResponse
    {
        try {
            return response()->json($callback());
        } catch (Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'progress' => $this->updates->progress(),
            ], 422);
        }
    }

    private function authorizeUpdates(): void
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);
    }
}
