<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PartnerSales
{
    public function revision(Course $course): string
    {
        $plans = $course->plans->where('checkout_mode', 'external')->sortBy('id')->map(fn ($plan) => $plan->only(['id', 'name', 'certificate_hours', 'price_cents', 'checkout_url', 'status', 'upsell_plan_id', 'suggested_upsell_id']))->values();

        return hash('sha256', json_encode([$course->id, $course->status, $plans], JSON_THROW_ON_ERROR));
    }

    public function save(Course $course, array $rows, string $revision, bool $confirmed = false, bool $publish = false): string
    {
        Gate::authorize('update', $course);
        validator(['rows' => $rows], [
            'rows' => 'array', 'rows.*' => 'array:price,url,certificate_hours', 'rows.*.certificate_hours' => 'nullable|integer|min:1|max:100000', 'rows.*.price' => ['nullable', 'regex:/^\d{1,7}([,.]\d{1,2})?$/'],
            'rows.*.url' => ['nullable', 'string', 'url:https', 'max:2048', 'not_regex:/^https:\/\/[^\/?#]*@|[\x00-\x20\\\\]/i'],
        ], ['rows.*.url.*' => 'Cole um link HTTPS válido, sem usuário ou senha.', 'rows.*.price.*' => 'Informe o preço em reais, como 49,90.'])->validate();

        return DB::transaction(function () use ($course, $rows, $revision, $confirmed, $publish): string {
            $school = app(SchoolContext::class)->requireCurrent();
            abort_unless($school->partner_since && $course->school_id === $school->id, 403);
            $school->newQuery()->where('status', 'active')->lockForUpdate()->findOrFail($school->id);
            $locked = $school->courses()->where('licensing_import_pending', false)->lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $plans = $locked->plans()->where('checkout_mode', 'external')->lockForUpdate()->get()->keyBy('id');
            if ($this->revision($locked->setRelation('plans', $plans)) !== $revision) {
                throw ValidationException::withMessages(['rows' => 'A configuração mudou em outra tela. Reabra o curso para conferir os planos.']);
            }
            $locked->unsetRelation('plans');
            if ($plans->keys()->diff(array_keys($rows))->isNotEmpty() || count($plans) !== count($rows)) {
                throw ValidationException::withMessages(['rows' => 'Os planos mudaram. Reabra o curso e confira os valores.']);
            }
            $links = collect($rows)->pluck('url')->filter();
            if (! $confirmed && $links->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['duplicates' => 'Há planos com o mesmo link. Confira e confirme antes de continuar.']);
            }
            foreach ($plans as $id => $plan) {
                $row = $rows[$id];
                $url = ($row['url'] ?? null) ?: null;
                if (filled($row['price'] ?? null)) {
                    $price = (int) round((float) str_replace(',', '.', $row['price']) * 100);
                    if ($price < 1) {
                        throw ValidationException::withMessages(["rows.$id.price" => 'Informe um valor maior que zero.']);
                    }
                    $plan->price_cents = $price;
                }
                if (array_key_exists('certificate_hours', $row)) {
                    $plan->certificate_hours = filled($row['certificate_hours']) ? (int) $row['certificate_hours'] : null;
                }
                $plan->checkout_url = $url;
                $plan->status = $url && ($publish || $plan->status === 'active') ? 'active' : 'inactive';
                $plan->forceFill(['suggested_upsell_id' => $plan->suggested_upsell_id ?? $plan->upsell_plan_id, 'upsell_enabled' => false, 'upsell_plan_id' => null])->save();
            }
            foreach ($plans as $plan) {
                $upgrade = $plans->get($plan->suggested_upsell_id);
                if ($plan->status === 'active' && $upgrade?->status === 'active' && $upgrade->price_cents > $plan->price_cents) {
                    $plan->update(['upsell_enabled' => true, 'upsell_plan_id' => $upgrade->id]);
                }
            }
            if ($publish || $locked->status === 'published') {
                foreach (['bar_plan_id', 'recommended_plan_id'] as $field) {
                    if ($locked->$field && ! $locked->plans()->whereKey($locked->$field)->where('status', 'active')->exists()) {
                        $locked->$field = null;
                    }
                }
                $locked->save();
                if ($publish) {
                    app(CoursePublishing::class)->publish($locked);
                } else {
                    app(CoursePublishing::class)->assertPublishable($locked);
                }
            }

            return $this->revision($locked->fresh('plans'));
        }, 3);
    }
}
