<?php

namespace App\Livewire\Users;

use App\Models\User;
use App\Models\Kreditorer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Attributes\Url;

class CreateUser extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?int $kreditor_id = null;

    public string $mobil = '';

    #[Url]
    public string $role = 'Medarbejder';

    protected function rules(): array
    {
        $isKreditor = $this->role === 'Kreditor';

        $rules = [
            'role' => [
                'required',
                Rule::in([
                    'Admin',
                    'Medarbejder',
                    'Kreditor',
                ]),
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'unique:users,email',
            ],

            'mobil' => [
                $isKreditor ? 'required' : 'nullable',
                'string',
                'min:8',
                'max:25',
            ],

            'password' => [
                'required',
                'min:8',
                'same:password_confirmation',
            ],
        ];

        if ($isKreditor) {
            $rules['kreditor_id'] = [
                'required',
                'exists:kreditors,id',
            ];
        }

        return $rules;
    }

    public function save()
    {
        $validated = $this->validate();

        $normalizedMobil = null;
        if (filled($validated['mobil'] ?? null)) {
            $digits = preg_replace('/[^\d+]/', '', (string) $validated['mobil']);
            if ($digits) {
                $normalizedMobil = (! str_starts_with($digits, '+') && strlen($digits) === 8)
                    ? '+45' . $digits
                    : $digits;
            }
        }

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'mobil'    => $normalizedMobil,
            'password' => Hash::make($validated['password']),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Assign role
        |--------------------------------------------------------------------------
        */

        $user->assignRole($validated['role']);

        /*
        |--------------------------------------------------------------------------
        | Kreditor users
        |--------------------------------------------------------------------------
        */

        if (
            $validated['role'] === 'Kreditor'
            && !empty($validated['kreditor_id'])
        ) {
            $user->kreditorer()->sync([
                $validated['kreditor_id'],
            ]);
        }

        session()->flash(
            'success',
            'Brugeren blev oprettet.'
        );

        return redirect()->route('users.manage-users');
    }

    public function render()
    {
        return view('livewire.users.create-user', [
            'kreditorer' => Kreditorer::orderBy('navn')->get(),
        ]);
    }
}