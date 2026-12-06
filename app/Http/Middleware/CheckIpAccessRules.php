<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckIpAccessRules
{
    public function handle(Request $request, Closure $next): Response
    {
        $rules = Cache::remember('ip_access_active_rules', 60, function () {
            return IpAccessRule::where('is_active', true)->pluck('ip_or_cidr')->all();
        });

        // Tom liste = ingen aktive regler oprettet endnu (tillad adgang under opsætning)
        if (empty($rules)) {
            return $next($request);
        }

        $clientIp = (string) $request->ip();

        if (! $this->matchesAnyRule($clientIp, $rules)) {
            Log::warning('Adgang blokeret — IP ikke i ip_access_rules', [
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