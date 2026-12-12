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
            // From the download on, this request finishes the update (and restores on failure)
            // with the code already in memory — see LarafireUpdateService::runFrom().
            LarafireUpdateService::runsToCompletion($step)
                ? $this->updates->runFrom($step)
                : $this->updates->runStep($step);

            return $this->updates->progress();
        });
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
            $this->updates->rollback();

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
