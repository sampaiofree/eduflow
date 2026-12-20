<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use App\Services\SchoolCapabilities;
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
            && ((! app(SchoolCapabilities::class)->exclusive() && ! $course->isLicensed()) || app(SchoolContext::class)->current($user)?->id === $course->school_id);
    }

    public function create(User $user): bool
    {
        $school = app(SchoolContext::class)->current($user);

        return app(SchoolCapabilities::class)->exclusive() ? ($school !== null && app(SchoolCapabilities::class)->createOriginal($user, $school)) : $user->status === 'active';
    }

    public function update(User $user, Course $course): bool
    {
        $capabilities = app(SchoolCapabilities::class);

        return $this->view($user, $course) && (! $capabilities->exclusive() || ($course->school->status === 'active'
            && (! $capabilities->isLicensed($course->school) || $course->isLicensed())));
    }

    public function delete(User $user, Course $course): bool
    {
        return false;
    }
}
