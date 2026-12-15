<?php

namespace Modules\Safety\Policies;

use Modules\Core\Models\User;
use Modules\Safety\Models\Inspection;

class InspectionPolicy
{
    public function view(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin') || $inspection->user_id === $user->id;
    }

    public function downloadPdf(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin') || $inspection->user_id === $user->id;
    }

    public function viewPhoto(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin') || $inspection->user_id === $user->id;
    }

    /** CLA-826: only super admins correct the date, and never on an archived inspection. */
    public function correctDate(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin') && ! $inspection->trashed();
    }

    public function delete(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin');
    }

    public function restore(User $user, Inspection $inspection): bool
    {
        return $user->hasRole('super_admin');
    }

    public function forceDelete(User $user, Inspection $inspection): bool
    {
        return false;
    }
}
