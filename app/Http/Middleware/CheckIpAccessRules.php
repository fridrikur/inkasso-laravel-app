<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckIpAccessRules
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = (string) $request->ip();

        $blacklistRules = Cache::remember(CheckLoginIpWhitelist::CACHE_KEY_BLACKLIST, 60, function () {
            return IpAccessRule::where('is_active', true)
                ->where('type', 'blacklist')
                ->pluck('ip_or_cidr')
                ->all();
        });

        if ($this->matchesAnyRule($clientIp, $blacklistRules)) {
            Log::warning('Adgang blokeret — IP findes på aktiv blacklist', [
                'ip'    => $clientIp,
                'email' => $request->input('email'),
                'path'  => $request->path(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Adgang nægtet: Din IP-adresse ({$clientIp}) er blokeret.",
                ], 403);
            }

            if ($request->isMethod('post') && $request->headers->has('referer')) {
                return back()
                    ->withInput($request->except('password'))
                    ->withErrors([
                        'email' => "Adgang nægtet: Din IP-adresse ({$clientIp}) er blokeret.",
                    ]);
            }

            abort(403, "Adgang nægtet: Din IP-adresse ({$clientIp}) er blokeret.");
        }

        // Undtag autentificeret Admin eller en Admin der forsøger at logge ind via email
        $user = $request->user();
if (! $user) {
    $email = trim((string) $request->input('email', ''));
    if ($email !== '') {
        $user = User::where('email', $email)->first();
    }
}

if ($user && ($user->isAdmin() || $user->hasRole('Admin'))) {
    $adminAllowedRules = Cache::remember("ip_access_admin_{$user->id}", 60, function () use ($user) {
        $rules = IpAccessRule::where('user_id', $user->id)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('type', 'whitelist')
                    ->orWhereNull('type');
            })
            ->pluck('ip_or_cidr')
            ->all();

        if (filled($user->expected_ip)) {
            $rules[] = (string) $user->expected_ip;
        }

        return array_values(array_unique($rules));
    });

    // Hvis Admin endnu ingen godkendte IP'er har fået tilknyttet, tillad adgang under opsætning
    if (empty($adminAllowedRules)) {
        return $next($request);
    }

    if (! $this->matchesAnyRule($clientIp, $adminAllowedRules)) {
        Log::warning('Adgang blokeret — Admin-IP ikke på brugerens godkendte liste', [
            'user_id'     => $user->id,
            'email'       => $user->email,
            'ip'          => $clientIp,
            'allowed_ips' => $adminAllowedRules,
            'path'        => $request->path(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Adgang nægtet: Din IP-adresse ({$clientIp}) er ikke på listen over godkendte IP-adresser for denne Admin-konto.",
            ], 403);
        }

        abort(403, "Adgang nægtet: Din IP-adresse ({$clientIp}) er ikke på listen over godkendte IP-adresser.");
    }

    return $next($request);
}

        $rules = Cache::remember('ip_access_active_rules', 60, function () {
            return IpAccessRule::where('is_active', true)
                ->where(function ($query) {
                    $query->where('type', 'whitelist')
                        ->orWhereNull('type');
                })
                ->pluck('ip_or_cidr')
                ->all();
        });

        // Tom whitelist = ingen aktive whitelist-regler oprettet endnu
        if (empty($rules)) {
            return $next($request);
        }

        if (! $this->matchesAnyRule($clientIp, $rules)) {
            Log::warning('Adgang blokeret — IP ikke i ip_access_rules whitelist', [
                'ip'    => $clientIp,
                'email' => $request->input('email'),
                'path'  => $request->path(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Adgang nægtet: Din IP-adresse ({$clientIp}) er ikke på listen over godkendte IP-adresser.",
                ], 403);
            }

            if ($request->isMethod('post') && $request->headers->has('referer')) {
                return back()
                    ->withInput($request->except('password'))
                    ->withErrors([
                        'email' => "Adgang er kun tilladt fra godkendte IP-adresser. Din IP ({$clientIp}) er ikke på listen.",
                    ]);
            }

            abort(403, "Adgang nægtet: Din IP-adresse ({$clientIp}) er ikke på listen over godkendte IP-adresser.");
        }

        return $next($request);
    }

    private function matchesAnyRule(string $ip, array $rules): bool
    {
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach ($rules as $rule) {
            $rule = trim($rule);
            if ($rule === '') {
                continue;
            }

            if (str_contains($rule, '/')) {
                if ($this->ipMatchesCidr($ip, $rule)) {
                    return true;
                }
            } elseif (hash_equals($rule, $ip)) {
                return true;
            }
        }

        return false;
    }

    private function ipMatchesCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($bits === null || ! ctype_digit($bits)) {
            return false;
        }

        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton(trim($subnet));
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $prefixLen = (int) $bits;
        $maxBits = strlen($ipBin) * 8;
        if ($prefixLen < 0 || $prefixLen > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefixLen, 8);
        $remBits = $prefixLen % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($remBits > 0) {
            $mask = (~0 << (8 - $remBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}