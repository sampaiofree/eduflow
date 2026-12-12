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
        $webhook->forceFill(['school_id' => $school->id, 'name' => trim($name), 'key' => $key, 'key_hash' => hash('sha256', $key)])->save();

        return $webhook;
    }

    public function url(EnrollmentWebhook $webhook, bool $masked = false): string
    {
        $this->authorize($webhook->school);
        $path = route('api.enrollment-webhooks.store', ['key' => $masked ? str_repeat('•', 12) : $webhook->key], absolute: false);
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

    public function save(EnrollmentWebhook $webhook, string $name, array $selection, string $sampleId): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current) use ($name, $selection, $sampleId): void {
            Validator::make(['name' => $name], ['name' => 'required|string|max:255'])->validate();
            $fields = Cache::get($this->sampleKey($current, $sampleId), []);
            $mapping = [];
            foreach ([...array_keys(EnrollmentWebhookPayload::FIELDS), 'external_reference'] as $field) {
                $id = $selection[$field] ?? null;
                if ($field === 'external_reference' && blank($id)) {
                    continue;
                }
                if (! is_string($id) || ! ($fields[$id]['valid'][$field] ?? false)) {
                    throw ValidationException::withMessages(['mappingData.'.$field => 'Selecione um campo compatível de uma amostra analisada nos últimos 15 minutos.']);
                }
                $mapping[$field] = $fields[$id]['segments'];
            }
            if (($current->mapping['external_reference'] ?? null) !== ($mapping['external_reference'] ?? null)
                && ($current->enrollments()->exists() || EnrollmentWebhookPurchase::where('enrollment_webhook_id', $current->id)->exists())) {
                throw ValidationException::withMessages(['mappingData.external_reference' => 'A estratégia de identificação não pode mudar após a primeira matrícula.']);
            }
            $changed = $current->mapping !== $mapping;
            $current->forceFill(['name' => trim($name), 'mapping' => $mapping, 'mapping_validated_at' => now(),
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

        return (! app()->isProduction() || str_starts_with((string) config('app.url'), 'https://'))
            && $webhook->mapping_validated_at !== null && $webhook->mapping !== null && filled($webhook->key_hash)
            && PaymentOfferMapping::where('school_id', $webhook->school_id)->whereHas('plan', fn ($query) => $query
                ->where('school_id', $webhook->school_id)->where('status', 'active')
                ->whereHas('course', fn ($course) => $course->where('school_id', $webhook->school_id)->publiclyVisible()))->exists();
    }

    public function activate(EnrollmentWebhook $webhook, bool $confirmed): void
    {
        $this->change($webhook, function (EnrollmentWebhook $current) use ($confirmed): void {
            if (! $confirmed || ! $this->canActivate($current)) {
                throw ValidationException::withMessages(['activation' => 'Salve os quatro campos, valide uma amostra, vincule ao menos uma oferta disponível e confirme o envio exclusivo de compras aprovadas.']);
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
