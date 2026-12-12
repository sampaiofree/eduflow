<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use SensitiveParameter;
use stdClass;

class EnrollmentWebhookPayload
{
    public const array FIELDS = ['name' => 'Nome do comprador', 'email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'external_offer_id' => 'Código da oferta'];

    public const int MAX_BYTES = 131072;

    public static function fields(string $strategy = 'offer_only'): array
    {
        return self::FIELDS + ($strategy === 'product_offer' ? ['external_product_id' => 'ID do produto'] : []);
    }

    /** @return array<string, array{segments: array, label: string, samples: array, valid: array, offer_hash: ?string, offers: array<string, string>, identifiers: array<string, array{hash: string, sample: string}>}> */
    public function analyze(#[SensitiveParameter] string $json): array
    {
        $fields = [];
        $visited = 0;
        $payload = $this->decode($json);
        $this->walk($payload, [], $fields, $visited);
        foreach ($fields as &$field) {
            $value = $this->value($payload, $field['segments']);
            $offers = is_array($value) ? $value : [$value];
            foreach (['external_offer_id', 'external_product_id'] as $identifier) {
                $field['valid'][$identifier] = $offers !== [] && array_all($offers, fn (mixed $code): bool => $this->compatible($identifier, $code));
            }
            $field['identifiers'] = [];
            foreach ($this->coordinates($payload, $field['segments']) as $coordinate => $identifier) {
                if ($this->compatible('external_offer_id', $identifier)) {
                    $field['identifiers'][$coordinate] = ['hash' => $this->offerHash((string) $identifier), 'sample' => $this->mask((string) $identifier, 'external_offer_id')];
                }
            }
        }
        unset($field);
        if ($fields === []) {
            throw ValidationException::withMessages(['payload' => 'Nenhum campo compatível encontrado. Use um objeto JSON com campos escalares.']);
        }

        return $fields;
    }

    public function decode(#[SensitiveParameter] string $json): stdClass
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['payload' => 'O JSON deve ter no máximo 128 KiB.']);
        }
        try {
            $payload = json_decode($json, false, 21, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw ValidationException::withMessages(['payload' => 'JSON inválido ou com mais de 20 níveis.']);
        }
        if (! $payload instanceof stdClass) {
            throw ValidationException::withMessages(['payload' => 'Informe um objeto JSON. Listas de compras não são suportadas.']);
        }

        $visited = 0;
        $this->checkSize($payload, $visited);

        return $payload;
    }

    public function interpret(#[SensitiveParameter] string $json, array $mapping, string $strategy = 'offer_only'): array
    {
        $payload = $this->decode($json);
        $data = [];
        foreach (self::FIELDS as $field => $label) {
            $value = $this->value($payload, $mapping[$field] ?? []);
            if ($field === 'external_offer_id') {
                $offers = is_array($value) ? $value : [$value];
                if ($offers === [] || array_any($offers, fn (mixed $code): bool => ! $this->compatible($field, $code))) {
                    throw ValidationException::withMessages([$field => 'Código da oferta ausente ou inválido.']);
                }
                $data['external_offer_ids'] = array_values(array_unique(array_map(strval(...), $offers), SORT_STRING));
                $data[$field] = $data['external_offer_ids'][0];

                continue;
            }
            if (! $this->compatible($field, $value)) {
                throw ValidationException::withMessages([$field => 'Campo ausente, vazio ou incompatível: '.$label.'.']);
            }
            $data[$field] = (string) $value;
        }
        if ($strategy === 'product_offer') {
            $this->validateCommercialPaths($mapping);
            $products = $this->coordinates($payload, $mapping['external_product_id']);
            $offers = $this->coordinates($payload, $mapping['external_offer_id']);
            $items = [];
            foreach ($offers as $coordinate => $offer) {
                if (! $this->compatible('external_offer_id', $offer)) {
                    throw ValidationException::withMessages(['external_offer_id' => 'Código da oferta ausente ou inválido.']);
                }
                $product = $products[$coordinate] ?? null;
                if (! $this->compatible('external_product_id', $product)) {
                    throw ValidationException::withMessages(['external_product_id' => 'ID do produto ausente ou inválido.']);
                }
                $item = ['product_id' => (string) $product, 'offer_id' => (string) $offer];
                $items[json_encode($item, JSON_THROW_ON_ERROR)] = $item;
            }
            $data['commercial_items'] = array_values($items);
        }
        $data['identification_strategy'] = $strategy;
        if (! empty($mapping['external_reference'])) {
            $value = $this->value($payload, $mapping['external_reference']);
            if (! $this->compatible('external_reference', $value)) {
                throw ValidationException::withMessages(['external_reference' => 'Identificador da transação ausente ou inválido.']);
            }
            $data['external_reference'] = (string) $value;
        }

        return $data;
    }

    public function compatible(string $field, mixed $value): bool
    {
        if (in_array($field, ['external_offer_id', 'external_product_id', 'external_reference'], true)) {
            return (is_string($value) || is_int($value)) && trim((string) $value) !== ''
                && (string) $value === trim((string) $value) && mb_strlen((string) $value) <= 255
                && ! preg_match('/[\x00-\x1F\x7F]/', (string) $value);
        }
        if (! is_string($value) || trim($value) === '') {
            return false;
        }
        if ($field === 'whatsapp') {
            try {
                app(CourseAccess::class)->whatsapp($value);

                return strlen($value) <= 40;
            } catch (ValidationException) {
                return false;
            }
        }

        return Validator::make([$field => $value], [$field => $field === 'email' ? 'required|email:rfc|max:255' : 'required|string|max:255'])->passes();
    }

    public function offerHash(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    public function identityHash(?string $product, string $offer): string
    {
        return $this->hashedIdentity($product === null ? null : $this->offerHash($product), $this->offerHash($offer));
    }

    private function hashedIdentity(?string $productHash, string $offerHash): string
    {
        return hash('sha256', json_encode([$productHash, $offerHash], JSON_THROW_ON_ERROR));
    }

    public function validateCommercialPaths(array $mapping): void
    {
        $ancestors = [];
        foreach (['external_product_id', 'external_offer_id'] as $field) {
            $segments = $mapping[$field] ?? [];
            if ($segments === []) {
                throw ValidationException::withMessages(['mappingData.'.$field => 'Selecione um campo compatível.']);
            }
            $lastWildcard = null;
            foreach ($segments as $index => $segment) {
                if ($segment === ['wildcard' => true]) {
                    $lastWildcard = $index;
                }
            }
            $ancestors[] = $lastWildcard === null ? [] : array_slice($segments, 0, $lastWildcard + 1);
        }
        if ($ancestors[0] !== $ancestors[1]) {
            throw ValidationException::withMessages(['mappingData.external_product_id' => 'Produto e oferta devem pertencer ao mesmo item da mesma coleção.']);
        }
    }

    /** @return array<string, array{product: ?string, offer: string}> */
    public function commercialSamples(array $fields, array $selection, string $strategy): array
    {
        $offer = $fields[$selection['external_offer_id'] ?? ''] ?? [];
        $samples = [];
        if ($strategy === 'offer_only') {
            foreach ($offer['offers'] ?? [] as $hash => $sample) {
                $samples[$this->hashedIdentity(null, $hash)] = ['product' => null, 'offer' => $sample];
            }

            return $samples;
        }
        $product = $fields[$selection['external_product_id'] ?? ''] ?? [];
        if ($offer === [] || $product === []) {
            return [];
        }
        $this->validateCommercialPaths(['external_offer_id' => $offer['segments'], 'external_product_id' => $product['segments']]);
        foreach ($offer['identifiers'] ?? [] as $coordinate => $identifier) {
            $paired = $product['identifiers'][$coordinate] ?? null;
            if ($paired !== null) {
                $samples[$this->hashedIdentity($paired['hash'], $identifier['hash'])] = ['product' => $paired['sample'], 'offer' => $identifier['sample']];
            }
        }

        return $samples;
    }

    /** @return array<string, mixed> */
    private function coordinates(mixed $value, array $segments, array $indices = []): array
    {
        if ($segments === []) {
            return [json_encode($indices, JSON_THROW_ON_ERROR) => $value];
        }
        $segment = array_shift($segments);
        if ($segment === ['wildcard' => true]) {
            if (! is_array($value)) {
                return [json_encode($indices, JSON_THROW_ON_ERROR) => null];
            }
            $values = [];
            foreach ($value as $index => $item) {
                $values += $this->coordinates($item, $segments, [...$indices, $index]);
            }

            return $values;
        }
        $next = is_string($segment) && ! $this->sensitive($segment) && $value instanceof stdClass && property_exists($value, $segment)
            ? $value->{$segment} : null;

        return $this->coordinates($next, $segments, $indices);
    }

    private function checkSize(stdClass|array $object, int &$visited): void
    {
        foreach ($object as $value) {
            if (++$visited > 500) {
                throw ValidationException::withMessages(['payload' => 'O JSON deve ter no máximo 500 campos.']);
            }
            if ($value instanceof stdClass || is_array($value)) {
                $this->checkSize($value, $visited);
            }
        }
    }

    private function value(stdClass $payload, array $segments): mixed
    {
        if ($segments === [] || count($segments) > 20) {
            return null;
        }

        return $this->traverse($payload, $segments);
    }

    private function traverse(mixed $value, array $segments): mixed
    {
        if ($segments === []) {
            return $value;
        }
        $segment = array_shift($segments);
        if ($segment === ['wildcard' => true]) {
            if (! is_array($value)) {
                return null;
            }
            $values = [];
            foreach ($value as $item) {
                $resolved = $this->traverse($item, $segments);
                array_push($values, ...(is_array($resolved) ? $resolved : [$resolved]));
            }

            return $values;
        }
        if (! is_string($segment) || $this->sensitive($segment) || ! $value instanceof stdClass || ! property_exists($value, $segment)) {
            return null;
        }

        return $this->traverse($value->{$segment}, $segments);
    }

    public function pathLabel(array $segments): string
    {
        return implode(' → ', array_map(fn (mixed $segment): string => is_array($segment) ? '*' : $segment, $segments));
    }

    private function walk(stdClass|array $object, array $segments, array &$fields, int &$visited): void
    {
        foreach ($object as $key => $value) {
            if (++$visited > 500) {
                throw ValidationException::withMessages(['payload' => 'O JSON deve ter no máximo 500 campos.']);
            }
            if (! is_array($object) && $this->sensitive((string) $key)) {
                continue;
            }
            $path = [...$segments, is_array($object) ? ['wildcard' => true] : (string) $key];
            if ($value instanceof stdClass || is_array($value)) {
                $this->walk($value, $path, $fields, $visited);
            } elseif (is_string($value) || is_int($value)) {
                $valid = [];
                $samples = [];
                $id = hash('sha256', json_encode($path, JSON_THROW_ON_ERROR));
                $collection = in_array(['wildcard' => true], $path, true);
                foreach ([...array_keys(self::fields('product_offer')), 'external_reference'] as $field) {
                    $valid[$field] = (! $collection || in_array($field, ['external_offer_id', 'external_product_id'], true)) && $this->compatible($field, $value)
                        && ($fields[$id]['valid'][$field] ?? true);
                    $samples[$field] = $this->mask((string) $value, $field);
                }
                $hash = $this->compatible('external_offer_id', $value) ? $this->offerHash((string) $value) : null;
                $offers = $fields[$id]['offers'] ?? [];
                if ($hash !== null) {
                    $offers[$hash] = $samples['external_offer_id'];
                }
                $fields[$id] = ['segments' => $path, 'label' => $this->pathLabel($path), 'samples' => $samples, 'valid' => $valid,
                    'offer_hash' => $hash, 'offers' => $offers];
            }
        }
    }

    private function sensitive(string $key): bool
    {
        return (bool) preg_match('/password|passwd|senha|secret|segredo|token|hottok|auth|bearer|credential|api.?key|(^|[_-])key($|[_-])|signature|assinatura|card|cart[aã]o|cvv|cvc|pan$|cpf|document|cookie|session/i', $key);
    }

    private function mask(string $value, string $field): string
    {
        if ($field === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
            [$user, $domain] = explode('@', $value, 2);

            return mb_substr($user, 0, 1).'***@'.Str::limit($domain, 80);
        }
        if ($field === 'name') {
            return mb_substr(trim($value), 0, 1).'***';
        }

        return mb_substr($value, 0, 1).'***'.(mb_strlen($value) > 5 ? mb_substr($value, -4) : '');
    }
}
