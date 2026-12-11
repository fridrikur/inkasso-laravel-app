<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;
use Twilio\Rest\Client;

class TwilioService
{
    protected ?Client $client = null;
    protected string $verifySid = '';
    protected string $fromNumber = '';
    public ?string $lastError = null;

    public function __construct(?SettingsService $settings = null)
    {
        $settings ??= app(SettingsService::class);

        $sid              = trim((string) $settings->get('twilio_sid', config('services.twilio.sid', '')));
        $token            = trim((string) $settings->get('twilio_token', config('services.twilio.token', '')));
        $this->verifySid  = trim((string) $settings->get('twilio_verify_sid', config('services.twilio.verify_sid', '')));
        $this->fromNumber = trim((string) $settings->get('twilio_from_number', config('services.twilio.from', '')));

        if ($sid !== '' && $token !== '') {
            $this->client = new Client($sid, $token);
        }
    }

    protected function formatPhone(string $phone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';

        if (str_starts_with($clean, '+')) {
            return $clean;
        }

        if (str_starts_with($clean, '0045')) {
            return '+45' . substr($clean, 4);
        }

        if (strlen($clean) === 11 && str_starts_with($clean, '1')) {
            return '+' . $clean;
        }

        if (str_starts_with($clean, '45') && strlen($clean) > 8) {
            return '+' . $clean;
        }

        return '+45' . ltrim($clean, '0');
    }

    public function sendSms(string $phone, string $message): bool
    {
        $this->lastError = null;

        if (! $this->client) {
            $this->lastError = 'Twilio Account SID eller Auth Token mangler i Systemindstillinger.';
            return false;
        }

        if ($this->fromNumber === '') {
            $this->lastError = 'Twilio Afsendernummer mangler i Systemindstillinger.';
            return false;
        }

        if (trim($phone) === '') {
            $this->lastError = 'Modtagerens telefonnummer mangler.';
            return false;
        }

        try {
            $this->client->messages->create(
                $this->formatPhone($phone),
                [
                    'from' => $this->fromNumber,
                    'body' => $message,
                ]
            );

            return true;
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();
            Log::warning('Twilio sendSms fejlede: ' . $e->getMessage());
            return false;
        }
    }
}