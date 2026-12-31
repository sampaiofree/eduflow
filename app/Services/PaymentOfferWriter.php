<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentOfferWriter
{
    public function save(School $school, array $input, ?int $id = null): PaymentOfferMapping
    {
        $this->authorize($school);

        return DB::transaction(function () use ($school, $input, $id): PaymentOfferMapping {
            School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            $mapping = $id === null ? new PaymentOfferMapping : PaymentOfferMapping::where('school_id', $school->id)->lockForUpdate()->findOrFail($id);
            if ($mapping->purpose === 'licensing' && app(SchoolCapabilities::class)->exclusive()) {
                abort_unless(app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $school), 403);
            }
            $input['purpose'] ??= 'enrollment';
            $connection = $input['connection_id'] ?? $mapping->connection_id;
            if ($connection !== null) {
                abort_unless($school->partner_since && $input['purpose'] === 'enrollment' && $school->enrollmentWebhooks()->where('provider', 'kavoo')->whereKey($connection)->exists() && (! $mapping->exists || $mapping->connection_id === $connection), 403);
                $input['identification_strategy'] = 'product_offer';
                $mapping->connection_id = $connection;
            }
            $input['external_product_id'] = ($input['external_product_id'] ?? null) === '' ? null : ($input['external_product_id'] ?? null);
            if (($input['identification_strategy'] ?? null) === 'offer_only') {
                $input['external_product_id'] = null;
            }
            $data = Validator::make($input, [
                'identification_strategy' => ['sometimes', Rule::in(array_keys(EnrollmentWebhook::IDENTIFICATION_STRATEGIES))],
                'external_product_id' => ['required_if:identification_strategy,product_offer', 'nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
                'external_offer_id' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/', Rule::unique('payment_offer_mappings')->where('school_id', $school->id)->where('external_product_id', $input['external_product_id'])->ignore($mapping->id)],
                'payment_platform' => 'nullable|string|max:255',
                'purpose' => 'required|in:enrollment,licensing',
                'course_id' => 'required_if:purpose,enrollment|nullable|integer', 'plan_id' => 'required_if:purpose,enrollment|nullable|integer',
                'licensing_package_id' => 'required_if:purpose,licensing|nullable|integer',
            ])->validate();
            if ($data['external_product_id'] !== null && ! app(EnrollmentWebhookPayload::class)->compatible('external_product_id', $data['external_product_id'])) {
                throw ValidationException::withMessages(['external_product_id' => 'Informe o ID exato do produto, sem espaços nas extremidades.']);
            }
            if (! app(EnrollmentWebhookPayload::class)->compatible('external_offer_id', $data['external_offer_id'])) {
                throw ValidationException::withMessages(['external_offer_id' => 'Informe o código exato, sem espaços nas extremidades.']);
            }
            if ($data['purpose'] === 'licensing') {
                abort_unless(app(LicensingSettings::class)->producerEnabled($school) && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $school), 403);
                $package = LicensingPackage::whereHas('offer', fn ($query) => $query->where('producer_school_id', $school->id))->where('is_free', false)->findOrFail($data['licensing_package_id']);
                if (Enrollment::where('school_id', $school->id)->where('external_product_id', $data['external_product_id'])->where('external_offer_id', $data['external_offer_id'])->exists()) {
                    throw ValidationException::withMessages(['external_offer_id' => 'Este código já concedeu matrículas. Preserve sua finalidade.']);
                }
                $this->assertIdentityChange($mapping, $data, $package->id);
                $mapping->forceFill(['school_id' => $school->id, 'external_product_id' => $data['external_product_id'], 'external_offer_id' => $data['external_offer_id'], 'purpose' => 'licensing', 'plan_id' => null, 'licensing_package_id' => $package->id, 'payment_platform' => $data['payment_platform'] ?? null])->save();

                return $mapping;
            }
            $this->assertIdentityChange($mapping, $data, null);
            $plan = Plan::where('school_id', $school->id)->where('course_id', $data['course_id'])->when(! $connection, fn ($query) => $query->where('status', 'active'))
                ->whereHas('course', fn ($query) => $query->where('school_id', $school->id)->when($connection, fn ($q) => $q->where('status', '!=', 'archived')->where('licensing_import_pending', false), fn ($q) => $q->publiclyVisible()))->sharedLock()->find($data['plan_id']);
            if (! $plan) {
                throw ValidationException::withMessages(['plan_id' => 'Selecione um plano ativo de um curso publicado desta escola.']);
            }
            if ($plan->checkout_mode === 'pix') {
                throw ValidationException::withMessages(['plan_id' => 'Planos com Pix manual não aceitam vínculos de matrícula automática.']);
            }
            $used = Enrollment::where('school_id', $school->id)->where('external_product_id', $data['external_product_id'])->where('external_offer_id', $data['external_offer_id'])->where('plan_id', '!=', $plan->id)->exists();
            $changesUsed = $mapping->exists && ($mapping->external_product_id !== $data['external_product_id'] || $mapping->external_offer_id !== $data['external_offer_id'] || $mapping->plan_id !== $plan->id)
                && Enrollment::where('school_id', $school->id)->where('external_product_id', $mapping->external_product_id)->where('external_offer_id', $mapping->external_offer_id)->exists();
            if ($used || $changesUsed) {
                throw ValidationException::withMessages(['external_offer_id' => 'Esta oferta já foi utilizada. Preserve o código e o plano para proteger as matrículas anteriores.']);
            }
            $mapping->forceFill(['school_id' => $school->id, 'external_product_id' => $data['external_product_id'], 'external_offer_id' => $data['external_offer_id'], 'plan_id' => $plan->id, 'purpose' => 'enrollment', 'licensing_package_id' => null, 'payment_platform' => $data['payment_platform'] ?? null])->save();

            return $mapping;
        }, 3);
    }

    public function delete(School $school, int $id): void
    {
        $this->authorize($school);
        DB::transaction(function () use ($school, $id): void {
            School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            $mapping = PaymentOfferMapping::where('school_id', $school->id)->findOrFail($id);
            if ($mapping->purpose === 'licensing' && app(SchoolCapabilities::class)->exclusive()) {
                abort_unless(app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $school), 403);
            }
            if ($mapping->purpose === 'licensing' && ($mapping->licensingPackage?->published_at || DB::table('licensing_order_items')->where('package_id', $mapping->licensing_package_id)->exists())) {
                throw ValidationException::withMessages(['offer' => 'Preserve o vínculo histórico do pacote.']);
            }
            $mapping->delete();
        }, 3);
    }

    private function assertIdentityChange(PaymentOfferMapping $mapping, array $data, ?int $packageId): void
    {
        if (! $mapping->exists) {
            return;
        }
        $changed = $mapping->purpose !== $data['purpose'] || $mapping->external_product_id !== $data['external_product_id'] || $mapping->external_offer_id !== $data['external_offer_id'] || $mapping->licensing_package_id !== $packageId;
        if ($changed && (($mapping->purpose === 'licensing' && ($mapping->licensingPackage?->published_at || DB::table('licensing_order_items')->where('package_id', $mapping->licensing_package_id)->exists())) || Enrollment::where('school_id', $mapping->school_id)->where('external_product_id', $mapping->external_product_id)->where('external_offer_id', $mapping->external_offer_id)->exists())) {
            throw ValidationException::withMessages(['external_offer_id' => 'Preserve a finalidade e identificação de ofertas já utilizadas.']);
        }
    }

    private function authorize(School $school): void
    {
        abort_unless(Gate::allows('manageIntegrations', $school), 403);
    }
}
