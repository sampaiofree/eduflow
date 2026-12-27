<?php

namespace App\Services;

use App\Models\EnrollmentWebhook;
use App\Models\School;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class KavooCreditPayment
{
    public function __construct(private EnrollmentWebhookPayload $payload, private SchoolCapabilities $capabilities) {}

    /**
     * The verified relay must supply integer cents. The unit of Kavoo's "value" field is not guaranteed.
     *
     * @return array{event: string, event_id: mixed, transaction: array, customer: mixed, items: list<array>}
     */
    public function normalize(EnrollmentWebhook $webhook, School $school, #[SensitiveParameter] array $data): array
    {
        abort_unless($this->capabilities->isOfficial($school) && $webhook->school_id === $school->id
            && $webhook->provider !== 'kavoo' && $webhook->identification_strategy === 'product_offer', 401, 'Conexão financeira inválida.');

        if (array_key_exists('status', $data)) {
            if (($data['status']['code'] ?? null) !== 'SALE_APPROVED'
                || ! in_array($data['event'] ?? 'approved', ['SALE_APPROVED', 'approved'], true)
                || ! $this->payload->compatible('email', $data['customer']['email'] ?? null)) {
                throw ValidationException::withMessages(['payment' => 'A venda não foi aprovada ou não identifica o comprador.']);
            }
            $event = 'approved';
        } else {
            $event = $data['event'] ?? null;
            if (! in_array($event, ['refunded', 'chargeback'], true)) {
                throw ValidationException::withMessages(['payment' => 'Estorno não confirmado.']);
            }
        }
        $transaction = $data['transaction']['code'] ?? null;
        $currency = $data['transaction']['currency'] ?? null;
        $items = $data['items'] ?? null;
        if (! $this->payload->compatible('external_reference', $transaction)
            || ($currency !== null && $currency !== 'BRL')
            || ! is_array($items) || ! array_is_list($items) || ! $items || count($items) > 100) {
            throw ValidationException::withMessages(['payment' => 'Evento financeiro incompleto ou divergente.']);
        }

        $lines = [];
        foreach ($items as $item) {
            $product = $item['product_id'] ?? null;
            $offer = $item['offer_id'] ?? null;
            if (! $this->payload->compatible('external_product_id', $product)
                || ! $this->payload->compatible('external_offer_id', $offer)
                || ($item['currency'] ?? $currency) !== 'BRL' || ($item['quantity'] ?? 1) !== 1
                || ! is_int($item['amount_cents'] ?? null) || $item['amount_cents'] < 1) {
                throw ValidationException::withMessages(['payment' => 'Confira o produto, a oferta e o valor em centavos.']);
            }
            $lines[] = [
                'line_id' => $item['line_id'] ?? hash('sha256', json_encode([(string) $product, (string) $offer], JSON_THROW_ON_ERROR)),
                'product_id' => (string) $product, 'offer_id' => (string) $offer, 'amount_cents' => $item['amount_cents'],
            ];
        }

        return [
            'event' => $event, 'event_id' => $data['event_id'] ?? null,
            'transaction' => ['code' => (string) $transaction, 'currency' => 'BRL'],
            'customer' => $data['customer'] ?? null, 'items' => $lines,
        ];
    }
}
