<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, Plan $record): bool
    {
        return $user->canManageSchool((int) $record->school_id) && app(CoursePolicy::class)->view($user, $record->course);
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function update(User $user, Plan $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Plan $record): bool
    {
        return $this->view($user, $record);
    }
}
