<?php

namespace App\Policies;

use App\Models\School;
use App\Models\User;

class SchoolPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, School $school): bool
    {
        return $user->canManageSchool($school->id);
    }

    public function create(User $user): bool
    {
        return $user->status === 'active' && $user->is_superadmin;
    }

    public function update(User $user, School $school): bool
    {
        return $this->view($user, $school);
    }

    public function delete(User $user, School $school): bool
    {
        return false;
    }
}
