<?php

namespace App\Policies;

use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicensingContext;
use App\Services\LicensingSettings;

class SchoolLicensePolicy
{
    public function view(User $user, SchoolLicense $license): bool
    {
        return app(LicensingContext::class)->allows($user, $license->licensee_school_id);
    }

    public function supervise(User $user, SchoolLicense $license): bool
    {
        return app(LicensingContext::class)->allows($user, $license->producer_school_id) && app(LicensingSettings::class)->producerEnabled($license->producer);
    }
}
