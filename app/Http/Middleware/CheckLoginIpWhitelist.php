<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckLoginIpWhitelist
{
    public const CACHE_KEY_WHITELIST = 'ip_access_active_rules';

    public const CACHE_KEY_BLACKLIST = 'ip_access_blacklist_rules';

    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = (string) $request->ip();

        $blacklistRules = Cache::remember(self::CACHE_KEY_BLACKLIST, 60, function () {
            return IpAccessRule::where('is_active', true)
                ->where('type', 'blacklist')
                ->pluck('ip_or_cidr')
                ->all();
        });

        if ($this->matchesAnyRule($clientIp, $blacklistRules)) {
            Log::warning('Login blokeret — IP findes på blacklist', [
                'ip'    => $clientIp,
                'email' => $request->input('email'),
                'path'  => $request->path(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Login nægtet: Din IP-adresse ({$clientIp}) er blokeret.",
                ], 403);
            }

            return back()
                ->withInput($request->except('password'))
                ->withErrors([
                    'email' => "Login nægtet: Din IP-adresse ({$clientIp}) er blokeret.",
                ]);
        }

        $whitelistRules = Cache::remember(self::CACHE_KEY_WHITELIST, 60, function () {
            return IpAccessRule::where('is_active', true)
                ->where(function ($query) {
                    $query->where('type', 'whitelist')
                        ->orWhereNull('type');
                })
                ->pluck('ip_or_cidr')
                ->all();
        });

        // Hvis whitelist er tom: tillad login under indledende opsætning
        // (Skift til abort(403, ...) hvis tom liste altid skal blokere login)
        if (empty($whitelistRules)) {
            return $next($request);
        }

        if (! $this->matchesAnyRule($clientIp, $whitelistRules)) {
            Log::warning('Login blokeret — IP ikke i whitelist', [
                'ip'    => $clientIp,
                'email' => $request->input('email'),
                'path'  => $request->path(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Login nægtet: Din IP-adresse ({$clientIp}) er ikke godkendt i whitelist.",
                ], 403);
            }

            return back()
                ->withInput($request->except('password'))
                ->withErrors([
                    'email' => "Login er kun tilladt fra godkendte IP-adresser. Din IP ({$clientIp}) er ikke på whitelist-listen.",
                ]);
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