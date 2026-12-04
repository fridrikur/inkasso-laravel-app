<?php

namespace App\Services;

use App\Models\SagActivity;
use App\Models\SagEditRequest;
use App\Models\SagLock;
use App\Models\User;

class SagLockService
{
    public function releaseForSagAndUser(int $sagId, int $userId, bool $respectCoffeeBreak = false): bool
    {
        $query = SagLock::where('sag_id', $sagId)
            ->where('user_id', $userId);

        if ($respectCoffeeBreak) {
            $query->where('currentsag_locked', false);
        }

        $deleted = $query->delete();

        if ($deleted > 0) {
            SagActivity::where('sag_id', $sagId)
                ->where('user_id', $userId)
                ->update([
                    'is_editing' => false,
                ]);

            SagEditRequest::where('sag_id', $sagId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                ]);
        }

        return $deleted > 0;
    }

    public function forceReleaseById(int $lockId, User $admin): bool
    {
        $lock = SagLock::with('user')->find($lockId);

        if (! $lock) {
            return false;
        }

        $sagId = $lock->sag_id;
        $lockedUserId = $lock->user_id;
        $lockedByName = $lock->user?->name ?? "Bruger #{$lockedUserId}";
        $wasCoffeeBreak = (bool) $lock->currentsag_locked;

        $lock->delete();

        SagActivity::where('sag_id', $sagId)
            ->where('user_id', $lockedUserId)
            ->update([
                'is_editing' => false,
            ]);

        SagEditRequest::where('sag_id', $sagId)
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
            ]);

        // Log at $admin har frigivet låsen (tilpas til din log-model/kolonner)
        // ...

        return true;
    }
}