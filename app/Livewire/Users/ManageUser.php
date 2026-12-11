<?php

namespace App\Livewire\Users;

use App\Models\User;
use App\Models\Kreditorer;
use Livewire\Component;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;

class ManageUser extends Component
{
    public User $user;

    // Modaler
    public bool $showEditModal = false;
    public bool $showPasswordModal = false;
    public bool $showDeleteModal = false;

    // Form felter (Edit Stamdata)
    public string $name = '';
    public string $email = '';
    public ?string $mobil = null;
    public string $selectedRole = 'Medarbejder';
    public ?int $assignedKreditorId = null;
    public ?string $expectedIp = null;

    // Form felter (Password)
    public string $newPassword = '';
    public string $newPassword_confirmation = '';

    public bool $showResetTwoFactorModal = false;

    public function mount($user)
    {
        abort_unless(auth()->user()?->hasRole('Admin'), 403);

        $userId = $user instanceof User ? $user->id : $user;
        $this->user = User::withTrashed()->findOrFail($userId);

        $this->loadRelations();
    }

    protected function loadRelations(): void
    {
        // Tving relationen til at friske sig op fra databasen
        $this->user->unsetRelation('roles');
        $this->user->unsetRelation('kreditorer');
        $this->user->load(['roles', 'kreditorer']);
    }

    public function render()
    {
        return view('livewire.users.manage-user', [
            'allRoles' => Role::orderBy('name')->get(),
            'allKreditorer' => Kreditorer::orderBy('navn')->get(),
            // Tjek direkte om brugeren modtager notifikationer
            'isNotified' => DB::table('notifybrugere')->where('brugerID', $this->user->id)->exists(),
        ]);
    }

    // Skifter notifikationer on/off direkte via switchen i containeren
    public function toggleNotifications(): void
    {
        $exists = DB::table('notifybrugere')->where('brugerID', $this->user->id)->exists();

        if ($exists) {
            DB::table('notifybrugere')->where('brugerID', $this->user->id)->delete();
            $msg = 'Notifikationer om nye sager er slået fra.';
        } else {
            DB::table('notifybrugere')->insert(['brugerID' => $this->user->id]);
            $msg = 'Notifikationer om nye sager er slået til.';
        }

        $this->dispatch('toast', ['message' => $msg, 'type' => 'success']);
    }

    public function openEditModal(): void
    {
        $this->name = $this->user->name;
        $this->email = $this->user->email;
        $this->mobil = $this->user->mobil;
        // Hent den faktiske rolle fra databasen via relationen
        $this->selectedRole = $this->user->roles->first()?->name ?? 'Medarbejder';
        $this->assignedKreditorId = $this->user->kreditorer->first()?->id;
        $this->expectedIp = $this->user->expected_ip;

        $this->showEditModal = true;
    }

    public function saveStamdata(): void
    {
        if ($this->user->id === 1 && $this->selectedRole !== 'Admin') {
            $this->dispatch('toast', [
                'message' => 'Rollen for systemets primære administrator (Bruger #1) kan ikke ændres.',
                'type'    => 'error'
            ]);
            $this->selectedRole = 'Admin';
            return;
        }

        $isAdmin = auth()->user()?->hasRole('Admin') ?? false;

        $this->expectedIp = trim((string) $this->expectedIp) !== '' ? trim((string) $this->expectedIp) : null;

        if ($isAdmin) {
            $this->mobil = trim((string) $this->mobil) !== '' ? trim((string) $this->mobil) : null;
        }

        $rules = [
            'name'         => 'required|string|max:255',
            'email'        => 'required|email|max:255|unique:users,email,' . $this->user->id,
            'selectedRole' => 'required|string',
            'expectedIp'   => 'nullable|ip',
        ];

        if ($isAdmin) {
            $rules['mobil'] = 'nullable|string|min:8|max:25';
        }

        $this->validate($rules, [
            'expectedIp.ip' => 'Indtast en gyldig IPv4- eller IPv6-adresse (f.eks. 85.218.219.70).',
            'mobil.min'     => 'Mobilnummeret skal være på mindst 8 tegn.',
            'mobil.max'     => 'Mobilnummeret må højst være på 25 tegn.',
        ]);

        $updateData = [
            'name'        => $this->name,
            'email'       => $this->email,
            'expected_ip' => $this->expectedIp,
        ];

        if ($isAdmin) {
            $updateData['mobil'] = $this->normalizePhoneNumber($this->mobil);
        }

        $this->user->update($updateData);

        if (method_exists($this->user, 'syncRoles')) {
            $this->user->syncRoles([$this->selectedRole]);
        }

        if ($this->selectedRole === 'Kreditor' && $this->assignedKreditorId) {
            $this->user->kreditorer()->sync([$this->assignedKreditorId]);
        } else {
            $this->user->kreditorer()->detach();
        }

        if ($this->selectedRole !== 'Medarbejder') {
            DB::table('notifybrugere')->where('brugerID', $this->user->id)->delete();
        }

        $this->showEditModal = false;
        $this->loadRelations();

        $this->dispatch('toast', ['message' => 'Brugeroplysninger opdateret.', 'type' => 'success']);
    }

    private function normalizePhoneNumber(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        if (method_exists($this->user, 'mfaPhone')) {
            $clone = clone $this->user;
            $clone->mobil = $raw;
            return $clone->mfaPhone();
        }

        $digits = preg_replace('/[^\d+]/', '', (string) $raw);
        if (! $digits) {
            return null;
        }

        if (! str_starts_with($digits, '+') && strlen($digits) === 8) {
            return '+45' . $digits;
        }

        return $digits;
    }

    public function adoptLastLoginIp(): void
    {
        if (! $this->user->last_login_ip) {
            return;
        }

        $this->user->update([
            'expected_ip' => $this->user->last_login_ip,
        ]);

        $this->user->refresh();
        $this->dispatch('toast', [
            'message' => "Tilknyttet IP opdateret til {$this->user->last_login_ip}.",
            'type'    => 'success',
        ]);
    }

    // =========================================================================
    // NULSTIL / SKIFT ADGANGSKODE
    // =========================================================================
    public function openPasswordModal(): void
    {
        $this->reset(['newPassword', 'newPassword_confirmation']);
        $this->showPasswordModal = true;
    }

    public function updatePassword(): void
    {
        $this->validate([
            'newPassword' => 'required|string|min:8|confirmed',
        ], [
            'newPassword.confirmed' => 'Adgangskoderne er ikke ens.',
            'newPassword.min'       => 'Adgangskoden skal være på mindst 8 tegn.',
        ]);

        $this->user->update([
            'password' => Hash::make($this->newPassword),
        ]);

        $this->showPasswordModal = false;
        $this->dispatch('toast', ['message' => 'Adgangskoden er blevet ændret.', 'type' => 'success']);
    }

    // =========================================================================
    // SOFT-DELETE MODAL LOGIK & GENSKAB (RESTORE)
    // =========================================================================
    public function restoreUser(): void
    {
        if ($this->user->trashed()) {
            $this->user->restore();
            $this->loadRelations();

            $this->dispatch('toast', [
                'message' => 'Brugeren er blevet genaktiveret succesfuldt!',
                'type'    => 'success'
            ]);
        }
    }

    // Åbner deaktiveringsmodalen (med sikkerhedstjek)
    public function requestDeactivate(): void
    {
        if ($this->user->id === 1) {
            $this->dispatch('toast', [
                'message' => 'Systemets primære administrator (Bruger #1) kan ikke deaktiveres.',
                'type'    => 'error'
            ]);
            return;
        }

        if ($this->user->id === auth()->id()) {
            $this->dispatch('toast', [
                'message' => 'Du kan ikke deaktivere din egen konto.',
                'type'    => 'error'
            ]);
            return;
        }

        if ($this->user->hasRole('Admin')) {
            $this->dispatch('toast', [
                'message' => 'Brugere med Admin-rollen kan ikke deaktiveres. Skift først brugerens rolle til Medarbejder.',
                'type'    => 'error'
            ]);
            return;
        }

        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
    }

    // Udfører sletningen/deaktiveringen
    public function confirmDelete()
    {
        if ($this->user->id === 1 || $this->user->id === auth()->id() || $this->user->hasRole('Admin')) {
            $this->cancelDelete();
            return;
        }

        $this->user->delete(); // SoftDelete

        $this->dispatch('toast', [
            'message' => 'Brugeren er blevet deaktiveret.',
            'type'    => 'success'
        ]);

        return redirect()->route('users.index');
    }

    public function openResetTwoFactorModal(): void
    {
        $this->showResetTwoFactorModal = true;
        $this->dispatch('toast', ['message' => 'Åbner 2FA modal', 'type' => 'info']);
    }

    public function closeResetTwoFactorModal(): void
    {
        $this->showResetTwoFactorModal = false;
    }

    public function resetTwoFactor(): void
    {
        $this->user->forceFill([
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at'   => null,
        ])->save();

        $this->user->refresh();
        $this->showResetTwoFactorModal = false;

        $this->dispatch('toast', [
            'message' => "2-faktor godkendelse er nulstillet for {$this->user->name}.",
            'type'    => 'success',
        ]);
    }
}