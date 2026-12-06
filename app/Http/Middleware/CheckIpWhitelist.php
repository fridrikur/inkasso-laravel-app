<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckIpWhitelist
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(SettingsService::class);
        $whitelistString = trim((string) $settings->get('allowed_ips', ''));

        // Tom liste = ingen IP-begrænsning aktiveret endnu
        if ($whitelistString === '') {
            return $next($request);
        }

        $allowedEntries = preg_split('/[\s,;]+/', $whitelistString) ?: [];
        $allowedEntries = array_values(array_filter(array_map('trim', $allowedEntries)));

        // Hvis listen kun indeholdt skilletegn/tomme værdier, blokér ikke ved et uheld
        if (empty($allowedEntries)) {
            return $next($request);
        }

        $clientIp = (string) $request->ip();

        if (! $this->isIpAllowed($clientIp, $allowedEntries)) {
            Log::warning('Blokeret IP ved CheckIpWhitelist', [
                'ip'   => $clientIp,
                'path' => $request->path(),
                'user' => optional($request->user())->id,
            ]);

            abort(403, "Adgang nægtet: Din IP-adresse ({$clientIp}) er ikke godkendt til at tilgå dette system.");
        }

        return $next($request);
    }

    private function isIpAllowed(string $ip, array $allowedEntries): bool
    {
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach ($allowedEntries as $entry) {
            if (str_contains($entry, '/')) {
                if ($this->ipMatchesCidr($ip, $entry)) {
                    return true;
                }
            } elseif (hash_equals($entry, $ip)) {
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

        $maxBits = strlen($ipBin) * 8;
        $prefixLen = (int) $bits;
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