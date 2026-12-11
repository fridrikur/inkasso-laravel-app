<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\SettingsService;
use App\Services\TwilioService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\TwoFactorAuthenticationProvider;
use Livewire\Component;

class TwoFactorLogin extends Component
{
    public string $code = '';
    public string $providerType = 'totp'; // 'totp' eller 'twilio'
    public bool $smsResent = false;
    public ?string $phoneError = null;

    public function mount(SettingsService $settings): void
    {
        $userId = session('2fa_user_id');
        abort_unless($userId, 403);

        $this->providerType = (string) $settings->get('two_factor_provider', 'totp');

        if ($this->providerType === 'twilio') {
            $user = User::findOrFail($userId);
            $phone = method_exists($user, 'mfaPhone')
                ? $user->mfaPhone()
                : ($user->mobil ?? $user->tlf);

            if (blank($phone)) {
                $this->phoneError = 'Der er ikke registreret et telefonnummer til SMS-2FA på brugeren.';
            } elseif (! session()->has('2fa_login_sms_code')) {
                $this->dispatchSmsCode($user, (string) $phone, false);
            }
        }
    }

    public function verify(TwoFactorAuthenticationProvider $fortifyProvider)
    {
        $this->validate([
            'code' => 'required|string',
        ]);

        $userId = session('2fa_user_id');
        abort_unless($userId, 403);

        $user = User::findOrFail($userId);

        // 1. TWILIO SMS GODKENDELSE
        if ($this->providerType === 'twilio') {
            $sessionCode = session('2fa_login_sms_code');

            if ($sessionCode && hash_equals((string) $sessionCode, trim($this->code))) {
                return $this->loginUser($user);
            }

            $this->addError('code', 'Ugyldig SMS-kode.');
            return;
        }

        // 2. AUTHENTICATOR APP (TOTP) GODKENDELSE
        if (blank($user->two_factor_secret)) {
            $this->addError('code', '2FA er ikke opsat for denne bruger.');
            return;
        }

        try {
            $isValid = $fortifyProvider->verify($user->two_factor_secret, $this->code);
        } catch (DecryptException $e) {
            $this->addError('code', '2FA-nøglen kunne ikke dekrypteres. Nulstil 2FA på brugeren og prøv igen.');
            return;
        }

        if ($isValid) {
            return $this->loginUser($user);
        }

        $this->addError('code', 'Ugyldig godkendelseskode fra app.');
    }

    public function resendSms(SettingsService $settings): void
    {
        if ($this->providerType !== 'twilio') {
            return;
        }

        $userId = session('2fa_user_id');
        abort_unless($userId, 403);

        $user = User::findOrFail($userId);
        $phone = method_exists($user, 'mfaPhone')
            ? $user->mfaPhone()
            : ($user->mobil ?? $user->tlf);

        if (blank($phone)) {
            $this->phoneError = 'Der er ikke registreret et telefonnummer til SMS-2FA på brugeren.';
            $this->addError('code', $this->phoneError);
            return;
        }

        $this->phoneError = null;
        $this->dispatchSmsCode($user, (string) $phone, true);
    }

    private function dispatchSmsCode(User $user, string $phone, bool $isResend): void
    {
        $smsCode = random_int(100000, 999999);
        $prefix = $isResend ? 'ny login-kode' : 'login-kode';

        $twilio = app(TwilioService::class);
        $sent = $twilio->sendSms(
            $phone,
            "Din {$prefix} er: {$smsCode}"
        );

        if (! $sent) {
            $this->phoneError = $twilio->lastError ?? 'SMS-koden kunne ikke sendes.';
            $this->smsResent = false;
            return;
        }

        session([
            '2fa_login_sms_code' => $smsCode,
            '2fa_twilio_sent'    => true,
        ]);

        if ($isResend) {
            $this->smsResent = true;
        }
    }

    private function loginUser(User $user)
    {
        Auth::login($user);
        session()->forget(['2fa_user_id', '2fa_login_sms_code', '2fa_twilio_sent']);

        return redirect()->intended(route($user->dashboardRoute()));
    }

    public function render()
    {
        return view('livewire.auth.two-factor-login');
    }
}