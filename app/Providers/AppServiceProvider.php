<?php

namespace App\Providers;

use App\Models\DepositScheme;
use App\Models\Setting;
use App\Services\AgentNotificationService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ── Vite hot-reload safety guard ───────────────────────────────────────
        // If an abandoned 'hot' file exists from a stopped Vite dev server, browsers
        // fail to load styles/scripts from the dead port. Clean it up automatically
        // so compiled production assets are used seamlessly.
        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            $hotUrl = trim((string) @file_get_contents($hotFile));
            $parsed = parse_url($hotUrl);
            $host = $parsed['host'] ?? '127.0.0.1';
            $port = (int) ($parsed['port'] ?? 5173);
            $checkHost = ($host === '::1' || $host === '[::1]') ? '127.0.0.1' : $host;
            $connection = @fsockopen($checkHost, $port, $errno, $errstr, 0.05);
            if (! $connection) {
                @unlink($hotFile);
            } else {
                @fclose($connection);
            }
        }

        // ── Production debug assertion ─────────────────────────────────────────
        if (app()->isProduction() && config('app.debug')) {
            throw new \RuntimeException('APP_DEBUG must be false in production.');
        }

        // ── Pagination: use Bootstrap 5 views (app uses Bootstrap, not Tailwind) ─
        Paginator::useBootstrapFive();

        // ── Hashing driver safety guard ────────────────────────────────────────
        // config/hashing.php selects argon2id when PASSWORD_ARGON2ID is defined,
        // but some shared hosts ship PHP without Argon2 compiled in.  If that
        // happens we silently fall back to bcrypt here so the app never throws a
        // "500 / Out-of-Memory" error during user authentication.
        $configuredDriver = config('hashing.driver');

        if ($configuredDriver === 'argon2id' && ! defined('PASSWORD_ARGON2ID')) {
            config(['hashing.driver' => 'bcrypt']);

            Log::warning(
                'Argon2id was requested but PASSWORD_ARGON2ID is not compiled into this '.
                'PHP binary. Falling back to bcrypt automatically. '.
                'Set HASH_DRIVER=bcrypt in .env to suppress this warning.'
            );
        }

        // ── Sidebar deposit schemes ────────────────────────────────────────────
        View::composer('superadmin.layouts.app', function ($view) {
            try {
                if (Schema::hasTable('deposit_schemes')) {
                    $sidebarDepositSchemes = DepositScheme::active()->orderBy('name')->get();
                    $view->with('sidebarDepositSchemes', $sidebarDepositSchemes);
                } else {
                    $view->with('sidebarDepositSchemes', collect());
                }
            } catch (\Throwable $e) {
                $view->with('sidebarDepositSchemes', collect());
            }

            // ── Agent Notification Badges & Initial Feed ───────────────────────
            try {
                if (auth()->check() && auth()->user()->isAgent() && ! auth()->user()->isAdmin()) {
                    $agent = auth()->user()->agentProfile;
                    if ($agent) {
                        $service = app(AgentNotificationService::class);
                        $notifData = $service->getNotifications($agent, 'all', 12);
                        $view->with('agentUnreadNotifCount', $notifData['unread_count']);
                        $view->with('agentInitialNotifications', $notifData['notifications']);
                        $view->with('agentNotifCounts', $notifData['counts']);
                    }
                }
            } catch (\Throwable $e) {
                $view->with('agentUnreadNotifCount', 0);
                $view->with('agentInitialNotifications', []);
                $view->with('agentNotifCounts', ['total' => 0, 'unread' => 0]);
            }
        });

        // ── Dynamic session configuration ──────────────────────────────────────
        try {
            if (Schema::hasTable('settings')) {
                $lifetime = Setting::get('system.session_lifetime');
                if ($lifetime) {
                    config(['session.lifetime' => (int) $lifetime]);
                }
                $expireOnClose = Setting::get('system.expire_on_close');
                if ($expireOnClose !== null) {
                    config(['session.expire_on_close' => (bool) $expireOnClose]);
                }
            }
        } catch (\Throwable $e) {
            // Ignore during early bootstrap or migration runs
        }
    }
}
