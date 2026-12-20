<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use App\Services\SchoolContext;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function view(User $user, Course $course): bool
    {
        return ! $course->licensing_import_pending && $user->canManageSchool((int) $course->school_id)
            && (! $course->isLicensed() || app(SchoolContext::class)->current($user)?->id === $course->school_id);
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function update(User $user, Course $course): bool
    {
        return $this->view($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return false;
    }
}
