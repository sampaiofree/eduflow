<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class LicensingSettings
{
    public function enabled(): bool
    {
        return config('eduflow.licensing.enabled') === true;
    }

    public function producerEnabled(School $school): bool
    {
        return $this->enabled() && $school->status === 'active' && $school->licensing_producer_enabled
            && (! app(SchoolCapabilities::class)->exclusive() || app(SchoolCapabilities::class)->isOfficial($school));
    }

    public function allowsNewSales(School $producer): bool
    {
        return $this->producerEnabled($producer) && config('eduflow.licensing.sales_enabled') === true;
    }

    public function allowsBuyer(string $email): bool
    {
        $configured = config('eduflow.licensing.pilot_emails');
        if ($configured === null) {
            return true;
        }

        $emails = array_map(fn (string $address): string => mb_strtolower(trim($address)), explode(',', (string) $configured));

        return in_array(mb_strtolower(trim($email)), $emails, true);
    }

    public function allowsImports(School $producer): bool
    {
        return $this->producerEnabled($producer) && config('eduflow.licensing.imports_enabled') === true;
    }

    /**
     * Admission control for new licensed enrollments. An admitted enrollment still requires the credit debit.
     */
    public function allowsNewLicensedEnrollments(): bool
    {
        return $this->enabled() && config('eduflow.licensing.enrollments_enabled') === true;
    }

    public function setProducerEnabled(School $school, bool $enabled): void
    {
        Gate::authorize('manageLicensingProducer', $school);

        $changed = DB::transaction(function () use ($school, $enabled): bool {
            $current = School::lockForUpdate()->findOrFail($school->id);
            Gate::authorize('manageLicensingProducer', $current);

            if ($current->licensing_producer_enabled === $enabled) {
                return false;
            }

            $current->forceFill(['licensing_producer_enabled' => $enabled])->save();

            return true;
        }, 3);

        if ($changed) {
            Log::info('Habilitação de produtora de licenciamento alterada', [
                'school_id' => $school->id, 'user_id' => auth()->id(), 'enabled' => $enabled,
            ]);
        }
    }
}
