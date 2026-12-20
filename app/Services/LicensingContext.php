<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LicensingContext
{
    public function __construct(private SchoolContext $context, private LicensingSettings $settings) {}

    public function school(): School
    {
        abort_unless($this->settings->enabled(), 404);
        $school = $this->context->requireCurrent();
        abort_unless($school->status === 'active' && auth()->user()?->canManageSchool($school->id), 403);

        return $school;
    }

    public function allows(User $user, int $schoolId): bool
    {
        $school = $this->context->current($user);

        return $this->settings->enabled() && $school?->id === $schoolId && $school->status === 'active' && $user->canManageSchool($schoolId);
    }

    public function producer(): School
    {
        $school = $this->school();
        abort_unless($this->settings->producerEnabled($school), 403);

        return $school;
    }

    public function purchased(): Builder
    {
        return SchoolLicense::where('licensee_school_id', $this->school()->id);
    }

    public function sold(): Builder
    {
        return SchoolLicense::where('producer_school_id', $this->producer()->id);
    }
}
