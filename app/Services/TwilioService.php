<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;
use Twilio\Rest\Client;

class TwilioService
{
    protected ?Client $client = null;
    protected string $verifySid = '';
    protected string $fromNumber = '+17406796883';

    public function __construct(?SettingsService $settings = null)
    {
        $settings ??= app(SettingsService::class);

        $sid           = (string) $settings->get('twilio_sid', config('services.twilio.sid', ''));
        $token         = (string) $settings->get('twilio_token', config('services.twilio.token', ''));
        $this->verifySid = (string) $settings->get('twilio_verify_sid', config('services.twilio.verify_sid', ''));

        $configuredFrom = (string) $settings->get('twilio_from_number', config('services.twilio.from', ''));
        $this->fromNumber = trim($configuredFrom) !== '' ? trim($configuredFrom) : '+17406796883';

        if ($sid !== '' && $token !== '') {
            $this->client = new Client($sid, $token);
        }
    }

    protected function formatDanishPhone(string $phone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';

        if (str_starts_with($clean, '+')) {
            return $clean;
        }

        if (str_starts_with($clean, '0045')) {
            return '+45' . substr($clean, 4);
        }

        // US/Canada nummer indtastet uden + (1 + 10 cifre = 11 cifre)
        if (strlen($clean) === 11 && str_starts_with($clean, '1')) {
            return '+' . $clean;
        }

        if (str_starts_with($clean, '45') && strlen($clean) > 8) {
            return '+' . $clean;
        }

        return '+45' . ltrim($clean, '0');
    }

    /**
     * Send SMS-besked (bruges af 2FA SMS-flow med sessionskode)
     */
    public function sendSms(string $phone, string $message): bool
    {
        if (! $this->client || $this->fromNumber === '' || trim($phone) === '') {
            return false;
        }

        try {
            $this->client->messages->create(
                $this->formatDanishPhone($phone),
                [
                    'from' => $this->fromNumber,
                    'body' => $message,
                ]
            );

            return true;
        } catch (Throwable $e) {
            Log::warning('Twilio sendSms fejlede: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Send 2FA Verifikationskode via Twilio Verify SMS
     */
    public function sendVerificationCode(string $phone): bool
    {
        if (! $this->client || $this->verifySid === '' || trim($phone) === '') {
            return false;
        }

        try {
            $this->client->verify->v2->services($this->verifySid)
                ->verifications
                ->create($this->formatDanishPhone($phone), 'sms', ['locale' => 'da']);

            return true;
        } catch (Throwable $e) {
            Log::warning('Twilio sendVerificationCode fejlede: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Bekræft indtastet 2FA kode via Twilio Verify
     */
    public function checkVerificationCode(string $phone, string $code): bool
    {
        if (! $this->client || $this->verifySid === '' || trim($phone) === '' || trim($code) === '') {
            return false;
        }

        try {
            $verificationCheck = $this->client->verify->v2->services($this->verifySid)
                ->verificationChecks
                ->create([
                    'to'   => $this->formatDanishPhone($phone),
                    'code' => trim($code),
                ]);

            return $verificationCheck->status === 'approved';
        } catch (Throwable $e) {
            Log::warning('Twilio checkVerificationCode fejlede: ' . $e->getMessage());
            return false;
        }
    }
}