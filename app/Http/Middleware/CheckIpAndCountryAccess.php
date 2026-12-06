<?php

namespace App\Http\Middleware;

use App\Models\IpAccessRule;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckIpAndCountryAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = Cache::remember('ip_access_settings', 60, function () {
            return DB::table('ip_access_settings')->first() ?? (object) [
                'denmark_only'      => true,
                'whitelist_enabled' => false,
                'allow_local_ips'   => true,
            ];
        });

        $ip = (string) $request->ip();

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            abort(403, 'Adgang nægtet: Ugyldig IP-adresse.');
        }

        if ($settings->allow_local_ips && $this->isPrivateOrLoopback($ip)) {
            return $next($request);
        }

        if ($settings->whitelist_enabled) {
            $rules = Cache::remember('ip_access_active_rules', 60, function () {
                return IpAccessRule::where('is_active', true)->pluck('ip_or_cidr')->all();
            });

            if (! $this->matchesAnyRule($ip, $rules)) {
                Log::warning('IP blokeret af whitelist', ['ip' => $ip, 'path' => $request->path()]);
                abort(403, "Adgang nægtet: Din IP ({$ip}) er ikke på listen over godkendte IP-adresser.");
            }
        }

        if ($settings->denmark_only) {
            $country = $this->resolveCountryCode($request, $ip);

            if ($country !== 'DK') {
                Log::warning('IP blokeret pga. landekrav (ikke DK)', [
                    'ip'      => $ip,
                    'country' => $country,
                    'path'    => $request->path(),
                ]);
                abort(403, 'Adgang nægtet: Kun danske IP-adresser (DK) har adgang.');
            }
        }

        return $next($request);
    }

    private function isPrivateOrLoopback(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    private function matchesAnyRule(string $ip, array $rules): bool
    {
        foreach ($rules as $rule) {
            $rule = trim($rule);
            if ($rule === '') {
                continue;
            }

            if (str_contains($rule, '/')) {
                if ($this->ipMatchesCidr($ip, $rule)) {
                    return true;
                }
            } elseif ($ip === $rule) {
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

    private function resolveCountryCode(Request $request, string $ip): ?string
    {
        // Hvis appen ligger bag Cloudflare, kan du bruge CF-IPCountry som hurtig kilde:
        $cfCountry = strtoupper(trim((string) $request->header('CF-IPCountry', '')));
        if (strlen($cfCountry) === 2 && $cfCountry !== 'XX') {
            return $cfCountry;
        }

        return Cache::remember("ip_country_{$ip}", now()->addHours(24), function () use ($ip) {
            try {
                $response = Http::timeout(3)->get("https://ipwho.is/{$ip}");
                if ($response->ok() && $response->json('success') === true) {
                    return strtoupper((string) $response->json('country_code'));
                }
            } catch (\Throwable $e) {
                Log::debug('Geo-IP opslag fejlede', ['ip' => $ip, 'error' => $e->getMessage()]);
            }

            return null;
        });
    }
}