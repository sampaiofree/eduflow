<?php

namespace App\Services;

use App\Models\Enrollment;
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
            $data = Validator::make($input, [
                'external_offer_id' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/', Rule::unique('payment_offer_mappings')->where('school_id', $school->id)->ignore($mapping->id)],
                'course_id' => 'required|integer', 'plan_id' => 'required|integer',
            ])->validate();
            if (! app(EnrollmentWebhookPayload::class)->compatible('external_offer_id', $data['external_offer_id'])) {
                throw ValidationException::withMessages(['external_offer_id' => 'Informe o código exato, sem espaços nas extremidades.']);
            }
            $plan = Plan::where('school_id', $school->id)->where('course_id', $data['course_id'])->where('status', 'active')
                ->whereHas('course', fn ($query) => $query->where('school_id', $school->id)->publiclyVisible())->sharedLock()->find($data['plan_id']);
            if (! $plan) {
                throw ValidationException::withMessages(['plan_id' => 'Selecione um plano ativo de um curso publicado desta escola.']);
            }
            $used = Enrollment::where('school_id', $school->id)->where('external_offer_id', $data['external_offer_id'])->where('plan_id', '!=', $plan->id)->exists();
            $changesUsed = $mapping->exists && ($mapping->external_offer_id !== $data['external_offer_id'] || $mapping->plan_id !== $plan->id)
                && Enrollment::where('school_id', $school->id)->where('external_offer_id', $mapping->external_offer_id)->exists();
            if ($used || $changesUsed) {
                throw ValidationException::withMessages(['external_offer_id' => 'Esta oferta já foi utilizada. Preserve o código e o plano para proteger as matrículas anteriores.']);
            }
            $mapping->forceFill(['school_id' => $school->id, 'external_offer_id' => $data['external_offer_id'], 'plan_id' => $plan->id])->save();

            return $mapping;
        }, 3);
    }

    public function delete(School $school, int $id): void
    {
        $this->authorize($school);
        DB::transaction(function () use ($school, $id): void {
            School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            PaymentOfferMapping::where('school_id', $school->id)->findOrFail($id)->delete();
        }, 3);
    }

    private function authorize(School $school): void
    {
        Gate::authorize('update', $school);
        abort_unless(app(SchoolContext::class)->requireCurrent()->id === $school->id && $school->status === 'active', 403);
    }
}
