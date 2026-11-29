<?php

namespace App\Policies;

use App\Models\Certificate;
use App\Models\User;

class CertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, Certificate $record): bool
    {
        return $user->canManageSchool((int) $record->school_id);
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function update(User $user, Certificate $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Certificate $record): bool
    {
        return $this->view($user, $record);
    }
}
