<?php

namespace App\Policies;

use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicensingContext;
use App\Services\LicensingSettings;
use App\Services\SchoolCapabilities;

class SchoolLicensePolicy
{
    public function view(User $user, SchoolLicense $license): bool
    {
        return app(LicensingContext::class)->allows($user, $license->licensee_school_id);
    }

    public function supervise(User $user, SchoolLicense $license): bool
    {
        if (app(SchoolCapabilities::class)->exclusive()) {
            return app(SchoolCapabilities::class)->manageLicensing($user, $license->producer);
        }

        return app(LicensingContext::class)->allows($user, $license->producer_school_id) && app(LicensingSettings::class)->producerEnabled($license->producer) && app(SchoolCapabilities::class)->manageLicensing($user, $license->producer);
    }
}
