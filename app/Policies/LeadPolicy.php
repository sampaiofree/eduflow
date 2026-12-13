<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;
use App\Services\SchoolContext;

class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active';
    }

    public function delete(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead);
    }

    public function view(User $user, Lead $lead): bool
    {
        return app(SchoolContext::class)->current($user)?->id === $lead->school_id
            && $user->canManageSchool($lead->school_id);
    }
}
