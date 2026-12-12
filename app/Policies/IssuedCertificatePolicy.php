<?php

namespace App\Policies;

use App\Models\IssuedCertificate;
use App\Models\User;
use App\Services\SchoolContext;

class IssuedCertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active' && app(SchoolContext::class)->current($user) !== null;
    }

    public function view(User $user, IssuedCertificate $certificate): bool
    {
        return app(SchoolContext::class)->current($user)?->id === $certificate->school_id
            && $user->canManageSchool($certificate->school_id);
    }

    public function update(User $user, IssuedCertificate $certificate): bool
    {
        return $this->view($user, $certificate);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, IssuedCertificate $certificate): bool
    {
        return $certificate->isFinalized() && $this->view($user, $certificate);
    }
}
