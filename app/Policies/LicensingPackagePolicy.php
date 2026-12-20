<?php

namespace App\Policies;

use App\Models\LicensingPackage;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class LicensingPackagePolicy
{
    public function update(User $user, LicensingPackage $package): bool
    {
        return Gate::forUser($user)->allows('update', $package->offer);
    }
}
