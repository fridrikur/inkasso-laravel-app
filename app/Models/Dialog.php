<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Dialog extends Model
{
    use HasFactory;

    protected $table = 'dialogs';

    protected $fillable = [
        'sag_id',
        'type', // bogholderi, historik, klientinformation
    ];

    public function sag()
    {
        return $this->belongsTo(Sager::class, 'sag_id');
    }

    public function messages()
    {
        return $this->hasMany(DialogMessage::class);
    }

    public function participants()
    {
        return $this->hasMany(DialogParticipant::class);
    }

    public function unreadForUser($user)
    {
        if (! $user) {
            return 0;
        }

        // Kreditorer ser aldrig interne bogholderi- eller historik-tråde
        if (in_array($this->type, ['bogholderi', 'historik'], true) && $user->hasRole('Kreditor')) {
            return 0;
        }

        if ($this->type === 'bogholderi') {
            return $this->messages()
                ->whereNull('read_at')
                ->whereNotNull('sender_id')
                ->where('sender_id', '!=', $user->id)
                ->count();
        }

        if ($this->type === 'historik') {
            // Samme regler som øvrige dialoger: ignorér system-/import-beskeder uden afsender
            return $this->messages()
                ->whereNull('read_at')
                ->whereNotNull('sender_id')
                ->where('sender_id', '!=', $user->id)
                ->count();
        }

        if ($this->type === 'klientinformation') {
            $isKreditor = $user->hasRole('Kreditor');

            return $this->messages()
                ->whereNull('read_at')
                ->where('sender_id', '!=', $user->id)
                ->whereHas('sender.roles', function ($q) use ($isKreditor) {
                    $isKreditor
                        ? $q->where('name', '!=', 'Kreditor')
                        : $q->where('name', 'Kreditor');
                })
                ->count();
        }

        return 0;
    }
}