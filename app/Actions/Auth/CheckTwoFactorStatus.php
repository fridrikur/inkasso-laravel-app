<?php

namespace App\Actions\Auth;

use App\Services\SettingsService;
use App\Services\TwilioService;
use Illuminate\Http\Request;

class CheckTwoFactorStatus
{
    public function handle(Request $request, $next)
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $settings = app(SettingsService::class);

        // 1. Tjek om 2FA er slået til i Systemindstillinger
        $globalTwoFactorEnabled = (bool) $settings->get('enable_2fa', false);

        // 2. Tjek om brugerens rolle kræver 2FA ($user->requiresTwoFactor())
        $roleRequiresTwoFactor = $user->requiresTwoFactor();

        // 2FA udføres kun hvis både global 2FA er aktiv og rollen kræver det
        if ($globalTwoFactorEnabled && $roleRequiresTwoFactor) {
            $providerType = (string) $settings->get('two_factor_provider', 'totp');

            // SCENARIE A: Brugeren mangler at opsætte sin 2FA (QR-kode eller SMS)
            if (! $user->hasConfiguredTwoFactor()) {
                session(['2fa_setup_user_id' => $user->id]);

                // Log ud fra den midlertidige Fortify-session
                auth()->guard('web')->logout();

                return redirect()->route('two-factor.setup-required');
            }

            // SCENARIE B: Brugeren har allerede opsat sin 2FA -> Kræv verifikationskode
            if ($providerType === 'twilio') {
                $phone = trim((string) ($user->mobil ?? $user->tlf ?? ''));

                if ($phone === '') {
                    session(['2fa_setup_user_id' => $user->id]);
                    auth()->guard('web')->logout();

                    return redirect()->route('two-factor.setup-required');
                }

                $loginCode = random_int(100000, 999999);
                session([
                    '2fa_login_sms_code' => $loginCode,
                    '2fa_twilio_sent'    => true,
                ]);

                app(TwilioService::class)->sendSms(
                    $phone,
                    "Din engangskode til login er: {$loginCode}"
                );
            }

            session(['2fa_user_id' => $user->id]);

            // Log ud fra den midlertidige Fortify-session indtil koden er indtastet
            auth()->guard('web')->logout();

            return redirect()->route('two-factor.login');
        }

        // Hvis 2FA ikke kræves for denne rolle eller er slået fra globalt -> log ind direkte
        return $next($request);
    }
}