<?php

namespace App\Providers;

use App\Http\Middleware\CheckLoginIpWhitelist;
use App\Livewire\Sager\ShowAabneSager;
use App\Models\IpAccessRule;
use App\Models\IpLoginAlert;
use App\Models\User;
use App\Services\PerformanceMonitor;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PerformanceMonitor::class, function ($app) {
            return new PerformanceMonitor();
        });
    }

    public function boot(PerformanceMonitor $monitor): void
    {
        $monitor->start();

        Paginator::useTailwind();

        Event::listen(Attempting::class, function (Attempting $event): void {
            $currentIp = (string) request()->ip();

            if ($currentIp !== '' && $this->isIpBlacklisted($currentIp)) {
                Log::warning('Login blokeret — IP findes på aktiv blacklist', [
                    'ip'          => $currentIp,
                    'credentials' => array_keys($event->credentials),
                ]);

                throw ValidationException::withMessages([
                    'email' => ['Login nægtet: Denne IP-adresse er blokeret.'],
                ]);
            }

            $user = $this->resolveAttemptingUser($event->credentials);
            $isAdmin = $user && ($user->isAdmin() || $user->hasRole('Admin'));

            // Regel: kun 1 IP pr. bruger (undtag Admin) — hvis expected_ip allerede er sat, skal den matche præcist
            if ($user && ! $isAdmin && filled($user->expected_ip) && ! hash_equals((string) $user->expected_ip, $currentIp)) {
                Log::warning('Login blokeret — brugeren har allerede en anden tilknyttet IP (max 1 IP pr. bruger)', [
                    'user_id'     => $user->id,
                    'email'       => $user->email,
                    'expected_ip' => $user->expected_ip,
                    'actual_ip'   => $currentIp,
                ]);

                $recentDuplicate = IpLoginAlert::where('user_id', $user->id)
                    ->where('attempted_ip', $currentIp)
                    ->whereNull('seen_at')
                    ->where('created_at', '>=', now()->subMinutes(5))
                    ->exists();

                if (! $recentDuplicate) {
                    IpLoginAlert::create([
                        'user_id'      => $user->id,
                        'expected_ip'  => (string) $user->expected_ip,
                        'attempted_ip' => $currentIp,
                        'user_agent'   => request()->userAgent(),
                    ]);
                }

                throw ValidationException::withMessages([
                    'email' => "Login nægtet: Din konto er låst til IP-adressen ({$user->expected_ip}). Din nuværende IP er ({$currentIp}).",
                ]);
            }
        });

        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;
            $currentIp = (string) request()->ip();

            if ($currentIp !== '' && $this->isIpBlacklisted($currentIp)) {
                Auth::logout();

                abort(403, 'Din IP-adresse er blokeret.');
            }

            $isAdmin = $user->isAdmin() || $user->hasRole('Admin');

            $updates = [
                'last_login_at'      => now(),
                'last_login_ip'      => $currentIp,
                'last_login_browser' => request()->userAgent(),
                'login_count'        => ($user->login_count ?? 0) + 1,
            ];

            if ($currentIp !== '' && ! $isAdmin && blank($user->expected_ip)) {
                $updates['expected_ip'] = $currentIp;

                $rule = IpAccessRule::firstOrCreate(
                    [
                        'ip_or_cidr' => $currentIp,
                        'type'       => 'whitelist',
                    ],
                    [
                        'label'     => 'Låst IP: ' . ($user->name ?? 'Bruger'),
                        'user_id'   => $user->id,
                        'is_active' => true,
                    ]
                );

                Log::info('First login whitelist rule check', [
                    'user_id'            => $user->id,
                    'ip'                 => $currentIp,
                    'rule_id'            => $rule->id,
                    'was_recently_created' => $rule->wasRecentlyCreated,
                ]);

                Cache::forget(CheckLoginIpWhitelist::CACHE_KEY_WHITELIST);
            } elseif (! $isAdmin && filled($user->expected_ip) && ! hash_equals((string) $user->expected_ip, $currentIp)) {
                Log::warning('Bruger loggede ind fra anden IP end sin låste expected_ip', [
                    'user_id'     => $user->id,
                    'email'       => $user->email,
                    'expected_ip' => $user->expected_ip,
                    'actual_ip'   => $currentIp,
                ]);
            }

            $user->forceFill($updates)->save();
        });

        if (config('app.debug')) {
            DB::listen(function ($query): void {
                Log::info('SQL', [
                    'time'     => $query->time . ' ms',
                    'sql'      => $query->sql,
                    'bindings' => $query->bindings,
                ]);
            });
        }

        View::composer('layouts.app', function ($view): void {
            $unreadIpAlertsCount = 0;

            if (auth()->check() && auth()->user()?->hasRole('Admin')) {
                $unreadIpAlertsCount = IpLoginAlert::whereNull('seen_at')->count();
            }

            $view->with([
                'activeLocksCount'    => ShowAabneSager::activeCount(),
                'unreadIpAlertsCount' => $unreadIpAlertsCount,
            ]);
        });
    }

    private function isIpBlacklisted(string $ip): bool
    {
        $rules = Cache::remember(CheckLoginIpWhitelist::CACHE_KEY_BLACKLIST, 60, function () {
            return IpAccessRule::where('is_active', true)
                ->where('type', 'blacklist')
                ->pluck('ip_or_cidr')
                ->all();
        });

        foreach ($rules as $rule) {
            if ($this->ipMatchesRule($ip, trim((string) $rule))) {
                return true;
            }
        }

        return false;
    }

    private function ipMatchesRule(string $ip, string $rule): bool
    {
        if ($rule === '') {
            return false;
        }

        if (! str_contains($rule, '/')) {
            return hash_equals($rule, $ip);
        }

        [$subnet, $maskBits] = explode('/', $rule, 2);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $bits = (int) $maskBits;
            if ($bits < 0 || $bits > 32) {
                return false;
            }
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));

            return ($ipLong & $mask) === ($subnetLong & $mask);
        }

        return false;
    }

    private function resolveAttemptingUser(array $credentials): ?User
    {
        $userProvider = Auth::getProvider();
        if (! $userProvider) {
            return null;
        }

        $lookup = [];
        foreach ($credentials as $key => $value) {
            if (! str_contains((string) $key, 'password') && ! is_array($value)) {
                $lookup[$key] = $value;
            }
        }

        if (empty($lookup)) {
            return null;
        }

        $retrieved = $userProvider->retrieveByCredentials($lookup);

        return $retrieved instanceof User ? $retrieved : null;
    }
}