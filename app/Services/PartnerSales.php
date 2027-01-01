<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PartnerSales
{
    public const array CHECKOUT_MODES = ['external', 'pix', 'manual'];

    public static function isConfigured(mixed $mode, mixed $url, mixed $pixCode): bool
    {
        return match ($mode) {
            'manual' => true,
            'external' => filled($url),
            'pix' => filled($pixCode),
            default => false,
        };
    }

    public function revision(Course $course): string
    {
        $plans = $course->plans->whereIn('checkout_mode', self::CHECKOUT_MODES)->sortBy('id')->map(fn ($plan) => $plan->only([
            'id', 'name', 'certificate_hours', 'price_cents', 'checkout_mode', 'checkout_url', 'pix_code',
            'status', 'upsell_enabled', 'upsell_plan_id', 'suggested_upsell_id',
        ]))->values();

        return hash('sha256', json_encode([$course->id, $course->status, $plans], JSON_THROW_ON_ERROR));
    }

    public function save(Course $course, array $rows, string $revision, bool $confirmed = false, bool $publish = false): string
    {
        Gate::authorize('update', $course);
        $rows = validator(['rows' => $rows], [
            'rows' => 'array',
            'rows.*' => 'array:price,url,certificate_hours,checkout_mode,pix_code',
            'rows.*.certificate_hours' => 'nullable|integer|min:1|max:100000',
            'rows.*.price' => ['required', 'regex:/\A\d{1,7}([,.]\d{1,2})?\z/'],
            'rows.*.checkout_mode' => ['required', 'string', 'in:'.implode(',', self::CHECKOUT_MODES)],
            'rows.*.url' => ['exclude_unless:rows.*.checkout_mode,external', 'nullable', 'string', 'url:https', 'max:2048', 'not_regex:/^https:\/\/[^\/?#]*@|[\x00-\x20\\\\]/i'],
            'rows.*.pix_code' => ['exclude_unless:rows.*.checkout_mode,pix', 'nullable', 'string'],
        ], [
            'rows.*.url.*' => 'Cole um link HTTPS válido, sem usuário ou senha.',
            'rows.*.price.*' => 'Informe o preço em reais, como 49,90.',
            'rows.*.checkout_mode.*' => 'Escolha uma das opções de matrícula.',
            'rows.*.pix_code.*' => 'Cole o código Pix Copia e Cola do banco.',
        ])->validate()['rows'];

        return DB::transaction(function () use ($course, $rows, $revision, $confirmed, $publish): string {
            $school = app(SchoolContext::class)->requireCurrent();
            abort_unless($school->partner_since && $course->school_id === $school->id, 403);
            $school = $school->newQuery()->where('status', 'active')->lockForUpdate()->findOrFail($school->id);
            $locked = $school->courses()->where('licensing_import_pending', false)->lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $plans = $locked->plans()->whereIn('checkout_mode', self::CHECKOUT_MODES)->lockForUpdate()->get()->keyBy('id');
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
                $parts = explode('.', str_replace(',', '.', $row['price']));
                $price = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
                if ($price < 1) {
                    throw ValidationException::withMessages(["rows.$id.price" => 'Informe um valor maior que zero.']);
                }
                $plan->price_cents = $price;
                if (array_key_exists('certificate_hours', $row)) {
                    $plan->certificate_hours = filled($row['certificate_hours']) ? (int) $row['certificate_hours'] : null;
                }
                $plan->setRelation('school', $school);
                $plan->checkout_mode = $row['checkout_mode'];
                $plan->checkout_url = filled($row['url'] ?? null) ? $row['url'] : null;
                $plan->pix_code = filled($row['pix_code'] ?? null) ? trim($row['pix_code']) : null;
                $configured = self::isConfigured($plan->checkout_mode, $plan->checkout_url, $plan->pix_code);
                $plan->status = $configured && ($publish || $plan->status === 'active') ? 'active' : 'inactive';
                $plan->forceFill(['suggested_upsell_id' => $plan->suggested_upsell_id ?? $plan->upsell_plan_id, 'upsell_enabled' => false, 'upsell_plan_id' => null]);
                try {
                    $plan->save();
                } catch (ValidationException $exception) {
                    $errors = $exception->errors();
                    if (! isset($errors['pix_code'])) {
                        throw $exception;
                    }
                    $errors["rows.$id.pix_code"] = $errors['pix_code'];
                    unset($errors['pix_code']);
                    throw ValidationException::withMessages($errors);
                }
            }
            foreach ($plans as $plan) {
                $upgrade = $plans->get($plan->suggested_upsell_id);
                if ($plan->checkout_mode === 'external' && $upgrade?->checkout_mode === 'external'
                    && $plan->status === 'active' && $upgrade->status === 'active' && $upgrade->price_cents > $plan->price_cents) {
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
