<?php

namespace App\Services;

use App\Models\EnrollmentWebhook;
use App\Models\School;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KavooEnrollment
{
    public const MAPPING = [
        'name' => ['customer', 'name'], 'email' => ['customer', 'email'], 'whatsapp' => ['customer', 'phone'],
        'external_offer_id' => ['items', ['wildcard' => true], 'offer_id'],
        'external_product_id' => ['items', ['wildcard' => true], 'product_id'],
        'external_reference' => ['transaction', 'code'],
    ];

    public function __construct(private EnrollmentWebhookSettings $settings, private EnrollmentWebhookPayload $payload) {}

    public function connect(School $school): EnrollmentWebhook
    {
        $this->settings->authorize($school);

        return DB::transaction(function () use ($school): EnrollmentWebhook {
            $school = School::whereNotNull('partner_since')->lockForUpdate()->findOrFail($school->id);
            $existing = $school->enrollmentWebhooks()->where('provider', 'kavoo')->first();
            if ($existing) {
                return $existing;
            }
            $hook = $this->settings->create($school, 'Kavoo');
            $hook->forceFill(['provider' => 'kavoo', 'mapping' => self::MAPPING])->save();
            $this->settings->startTest($hook);

            return $hook->refresh();
        });
    }

    public function sample(EnrollmentWebhook $hook, #[\SensitiveParameter] string $json): void
    {
        $payload = $this->payload->decode($json);
        $items = collect($payload->items ?? [])->take(50)->map(fn ($item) => collect((array) $item)->only(['product_id', 'offer_id', 'product_name', 'type', 'value', 'currency', 'quantity'])->filter(fn ($value) => is_scalar($value))->all())->values();
        Cache::put($this->settings->sampleKey($hook, 'kavoo'), $items->all(), $hook->testing_until);
        try {
            $this->payload->interpret($json, self::MAPPING, 'product_offer');
            $hook->forceFill(['mapping' => self::MAPPING, 'mapping_validated_at' => now()])->save();
        } catch (ValidationException) {
            $hook->forceFill(['mapping_validated_at' => null])->save();
        }
    }

    private function secret(EnrollmentWebhook $hook): ?string
    {
        $secret = config('eduflow.integrations.kavoo_verified_relays.'.$hook->school_id.'.'.$hook->id);

        return is_string($secret) && strlen($secret) >= 32 ? $secret : null;
    }

    public function ready(EnrollmentWebhook $hook): bool
    {
        return $hook->provider === 'kavoo' && $this->secret($hook) !== null && $hook->mapping == self::MAPPING && $hook->identification_strategy === 'product_offer' && $hook->mapping_validated_at !== null;
    }

    public function verify(EnrollmentWebhook $hook, #[\SensitiveParameter] string $json, #[\SensitiveParameter] ?string $signature): void
    {
        abort_unless($this->ready($hook) && $signature && hash_equals(hash_hmac('sha256', $hook->school_id.'.'.$hook->id.'.'.$json, $this->secret($hook)), $signature), 401, 'Origem da compra não confirmada.');
        $payload = $this->payload->decode($json);
        if (($payload->status->code ?? null) !== 'SALE_APPROVED' || blank($payload->transaction->code ?? null)
            || ($payload->test ?? false) !== false || ($payload->is_test ?? false) !== false || ($payload->sandbox ?? false) !== false
            || (isset($payload->event) && ! in_array($payload->event, ['SALE_APPROVED', 'approved'], true))) {
            throw ValidationException::withMessages(['payment' => 'Somente uma venda aprovada e identificada pode conceder acesso.']);
        }
    }
}
