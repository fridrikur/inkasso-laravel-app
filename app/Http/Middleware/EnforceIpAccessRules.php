<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use App\Models\IpLoginAlert;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class EnforceIpAccessRules
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip();
        if (! $ip) {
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

        // 1. Eksplicit deny vinder altid (bruger-specifik først, derefter global)
        $denyRules = $rules->where('type', 'deny')->sortByDesc(fn (IpAccessRule $r) => $r->user_id !== null ? 1 : 0);
        foreach ($denyRules as $rule) {
            if ($this->matchesRule($ip, (string) $rule->ip_or_cidr)) {
                return $this->denyResponse($request, $user, $ip, 'Din IP-adresse er blokeret.');
            }
        }

        // 2. Eksplicit allow (bruger-specifik eller global)
        $allowRules = $rules->where('type', 'allow');
        foreach ($allowRules as $rule) {
            if ($this->matchesRule($ip, (string) $rule->ip_or_cidr)) {
                return $next($request);
            }
        }

        // 3. Hvis brugeren er logget ind og har en forventet/tilknyttet IP
        if ($user) {
            $expectedIp = $user->expected_ip ?? $user->allowed_ip ?? null;

            if (filled($expectedIp) && ! $this->matchesRule($ip, (string) $expectedIp)) {
                $this->recordAlertIfNeeded(
                    userId: $user->id,
                    expectedIp: (string) $expectedIp,
                    attemptedIp: $ip,
                    userAgent: (string) $request->userAgent()
                );

                return $this->denyResponse(
                    $request,
                    $user,
                    $ip,
                    'Login/adgang blokeret: IP-adressen matcher ikke din tilknyttede IP.'
                );
            }
        }

        return $next($request);
    }

    private function matchesRule(string $ip, string $pattern): bool
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return false;
        }

        // Understøtter både enkelt-IP (IPv4/IPv6) og CIDR via Symfony IpUtils
        return IpUtils::checkIp($ip, $pattern);
    }

    private function recordAlertIfNeeded(int $userId, string $expectedIp, string $attemptedIp, string $userAgent): void
    {
        $recentExists = IpLoginAlert::query()
            ->where('user_id', $userId)
            ->where('attempted_ip', $attemptedIp)
            ->whereNull('seen_at')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();

        if ($recentExists) {
            return;
        }

        IpLoginAlert::create([
            'user_id'      => $userId,
            'expected_ip'  => $expectedIp,
            'attempted_ip' => $attemptedIp,
            'user_agent'   => mb_substr($userAgent, 0, 500),
        ]);
    }

    private function denyResponse(Request $request, $user, string $ip, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'ip' => $ip], 403);
        }

        // Hvis det sker på en beskyttet route efter auth, log ud så sessionen ikke hænger som aktiv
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