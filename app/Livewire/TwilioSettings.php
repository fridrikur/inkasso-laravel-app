<?php

namespace App\Livewire\Admin;

use App\Services\SettingsService;
use Exception;
use Livewire\Component;
use Twilio\Rest\Client;

class TwilioSettings extends Component
{
    public string $twilio_sid = '';
    public string $twilio_token = '';
    public string $twilio_verify_sid = '';
    public string $test_phone = '';

    public function mount(SettingsService $settings): void
    {
        $this->twilio_sid        = (string) $settings->get('twilio_sid', '');
        $this->twilio_token      = (string) $settings->get('twilio_token', '');
        $this->twilio_verify_sid = (string) $settings->get('twilio_verify_sid', '');
    }

    public function save(SettingsService $settings): void
    {
        $this->validate([
            'twilio_sid'        => ['required', 'string', 'starts_with:AC'],
            'twilio_token'      => ['required', 'string'],
            'twilio_verify_sid' => ['nullable', 'string', 'starts_with:VA'],
        ], [
            'twilio_sid.starts_with'        => 'Twilio Account SID skal starte med AC.',
            'twilio_verify_sid.starts_with' => 'Verify Service SID skal starte med VA.',
        ]);

        $settings->set('twilio_sid', trim($this->twilio_sid));
        $settings->set('twilio_token', trim($this->twilio_token));
        $settings->set('twilio_verify_sid', trim($this->twilio_verify_sid));

        $this->dispatch('toast', [
            'message' => 'Twilio indstillingerne blev gemt!',
            'type'    => 'success',
        ]);
    }

    public function testConnection(): void
    {
        $this->validate([
            'test_phone'        => ['required', 'string', 'min:8'],
            'twilio_sid'        => ['required', 'string', 'starts_with:AC'],
            'twilio_token'      => ['required', 'string'],
            'twilio_verify_sid' => ['required', 'string', 'starts_with:VA'],
        ], [
            'twilio_verify_sid.required' => 'Indtast og gem et Verify Service SID (VA...) for at sende test-SMS.',
        ]);

        try {
            $client = new Client(trim($this->twilio_sid), trim($this->twilio_token));
            $phone  = preg_replace('/[^\d+]/', '', trim($this->test_phone)) ?? '';
            $to     = str_starts_with($phone, '+') ? $phone : '+45' . ltrim($phone, '0');

            $client->verify->v2->services(trim($this->twilio_verify_sid))
                ->verifications
                ->create($to, 'sms', ['locale' => 'da']);

            $this->dispatch('toast', [
                'message' => 'Test-SMS sendt til ' . $to,
                'type'    => 'success',
            ]);
        } catch (Exception $e) {
            $this->dispatch('toast', [
                'message' => 'Twilio fejl: ' . $e->getMessage(),
                'type'    => 'error',
            ]);
        }
    }

    public function render()
    {
        return view('livewire.admin.twilio-settings');
    }
}