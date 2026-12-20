<?php

namespace App\Services;

use App\Jobs\ProcessLicensingOrder;
use App\Jobs\SendLicensingClaim;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\School;
use App\Models\SchoolLicense;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class LicensingPaymentEvents
{
    public function __construct(private LicenseActivation $activation, private EnrollmentWriter $enrollments) {}

    public function handles(School $school, string $json, ?string $signature): bool
    {
        if ($signature !== null) {
            return true;
        }
        if (! PaymentOfferMapping::where('school_id', $school->id)->where('purpose', 'licensing')->exists()) {
            return false;
        }
        $data = json_decode($json, true);

        if (! is_array($data) || ! isset($data['transaction'], $data['items'], $data['event']) || ! is_array($data['items'])) {
            return false;
        }
        foreach ($data['items'] as $item) {
            if (! is_array($item) || ! isset($item['line_id'], $item['offer_id'])) {
                return false;
            }
            if (! PaymentOfferMapping::where('school_id', $school->id)->where('purpose', 'enrollment')->where('external_offer_id', $item['offer_id'])->where('external_product_id', $item['product_id'] ?? null)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function receive(EnrollmentWebhook $webhook, School $school, #[SensitiveParameter] string $json, #[SensitiveParameter] ?string $signature): array
    {
        $historical = app(SchoolCapabilities::class)->exclusive() && DB::table('licensing_orders')->where('producer_school_id', $school->id)->where('source', 'paid')->where('integration_account_key', $school->licensing_payment_account)->exists();
        abort_unless((config('eduflow.licensing.paid_provider_verified') === true || $historical) && filled($school->licensing_payment_secret) && filled($school->licensing_payment_account)
            && is_string($signature) && hash_equals(hash_hmac('sha256', $json, $school->licensing_payment_secret), $signature), 401, 'Confirmação financeira indisponível.');
        $decoded = app(EnrollmentWebhookPayload::class)->decode($json);
        try {
            $data = Validator::make(json_decode(json_encode($decoded, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR), [
                'event' => 'required|string|max:64', 'event_id' => 'nullable|string|max:255', 'transaction.code' => 'required|string|max:255', 'transaction.currency' => 'nullable|string|max:3',
                'customer.name' => 'nullable|string|max:255', 'customer.email' => 'nullable|email:rfc|max:255', 'customer.phone' => 'nullable|string|max:40',
                'items' => 'required|array|min:1|max:100', 'items.*.line_id' => 'required|string|max:255|distinct', 'items.*.product_id' => 'nullable|string|max:255', 'items.*.offer_id' => 'required|string|max:255', 'items.*.amount_cents' => 'nullable|integer|min:0',
            ])->validate();
        } catch (ValidationException) {
            $key = hash('sha256', $json);
            DB::table('licensing_events')->insertOrIgnore(['producer_school_id' => $school->id, 'integration_account_key' => $school->licensing_payment_account, 'event_key' => $key, 'transaction_key' => hash('sha256', 'missing'), 'kind' => 'unknown', 'fingerprint' => $key, 'received_at' => now(), 'state' => 'pending', 'reason' => 'Referência ou dados financeiros incompletos', 'webhook_id' => $webhook->id]);

            return ['status' => 'pending_review'];
        }
        usort($data['items'], fn (array $left, array $right): int => strcmp($left['line_id'], $right['line_id']));
        $data['strategy'] = $webhook->identification_strategy;
        $account = $school->licensing_payment_account;
        $transaction = hash('sha256', $data['transaction']['code']);
        $kind = in_array($data['event'], ['approved', 'pending', 'declined', 'refunded', 'chargeback'], true) ? $data['event'] : 'unknown';
        $eventKey = hash('sha256', $data['event_id'] ?? json_encode([$transaction, $kind, $data['items']], JSON_THROW_ON_ERROR));
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $event = DB::table('licensing_events')->where('producer_school_id', $school->id)->where('integration_account_key', $account)->where('event_key', $eventKey)->lockForUpdate()->first();
        if ($event) {
            abort_unless(hash_equals($event->fingerprint, $fingerprint), 409, 'Evento já recebido com dados diferentes.');
            if ($event->state === 'processed') {
                return ['status' => 'received', 'event_id' => $event->id];
            }
        } else {
            $id = DB::table('licensing_events')->insertGetId(['producer_school_id' => $school->id, 'integration_account_key' => $account, 'event_key' => $eventKey, 'transaction_key' => $transaction, 'kind' => $kind, 'fingerprint' => $fingerprint, 'received_at' => now(), 'state' => 'pending', 'payload' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'webhook_id' => $webhook->id]);
            $event = DB::table('licensing_events')->find($id);
        }

        return $this->process($event, $webhook, $school, $data);
    }

    public function retry(int $eventId, School $school): void
    {
        abort_unless(app(LicensingContext::class)->creditProducer()->id === $school->id, 403);
        $this->reprocess($eventId, $school);
    }

    public function reconcileStoredEvent(int $eventId): void
    {
        abort_unless(app()->runningInConsole() && auth()->guest(), 403);
        $event = DB::table('licensing_events')->find($eventId);
        abort_unless($event, 404);
        $this->reprocess($eventId, School::findOrFail($event->producer_school_id));
    }

    private function reprocess(int $eventId, School $school): void
    {
        DB::transaction(function () use ($eventId, $school): void {
            $school = School::lockForUpdate()->findOrFail($school->id);
            $event = DB::table('licensing_events')->where('producer_school_id', $school->id)->lockForUpdate()->find($eventId);
            abort_unless($event && $event->payload && $event->integration_account_key === $school->licensing_payment_account, 404);
            $webhook = EnrollmentWebhook::where('school_id', $school->id)->findOrFail($event->webhook_id);
            if ($event->state !== 'processed') {
                $this->process($event, $webhook, $school, json_decode(Crypt::decryptString($event->payload), true, flags: JSON_THROW_ON_ERROR));
            }
        }, 3);
    }

    private function canAdmit(?LicensingPackage $package, ?int $targetId): bool
    {
        return $package && $this->activation->paidPackageAvailable($package)
            && ($targetId === null || (app(SchoolCapabilities::class)->importLicensed(School::findOrFail($targetId))
                && ! SchoolLicense::where('offer_id', $package->offer_id)->where('licensee_school_id', $targetId)->where('state', 'suspended')->exists()));
    }

    private function process(object $event, EnrollmentWebhook $webhook, School $school, array $data): array
    {
        $kind = $event->kind;
        $contact = null;
        if (filled($data['customer']['email'] ?? null)) {
            $contact = $this->activation->contact(['name' => $data['customer']['name'] ?? 'Comprador', 'email' => $data['customer']['email'], 'phone' => $data['customer']['phone'] ?? null]);
        }
        $order = DB::table('licensing_orders')->where('producer_school_id', $school->id)->where('integration_account_key', $event->integration_account_key)->where('transaction_key', $event->transaction_key)->lockForUpdate()->first();
        $orderId = $order?->id ?? DB::table('licensing_orders')->insertGetId(['producer_school_id' => $school->id, 'integration_account_key' => $event->integration_account_key, 'transaction_key' => $event->transaction_key, 'source' => 'paid', 'buyer_contact' => $contact ? $this->activation->encrypt($contact) : null, 'claim_state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        if ($order && $contact) {
            $previous = $this->activation->buyer($order);
            abort_if(isset($previous['email']) && $previous['email'] !== $contact['email'], 409, 'Identidade de compra divergente.');
            if (! $order->buyer_contact) {
                DB::table('licensing_orders')->where('id', $orderId)->update(['buyer_contact' => $this->activation->encrypt($contact)]);
            }
        }
        $pending = $kind === 'unknown';
        $approved = false;
        $newItem = false;
        $studentItems = [];
        foreach ($data['items'] as $line) {
            $itemKey = hash('sha256', $line['line_id']);
            $product = $data['strategy'] === 'product_offer' ? ($line['product_id'] ?? null) : null;
            if ($data['strategy'] === 'product_offer' && blank($product)) {
                $pending = true;

                continue;
            }
            $existing = DB::table('licensing_order_items')->where('order_id', $orderId)->where('item_key', $itemKey)->first();
            $mapping = PaymentOfferMapping::where('school_id', $school->id)->where('external_product_id', $product)->where('external_offer_id', $line['offer_id'])->first();
            if (in_array($kind, ['refunded', 'chargeback'], true)) {
                if (($data['transaction']['currency'] ?? null) !== 'BRL' || ! isset($line['amount_cents']) || $line['amount_cents'] <= 0) {
                    $pending = true;

                    continue;
                }
                if ($existing) {
                    $snapshot = json_decode($existing->snapshot, true, flags: JSON_THROW_ON_ERROR);
                    if ((int) $snapshot['price_cents'] !== (int) $line['amount_cents'] || ($snapshot['offer_code'] ?? null) !== $line['offer_id'] || ($snapshot['product_code'] ?? null) !== $product) {
                        $pending = true;

                        continue;
                    }
                    if ($existing->state !== 'reversed') {
                        DB::table('licensing_order_items')->where('id', $existing->id)->update(['state' => $existing->granted_at ? 'reversal_pending' : 'reversed', 'reversed_at' => now()]);
                    }
                } elseif ($mapping?->purpose !== 'enrollment') {
                    DB::table('licensing_order_reversals')->insertOrIgnore(['order_id' => $orderId, 'item_key' => $itemKey, 'product_code' => $product, 'offer_code' => $line['offer_id'], 'amount_cents' => $line['amount_cents'], 'received_at' => now()]);
                }

                continue;
            }
            if ($kind !== 'approved') {
                continue;
            }
            if ($existing) {
                $snapshot = json_decode($existing->snapshot, true, flags: JSON_THROW_ON_ERROR);
                if (($snapshot['offer_code'] ?? null) !== $line['offer_id'] || ($snapshot['product_code'] ?? null) !== $product || (int) ($line['amount_cents'] ?? -1) !== (int) $snapshot['price_cents']) {
                    $pending = true;

                    continue;
                }
                if ($existing->state === 'approval_pending' && app(LicensingSettings::class)->allowsNewSales($school)
                    && (! app(SchoolCapabilities::class)->exclusive() || ($this->canAdmit(LicensingPackage::find($existing->package_id), $order?->target_school_id)
                        && app(LicensingSettings::class)->allowsBuyer($contact['email'] ?? ($order && $order->buyer_contact ? ($this->activation->buyer($order)['email'] ?? '') : ''))))) {
                    DB::table('licensing_order_items')->where('id', $existing->id)->update(['state' => 'approved']);
                    $approved = true;
                    $newItem = true;
                } else {
                    $approved = $approved || $existing->state === 'approved';
                    $pending = $pending || $existing->state === 'approval_pending';
                }

                continue;
            }
            if ($mapping?->purpose === 'enrollment') {
                $studentItems[] = ['product_id' => $product, 'offer_id' => $line['offer_id']];

                continue;
            }
            $package = $mapping?->purpose === 'licensing' ? LicensingPackage::find($mapping->licensing_package_id) : null;
            if (! $package || $package->is_free || $package->offer->producer_school_id !== $school->id || ! $package->published_at || ($data['transaction']['currency'] ?? null) !== 'BRL' || (int) ($line['amount_cents'] ?? -1) !== $package->price_cents) {
                $pending = true;

                continue;
            }
            $tombstone = DB::table('licensing_order_reversals')->where('order_id', $orderId)->where('item_key', $itemKey)->first();
            if ($tombstone && ((int) $tombstone->amount_cents !== $package->price_cents || $tombstone->offer_code !== $line['offer_id'] || $tombstone->product_code !== $product)) {
                $pending = true;

                continue;
            }
            $accepting = app(LicensingSettings::class)->allowsNewSales($school) || (! app(SchoolCapabilities::class)->exclusive() && $order?->verified_at);
            if (app(SchoolCapabilities::class)->exclusive()) {
                $accepting = $accepting && $this->canAdmit($package, $order?->target_school_id)
                    && app(LicensingSettings::class)->allowsBuyer($contact['email'] ?? ($order && $order->buyer_contact ? ($this->activation->buyer($order)['email'] ?? '') : ''));
            }
            $itemState = $tombstone ? 'reversed' : ($accepting ? 'approved' : 'approval_pending');
            $itemId = $this->activation->addItem($orderId, $itemKey, $package, $itemState);
            $pending = $pending || $itemState === 'approval_pending';
            DB::table('licensing_order_items')->where('id', $itemId)->update(['snapshot' => json_encode($this->activation->snapshot($package) + ['offer_code' => $line['offer_id'], 'product_code' => $product], JSON_THROW_ON_ERROR)]);
            $approved = $approved || $itemState === 'approved';
            $newItem = $newItem || $itemState === 'approved';
        }
        if ($studentItems !== []) {
            if ($contact && filled($contact['phone'] ?? null)) {
                $codes = array_column($studentItems, 'offer_id');
                $result = $this->enrollments->createFromFinancialWebhook($webhook, ['name' => $contact['name'], 'email' => $contact['email'], 'whatsapp' => $contact['phone'], 'external_offer_ids' => $codes, 'external_offer_id' => $codes[0], 'commercial_items' => $studentItems, 'identification_strategy' => $data['strategy'], 'external_reference' => $data['transaction']['code']]);
                $pending = $pending || $result['processing_status'] !== 'complete';
            } else {
                $pending = true;
            }
        }
        if ($approved) {
            if ($order?->verified_at) {
                ProcessLicensingOrder::dispatch($orderId)->afterCommit();
            } elseif ($contact || $order?->buyer_contact) {
                if ($newItem || ! $order || $order->claim_state === 'pending') {
                    SendLicensingClaim::dispatch($orderId)->afterCommit();
                }
            } else {
                $pending = true;
            }
        }
        if (in_array($kind, ['refunded', 'chargeback'], true)) {
            if (! DB::table('licensing_order_items')->where('order_id', $orderId)->where('state', 'approved')->exists()) {
                DB::table('licensing_claims')->where('order_id', $orderId)->whereNull('used_at')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            }
            ProcessLicensingOrder::dispatch($orderId)->afterCommit();
        }
        DB::table('licensing_events')->where('id', $event->id)->update(['state' => $pending ? 'pending' : 'processed', 'reason' => $pending ? 'Conferência necessária' : null, 'processed_at' => $pending ? null : now()]);

        return ['status' => $pending ? 'pending_review' : ($approved ? 'pending_identification' : 'received'), 'event_id' => $event->id];
    }
}
