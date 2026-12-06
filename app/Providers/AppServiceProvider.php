<?php

namespace App\Providers;

use App\Livewire\Sager\ShowAabneSager;
use App\Models\IpBlacklist;
use App\Models\IpLoginAlert;
use App\Models\User;
use App\Services\PerformanceMonitor;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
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

            if ($user && filled($user->expected_ip) && ! hash_equals((string) $user->expected_ip, $currentIp)) {
                Log::warning('Login blokeret — IP matcher ikke brugerens tilknyttede expected_ip', [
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
                    'email' => "Login nægtet: Din nuværende IP-adresse ({$currentIp}) matcher ikke den tilknyttede IP for denne konto.",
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

            if (! empty($user->expected_ip) && $user->expected_ip !== $currentIp) {
                Log::warning('Bruger loggede ind fra ændret IP-adresse', [
                    'user_id'     => $user->id,
                    'email'       => $user->email,
                    'expected_ip' => $user->expected_ip,
                    'actual_ip'   => $currentIp,
                ]);
            }

            $user->forceFill([
                'last_login_at'      => now(),
                'last_login_ip'      => $currentIp,
                'last_login_browser' => request()->userAgent(),
                'login_count'        => ($user->login_count ?? 0) + 1,
            ])->save();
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
        return IpBlacklist::active()
            ->pluck('ip_or_cidr')
            ->contains(fn (string $rule) => $this->ipMatchesRule($ip, $rule));
    }

    private function ipMatchesRule(string $ip, string $rule): bool
    {
        if (! str_contains($rule, '/')) {
            return $ip === $rule;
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