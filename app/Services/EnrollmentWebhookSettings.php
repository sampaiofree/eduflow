<?php

namespace App\Services;

use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\PaymentOfferMapping;
use App\Models\School;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EnrollmentWebhookSettings
{
    public function authorize(School $school): void
    {
        Gate::authorize('update', $school);
        abort_unless(app(SchoolContext::class)->requireCurrent()->id === $school->id && $school->status === 'active', 403);
    }

    public function create(School $school, string $name): EnrollmentWebhook
    {
        $this->authorize($school);
        Validator::make(['name' => $name], ['name' => 'required|string|max:255'])->validate();
        $key = bin2hex(random_bytes(32));
        $webhook = new EnrollmentWebhook;
        $webhook->forceFill(['school_id' => $school->id, 'name' => trim($name), 'key' => $key, 'key_hash' => hash('sha256', $key), 'identification_strategy' => 'product_offer'])->save();

        return $webhook;
    }

    public function url(EnrollmentWebhook $webhook): string
    {
        $this->authorize($webhook->school);
        $path = route('api.enrollment-webhooks.store', ['key' => $webhook->key], absolute: false);
        $root = rtrim((string) config('app.url'), '/');

        return $root.$path;
    }

    public function sampleKey(EnrollmentWebhook $webhook, string $sampleId): string
    {
        return 'enrollment-webhook:'.$webhook->school_id.':'.$webhook->id.':sample:'.$sampleId;
    }

    public function diagnose(EnrollmentWebhook $webhook, string $result): void
    {
        Cache::put('enrollment-webhook:'.$webhook->school_id.':'.$webhook->id.':last', ['result' => $result, 'at' => now()->format('d/m/Y H:i:s')], now()->addDay());
    }

    public function diagnostics(EnrollmentWebhook $webhook): ?array
    {
        $this->authorize($webhook->school);

        return Cache::get('enrollment-webhook:'.$webhook->school_id.':'.$webhook->id.':last');
    }

    public function analyze(EnrollmentWebhook $webhook, string $sampleId, #[\SensitiveParameter] string $json): array
    {
        $fields = app(EnrollmentWebhookPayload::class)->analyze($json);
        Cache::put($this->sampleKey($webhook, $sampleId), $fields, now()->addMinutes(15));

        return $fields;
    }

    public function save(EnrollmentWebhook $webhook, string $name, array $selection, string $sampleId, ?string $strategy = null): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current) use ($name, $selection, $sampleId, $strategy): void {
            $strategy ??= $current->identification_strategy;
            Validator::make(['identification_strategy' => $strategy], ['identification_strategy' => ['required', Rule::in(array_keys(EnrollmentWebhook::IDENTIFICATION_STRATEGIES))]])->validate();
            if ($current->identification_strategy !== $strategy && $current->enrollments()->exists()) {
                throw ValidationException::withMessages(['mappingData.identification_strategy' => 'Este webhook já possui matrículas registradas. Para proteger o histórico de compras, a estratégia de identificação não pode ser alterada.']);
            }
            Validator::make(['name' => $name], ['name' => 'required|string|max:255'])->validate();
            $fields = Cache::get($this->sampleKey($current, $sampleId), []);
            $mapping = [];
            foreach ([...array_keys(EnrollmentWebhookPayload::fields($strategy)), 'external_reference'] as $field) {
                $id = $selection[$field] ?? null;
                if ($field === 'external_reference' && blank($id)) {
                    continue;
                }
                if (! is_string($id) || ! ($fields[$id]['valid'][$field] ?? false)) {
                    throw ValidationException::withMessages(['mappingData.'.$field => 'Selecione um campo compatível de uma amostra analisada nos últimos 15 minutos.']);
                }
                $mapping[$field] = $fields[$id]['segments'];
            }
            if ($strategy === 'product_offer') {
                app(EnrollmentWebhookPayload::class)->validateCommercialPaths($mapping);
            }
            if (($current->mapping['external_reference'] ?? null) !== ($mapping['external_reference'] ?? null)
                && ($current->enrollments()->exists() || EnrollmentWebhookPurchase::where('enrollment_webhook_id', $current->id)->exists())) {
                throw ValidationException::withMessages(['mappingData.external_reference' => 'A estratégia de identificação não pode mudar após a primeira matrícula.']);
            }
            $changed = $current->mapping !== $mapping || $current->identification_strategy !== $strategy;
            $current->forceFill(['name' => trim($name), 'mapping' => $mapping, 'identification_strategy' => $strategy, 'mapping_validated_at' => now(),
                'enabled' => $changed ? false : $current->enabled, 'testing_until' => null])->save();
        });
    }

    public function rename(EnrollmentWebhook $webhook, string $name): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current) use ($name): void {
            Validator::make(['name' => $name], ['name' => 'required|string|max:255'])->validate();
            $current->forceFill(['name' => trim($name)])->save();
        });
    }

    public function canActivate(EnrollmentWebhook $webhook): bool
    {
        $this->authorize($webhook->school);

        if ($webhook->provider === 'kavoo' && ! app(KavooEnrollment::class)->ready($webhook)) {
            return false;
        }

        return (! app()->isProduction() || str_starts_with((string) config('app.url'), 'https://'))
            && $webhook->mapping_validated_at !== null && $webhook->mapping !== null && filled($webhook->key_hash)
            && array_all(array_keys(EnrollmentWebhookPayload::fields($webhook->identification_strategy)), fn (string $field): bool => ! empty($webhook->mapping[$field]))
            && PaymentOfferMapping::where('school_id', $webhook->school_id)->where('connection_id', $webhook->provider === 'kavoo' ? $webhook->id : null)
                ->when($webhook->identification_strategy === 'product_offer', fn ($query) => $query->whereNotNull('external_product_id'), fn ($query) => $query->whereNull('external_product_id'))
                ->where(function ($query) use ($webhook): void {
                    $query->whereHas('plan', fn ($plan) => $plan->where('school_id', $webhook->school_id)->where('status', 'active')->whereHas('course', fn ($course) => $course->where('school_id', $webhook->school_id)->publiclyVisible()));
                    if ($this->hasFinancialDestination($webhook)) {
                        $query->orWhere(fn ($package) => $package->where('purpose', 'licensing')->whereHas('licensingPackage', fn ($destination) => $destination->where('enabled', true)->where('is_free', false)->whereHas('offer', fn ($offer) => $offer->where('producer_school_id', $webhook->school_id))));
                    }
                })->exists();
    }

    public function hasFinancialDestination(EnrollmentWebhook $webhook): bool
    {
        $school = $webhook->school;

        return app(LicensingSettings::class)->producerEnabled($school) && config('eduflow.licensing.paid_provider_verified') === true && filled($school->licensing_payment_secret) && filled($school->licensing_payment_account)
            && PaymentOfferMapping::where('school_id', $school->id)->where('purpose', 'licensing')->when($webhook->identification_strategy === 'product_offer', fn ($query) => $query->whereNotNull('external_product_id'), fn ($query) => $query->whereNull('external_product_id'))->exists();
    }

    public function activate(EnrollmentWebhook $webhook, bool $confirmed): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current) use ($confirmed): void {
            if (! $confirmed || ! $this->canActivate($current)) {
                throw ValidationException::withMessages(['activation' => 'Salve os campos obrigatórios, valide uma amostra, vincule ao menos uma oferta disponível para esta estratégia e confirme o envio exclusivo de compras aprovadas.']);
            }
            $current->forceFill(['enabled' => true, 'testing_until' => null, 'activated_at' => now()])->save();
        });
    }

    public function disable(EnrollmentWebhook $webhook): void
    {
        $this->change($webhook, fn (EnrollmentWebhook $current) => $current->forceFill(['enabled' => false, 'testing_until' => null])->save());
    }

    public function startTest(EnrollmentWebhook $webhook): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current): void {
            if ($current->enabled) {
                throw ValidationException::withMessages(['testing' => 'Desative explicitamente o webhook antes de receber um evento de teste. Compras recebidas durante o teste exigem reconciliação manual.']);
            }
            Cache::forget($this->sampleKey($current, 'received'));
            Cache::forget($this->sampleKey($current, 'kavoo'));
            if ($current->provider === 'kavoo') {
                $current->mapping_validated_at = null;
            }
            $current->forceFill(['testing_until' => now()->addMinutes(15)])->save();
        });
    }

    public function rotate(EnrollmentWebhook $webhook): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current): void {
            $key = bin2hex(random_bytes(32));
            $current->forceFill(['key' => $key, 'key_hash' => hash('sha256', $key), 'enabled' => false, 'testing_until' => null, 'mapping_validated_at' => null])->save();
        });
    }

    public function delete(EnrollmentWebhook $webhook): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current): void {
            $current->forceFill(['enabled' => false, 'testing_until' => null])->save();
            $current->delete();
            Cache::forget($this->sampleKey($current, 'received'));
            Cache::forget($this->sampleKey($current, 'kavoo'));
            if ($current->provider === 'kavoo') {
                $current->mapping_validated_at = null;
            }
        });
    }

    private function change(EnrollmentWebhook $webhook, callable $callback): void
    {
        $this->authorize($webhook->school);
        DB::transaction(function () use ($webhook, $callback): void {
            School::whereKey($webhook->school_id)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $current = EnrollmentWebhook::where('school_id', $webhook->school_id)->lockForUpdate()->findOrFail($webhook->id);
            $callback($current);
        }, 3);
    }
}
