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

    public function unreadForUser($user): int
    {
        if (! $user) {
            return 0;
        }

        $isKreditorOnly = $user->hasRole('Kreditor') && ! $user->hasAnyRole(['Admin', 'Medarbejder']);

        if ($isKreditorOnly && $this->type !== 'klientinformation') {
            return 0;
        }

        if ($this->type === 'historik' && $user->hasRole('Kreditor') && ! $user->hasAnyRole(['Admin', 'Medarbejder'])) {
            return 0;
        }

        $messages = $this->relationLoaded('messages')
            ? $this->messages
            : $this->messages()->with('sender.roles')->get();

        // Regel 1: Hvis der samlet kun findes én besked (eller ingen) i dialogen
        if ($messages->count() <= 1) {
            return 0;
        }

        // Regel 2: Hvis dialogen kun har Admin som afsender (typisk import)
        $senders = $messages->map(fn ($m) => $m->sender)->filter();
        $allMessagesHaveSender = $messages->every(fn ($m) => ! is_null($m->sender_id));
        $onlyAdminSenders = $allMessagesHaveSender
            && $senders->isNotEmpty()
            && $senders->every(function ($sender) {
                if (! method_exists($sender, 'hasRole')) {
                    return false;
                }

                $isAdmin = $sender->hasRole('Admin');
                $hasOtherRole = method_exists($sender, 'hasAnyRole')
                    ? $sender->hasAnyRole(['Medarbejder', 'Kreditor'])
                    : false;

                return $isAdmin && ! $hasOtherRole;
            });

        if ($onlyAdminSenders) {
            return 0;
        }

        return $messages
            ->whereNull('read_at')
            ->filter(function ($message) use ($user) {
                return is_null($message->sender_id) || (int) $message->sender_id !== (int) $user->id;
            })
            ->count();
    }
}