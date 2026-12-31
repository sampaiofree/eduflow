<?php

namespace App\Policies;

use App\Models\School;
use App\Models\User;
use App\Services\LicensingSettings;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;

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
        return $this->view($user, $school) && (! app(SchoolCapabilities::class)->exclusive() || app(SchoolContext::class)->current($user)?->is($school) === true);
    }

    public function manageSchoolAssets(User $user, School $school): bool
    {
        return ! $school->partner_since && $this->update($user, $school);
    }

    public function manageIntegrations(User $user, School $school): bool
    {
        $current = app(SchoolContext::class)->current($user);
        if (! $current?->is($school) || $current->status !== 'active' || ! $this->view($user, $current)) {
            return false;
        }

        return ! $current->requiresIntegrationAccess() || $current->integrations_access;
    }

    public function grantIntegrationAccess(User $user, School $school): bool
    {
        return $user->is_superadmin && $user->status === 'active' && $school->status === 'active'
            && app(SchoolContext::class)->isPlatform() && app(SchoolCapabilities::class)->isLicensed($school);
    }

    public function manageLicensingProducer(User $user, School $school): bool
    {
        return $user->status === 'active' && $user->is_superadmin
            && $school->status === 'active' && app(LicensingSettings::class)->enabled()
            && app(SchoolCapabilities::class)->manageLicensing($user, $school)
            && app(SchoolContext::class)->current($user)?->is($school) === true;
    }

    public function delete(User $user, School $school): bool
    {
        if (! $user->is_superadmin || $user->status !== 'active' || $school->status !== 'active') {
            return false;
        }

        $current = app(SchoolContext::class)->current($user);
        $capabilities = app(SchoolCapabilities::class);

        return $current?->status === 'active' && $capabilities->isOfficial($current) && $capabilities->isLicensed($school);
    }
}
