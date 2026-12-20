<?php

namespace App\Policies;

use App\Models\CourseLicense;
use App\Models\User;
use App\Services\LicensingContext;

class CourseLicensePolicy
{
    public function view(User $user, CourseLicense $license): bool
    {
        return app(LicensingContext::class)->allows($user, $license->licensee_school_id);
    }
}
