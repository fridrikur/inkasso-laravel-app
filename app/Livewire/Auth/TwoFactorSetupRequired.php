<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\SettingsService;
use App\Services\TwilioService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Laravel\Fortify\TwoFactorAuthenticationProvider;
use Livewire\Component;

class TwoFactorSetupRequired extends Component
{
    public User $user;

    public string $code = '';
    public string $phone = '';
    public string $providerType = 'totp';
    public bool $smsSent = false;

    /**
     * Plain TOTP secret used by this component to render QR and verify TOTP.
     */
    public ?string $twoFactorSecret = null;

    public function mount(SettingsService $settings)
    {
        $userId = session('2fa_setup_user_id');

        abort_unless($userId, 403);

        $this->user = User::findOrFail($userId);

        /*
        |--------------------------------------------------------------------------
        | 2FA disabled
        |--------------------------------------------------------------------------
        */

        if (! (bool) $settings->get('enable_2fa', true)) {
            return $this->completeLogin();
        }

        $this->providerType = $settings->get(
            'two_factor_provider',
            'totp'
        );

        /*
        |--------------------------------------------------------------------------
        | TOTP
        |--------------------------------------------------------------------------
        */

        if ($this->providerType === 'totp') {
            $this->prepareTotp();
        } else {
            /*
            |--------------------------------------------------------------------------
            | Twilio
            |--------------------------------------------------------------------------
            */

            $this->phone = $this->user->mobil
                ?? $this->user->tlf
                ?? '';
        }
    }

    /**
     * Prepare a valid TOTP secret and store it encrypted in the database.
     */
    protected function prepareTotp(): void
    {
        $provider = app(TwoFactorAuthenticationProvider::class);
        $plainSecret = null;

        if (! empty($this->user->two_factor_secret)) {
            try {
                $plainSecret = Crypt::decryptString($this->user->two_factor_secret);
            } catch (DecryptException $e) {
                $plainSecret = null;
            }
        }

        if (blank($plainSecret)) {
            $plainSecret = $provider->generateSecretKey();

            $this->user->forceFill([
                'two_factor_secret'         => Crypt::encryptString($plainSecret),
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at'   => null,
            ])->save();

            $this->user->refresh();
        }

        $this->twoFactorSecret = $plainSecret;
    }

    /*
    |--------------------------------------------------------------------------
    | SMS
    |--------------------------------------------------------------------------
    */

    public function sendSmsCode()
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:8', 'max:25'],
        ]);

        $normalizedPhone = $this->normalizePhoneNumber($this->phone);

        if (blank($normalizedPhone)) {
            $this->addError('phone', 'Indtast et gyldigt telefonnummer.');
            return;
        }

        $this->phone = $normalizedPhone;

        if ($this->user->mobil !== $normalizedPhone) {
            $this->user->forceFill([
                'mobil' => $normalizedPhone,
            ])->save();
            $this->user->refresh();
        }

        $smsCode = random_int(100000, 999999);
        $twilio = app(TwilioService::class);

        try {
            $sent = $twilio->sendSms(
                $normalizedPhone,
                "Din verifikationskode til 2FA-opsætning er: {$smsCode}"
            );

            if (! $sent) {
                $this->addError(
                    'phone',
                    $twilio->lastError ?? 'SMS-koden kunne ikke sendes. Kontrollér telefonnummeret og Twilio-loggen.'
                );
                return;
            }
        } catch (\Throwable $e) {
            report($e);
            $this->addError('phone', 'Der opstod en fejl under afsendelse af SMS.');
            return;
        }

        session([
            '2fa_setup_sms_code' => $smsCode,
        ]);

        $this->smsSent = true;

        $this->dispatch(
            'toast',
            message: 'Verifikationskode sendt på SMS!',
            type: 'success'
        );
    }

    private function normalizePhoneNumber(string $rawPhone): ?string
    {
        $cleaned = preg_replace('/[^\d+]/', '', trim($rawPhone));
        if (! $cleaned) {
            return null;
        }

        if (str_starts_with($cleaned, '+')) {
            return $cleaned;
        }

        if (str_starts_with($cleaned, '0045')) {
            return '+45' . substr($cleaned, 4);
        }

        if (strlen($cleaned) === 11 && str_starts_with($cleaned, '1')) {
            return '+' . $cleaned;
        }

        if (strlen($cleaned) === 8) {
            return '+45' . $cleaned;
        }

        return $cleaned;
    }

    /*
    |--------------------------------------------------------------------------
    | Confirm
    |--------------------------------------------------------------------------
    */

    public function confirm(
        TwoFactorAuthenticationProvider $provider
    ) {
        $this->validate([
            'code' => 'required|string',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Twilio
        |--------------------------------------------------------------------------
        */

        if ($this->providerType === 'twilio') {
            $sessionCode = session('2fa_setup_sms_code');

            if (
                ! $sessionCode ||
                (string) $this->code !== (string) $sessionCode
            ) {
                $this->addError(
                    'code',
                    'Ugyldig SMS-verifikationskode.'
                );

                return;
            }

            session()->forget('2fa_setup_sms_code');
        }

        /*
        |--------------------------------------------------------------------------
        | TOTP
        |--------------------------------------------------------------------------
        */

        else {
            if (blank($this->twoFactorSecret)) {
                $this->addError(
                    'code',
                    '2FA-nøglen kunne ikke indlæses.'
                );

                return;
            }

            if (! $provider->verify($this->twoFactorSecret, $this->code)) {
                $this->addError(
                    'code',
                    'Ugyldig godkendelseskode fra din app.'
                );

                return;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Mark 2FA as confirmed
        |--------------------------------------------------------------------------
        */

        $this->user->forceFill([
            'two_factor_confirmed_at' => Carbon::now(),
        ])->save();

        return $this->completeLogin();
    }

    /*
    |--------------------------------------------------------------------------
    | Complete login
    |--------------------------------------------------------------------------
    */

    private function completeLogin()
    {
        Auth::login($this->user);

        session()->forget([
            '2fa_setup_user_id',
            '2fa_setup_sms_code',
        ]);

        return redirect()->route(
            $this->user->dashboardRoute()
        );
    }

    public function render()
    {
        return view(
            'livewire.auth.two-factor-setup-required'
        );
    }
}