<?php

namespace App\Policies;

use App\Models\LicensingOffer;
use App\Models\User;
use App\Services\LicensingContext;
use App\Services\LicensingSettings;

class LicensingOfferPolicy
{
    public function view(User $user, LicensingOffer $offer): bool
    {
        return app(LicensingContext::class)->allows($user, $offer->producer_school_id) && app(LicensingSettings::class)->producerEnabled($offer->producer);
    }

    public function update(User $user, LicensingOffer $offer): bool
    {
        return $this->view($user, $offer);
    }
}
