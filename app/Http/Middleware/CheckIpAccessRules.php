<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use App\Models\IpLoginAlert;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class CheckIpAccessRules
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $this->normalizeIp($request->ip());
        if ($ip === null) {
            return $next($request);
        }

        $user = $request->user();
        $userId = $user?->id;

        $rules = IpAccessRule::query()
            ->where('is_active', true)
            ->where(function ($q) use ($userId) {
                $q->whereNull('user_id');
                if ($userId !== null) {
                    $q->orWhere('user_id', $userId);
                }
            })
            ->get();

        $denyRules = $rules
            ->filter(fn (IpAccessRule $r) => strtolower(trim((string) $r->type)) === 'deny')
            ->sortByDesc(fn (IpAccessRule $r) => $r->user_id !== null ? 1 : 0);

        foreach ($denyRules as $rule) {
            if ($this->matchesPattern($ip, (string) $rule->ip_or_cidr)) {
                return $this->deny($request, $user, $ip, 'Din IP-adresse er blokeret.');
            }
        }

        $allowRules = $rules
            ->filter(fn (IpAccessRule $r) => strtolower(trim((string) $r->type)) === 'allow')
            ->sortByDesc(fn (IpAccessRule $r) => $r->user_id !== null ? 1 : 0);

        foreach ($allowRules as $rule) {
            if ($this->matchesPattern($ip, (string) $rule->ip_or_cidr)) {
                return $next($request);
            }
        }

        // Tjek forventet IP for indloggede brugere (hvis feltet findes)
        if ($user) {
            $expectedIp = $user->expected_ip ?? $user->allowed_ip ?? null;

            if (filled($expectedIp) && ! $this->matchesPattern($ip, (string) $expectedIp)) {
                $this->recordAlertDeduped(
                    userId: (int) $user->id,
                    expectedIp: $this->normalizeIp((string) $expectedIp) ?? (string) $expectedIp,
                    attemptedIp: $ip,
                    userAgent: (string) $request->userAgent()
                );

                return $this->deny(
                    $request,
                    $user,
                    $ip,
                    'Adgang blokeret: IP-adressen matcher ikke din tilknyttede IP.'
                );
            }
        }

        return $next($request);
    }

    private function normalizeIp(?string $ip): ?string
    {
        if (! is_string($ip)) {
            return null;
        }

        $ip = trim($ip);
        if ($ip === '') {
            return null;
        }

        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $candidate = substr($ip, 7);
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $candidate;
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    private function matchesPattern(string $ip, string $pattern): bool
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return false;
        }

        if (str_contains($pattern, '/')) {
            [$subnet, $prefix] = array_pad(explode('/', $pattern, 2), 2, null);
            $subnet = $this->normalizeIp($subnet);
            if ($subnet === null || ! ctype_digit((string) $prefix)) {
                return false;
            }

            return IpUtils::checkIp($ip, $subnet . '/' . (int) $prefix);
        }

        $normalizedPattern = $this->normalizeIp($pattern);

        return $normalizedPattern !== null && $ip === $normalizedPattern;
    }

    private function recordAlertDeduped(int $userId, string $expectedIp, string $attemptedIp, string $userAgent): void
    {
        $lockKey = "ip-alert-lock:{$userId}:{$attemptedIp}";

        Cache::lock($lockKey, 10)->block(2, function () use ($userId, $expectedIp, $attemptedIp, $userAgent) {
            $exists = IpLoginAlert::query()
                ->where('user_id', $userId)
                ->where('attempted_ip', $attemptedIp)
                ->whereNull('seen_at')
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();

            if ($exists) {
                return;
            }

            IpLoginAlert::create([
                'user_id'      => $userId,
                'expected_ip'  => $expectedIp,
                'attempted_ip' => $attemptedIp,
                'user_agent'   => mb_substr($userAgent, 0, 500),
            ]);
        });
    }

    private function deny(Request $request, $user, string $ip, string $message): Response
    {
        if ($request->expectsJson() || $request->header('X-Livewire')) {
            return response()->json(['message' => $message, 'ip' => $ip], 403);
        }

        if ($user && Auth::guard()->check() && ! $request->routeIs('login')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->routeIs('login') || $request->is('login')) {
            return redirect()->route('login')
                ->withInput($request->only('email'))
                ->withErrors(['email' => $message]);
        }

        abort(403, $message);
    }
}