<?php

namespace App\Services;

use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GlobalCreditPlans
{
    public const BADGES = ['Mais popular', 'Melhor custo-benefício'];

    public const array PACKAGE_FIELDS = [
        'label', 'description', 'sales_badge', 'quantity', 'bonus_credits',
        'price_cents', 'original_price_cents', 'validity_days', 'checkout_url',
    ];

    public function __construct(private PartnerPlatform $platform, private LicensingSettings $settings, private LicenseActivation $activation) {}

    public function canBuy(?User $user): bool
    {
        return $user && $user->status === 'active' && ! $user->is_superadmin && $this->settings->allowsBuyer($user->email)
            && $this->activation->eligibleSchools($user, app(SchoolCapabilities::class)->officialSchoolId() ?? 0, true)->isNotEmpty();
    }

    public function packages(): Builder
    {
        $official = app(SchoolCapabilities::class)->officialSchoolId();

        return LicensingPackage::whereHas('offer', fn (Builder $query) => $query->where('producer_school_id', $official))
            ->where('is_free', false)->whereNotNull('published_at')->with('offer.producer')->orderBy('quantity')->orderBy('id');
    }

    /** @return Collection<int, object> */
    public function storefront(bool $canBuy): Collection
    {
        $selected = $this->platform->options()['packages'];
        $packages = $this->packages()->where('enabled', true)
            ->where(fn (Builder $query) => $query->where('global_credits', true)->orWhereIn('id', $selected))->get();

        $global = $packages->where('global_credits', true);
        $writer = app(LicensingOfferWriter::class);
        $producer = $global->first()?->offer->producer;
        $ready = $producer && ! in_array(false, $writer->globalChecks($producer), true)
            ? $writer->globalMappings($producer, $global->modelKeys()) : collect();

        return $packages->map(function (LicensingPackage $package) use ($canBuy, $ready): object {
            $available = $package->global_credits
                ? $ready->has($package->id) && filled($package->checkout_url)
                : $this->activation->paidPackageAvailable($package);
            $demo = app()->environment('local') && $package->global_credits
                && $package->checkout_url === route('global-credits.show').'#demonstracao-'.$package->quantity;

            return (object) ($package->only(['id', 'label', 'description', 'quantity', 'bonus_credits', 'sales_badge', 'price_cents', 'original_price_cents', 'validity_days']) + [
                'available' => $available,
                'demo' => $demo,
                'checkout_url' => $available && $canBuy ? $package->checkout_url : null,
            ]);
        });
    }

    public function drafts(bool $lock = false): array
    {
        $query = DB::table('platform_settings')->where('id', 1);
        $json = ($lock ? $query->lockForUpdate() : $query)->value('credit_plans');

        return json_decode($json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }

    private function official(): School
    {
        $school = app(LicensingContext::class)->producer();
        abort_unless(auth()->user()->is_superadmin && app(SchoolCapabilities::class)->isOfficial($school), 403);

        return $school;
    }

    private function validatedPlan(array $input): array
    {
        $data = Validator::make($input, [
            'description' => 'nullable|string|max:1000',
            'label' => 'required|string|max:255', 'quantity' => 'required|integer|between:1,10000',
            'bonus_credits' => 'nullable|integer|between:0,9999',
            'sales_badge' => ['nullable', 'string', Rule::in(self::BADGES)],
            'price_cents' => 'required|integer|between:1,999999999', 'validity_days' => 'nullable|integer|between:1,3650',
            'publish' => 'required|boolean', 'checkout_url' => 'required_if:publish,1,true|nullable|url:https|max:2048',
            'external_product_id' => 'required_if:publish,1,true|nullable|string|max:255',
            'external_offer_id' => 'required_if:publish,1,true|nullable|string|max:255',
        ], [
            'label.required' => 'Informe o nome do pacote.',
            'description.max' => 'Use até 1.000 caracteres na descrição.',
            'quantity.between' => 'Informe de 1 a 10.000 créditos.',
            'bonus_credits.integer' => 'Informe uma quantidade inteira de créditos de bônus.',
            'bonus_credits.between' => 'Informe de 0 a 9.999 créditos de bônus.',
            'sales_badge.in' => 'Escolha um dos selos disponíveis.',
            'price_cents.between' => 'Informe um preço positivo de até R$ 9.999.999,99.',
            'validity_days.between' => 'Informe um prazo entre 1 e 3.650 dias ou deixe em branco.',
            'checkout_url.required_if' => 'Informe o link de pagamento para publicar.',
            'checkout_url.url' => 'Use o endereço HTTPS do checkout.',
            'external_product_id.required_if' => 'Informe o ID do produto na Kavoo.',
            'external_offer_id.required_if' => 'Informe o ID da oferta na Kavoo.',
        ])->validate();
        if (parse_url($data['checkout_url'] ?? '', PHP_URL_USER) !== null) {
            throw ValidationException::withMessages(['checkout_url' => 'Use um link de checkout sem credenciais.']);
        }
        $data['description'] = filled($data['description'] ?? null) ? trim($data['description']) : null;
        $data['validity_days'] = filled($data['validity_days'] ?? null) ? (int) $data['validity_days'] : null;
        $data['sales_badge'] = ($data['sales_badge'] ?? '') ?: null;
        $data['original_price_cents'] = $this->originalPrice($input['original_price_cents'] ?? null, (int) $data['price_cents']);
        $data['bonus_credits'] = (int) ($data['bonus_credits'] ?? 0);
        if ($data['quantity'] + $data['bonus_credits'] > 10000) {
            throw ValidationException::withMessages(['bonus_credits' => 'O total com bônus deve ser de até 10.000 créditos.']);
        }

        return $data;
    }

    public function save(array $input, ?string $draftId = null): void
    {
        $school = $this->official();
        $data = $this->validatedPlan($input);

        DB::transaction(function () use ($school, $data, $draftId): void {
            School::lockForUpdate()->findOrFail($school->id);
            $drafts = $this->drafts(true);
            abort_if($draftId !== null && ! isset($drafts[$draftId]), 404);

            if ($data['publish']) {
                $package = $this->publish($school, $data);
                unset($drafts[$draftId]);
                $this->platform->audit($school->id, 'global_package_published', ['package' => $package->id]);
            } else {
                $drafts[$draftId ?? (string) Str::ulid()] = $data;
            }
            DB::table('platform_settings')->where('id', 1)->update(['credit_plans' => json_encode($drafts, JSON_THROW_ON_ERROR)]);
        }, 3);
    }

    public function update(int $id, array $input): void
    {
        $school = $this->official();
        $data = $this->validatedPlan(['publish' => true] + $input);

        DB::transaction(function () use ($school, $id, $data): void {
            School::lockForUpdate()->findOrFail($school->id);
            $package = $this->packages()->where('global_credits', true)->lockForUpdate()->findOrFail($id);
            $mapping = app(LicensingOfferWriter::class)->globalMappings($school, [$id])->get($id);

            $offerChanged = $mapping && ($mapping->external_product_id !== $data['external_product_id']
                || $mapping->external_offer_id !== $data['external_offer_id']);

            if ($offerChanged) {
                $enabled = $package->enabled;
                $package->forceFill(['enabled' => false])->save();
                $package = $this->publish($school, $data, $enabled);
            } else {
                if ($package->enabled || $package->checkout_url !== $data['checkout_url']) {
                    $this->validateCheckout($data['checkout_url'], $id);
                }
                $package->forceFill(Arr::only($data, self::PACKAGE_FIELDS));
                if ($package->isDirty(['quantity', 'bonus_credits', 'price_cents', 'validity_days'])
                    && DB::table('licensing_order_items')->where('package_id', $id)->exists()) {
                    throw ValidationException::withMessages(['external_offer_id' => 'Este pacote já tem pedidos. Para alterar preço de venda, créditos, bônus ou validade, informe uma nova oferta da Kavoo.']);
                }
                $package->save();
                if (! $mapping) {
                    $this->linkCheckout($school, $package, $data);
                }
            }
            $this->platform->audit($school->id, 'global_package_updated', ['package' => $package->id, 'previous_package' => $id]);
        }, 3);
    }

    private function publish(School $school, array $data, bool $enabled = true): LicensingPackage
    {
        // O pedido exige uma oferta de origem. A carteira global independe da venda individual desse curso.
        $offer = app(PartnerCatalog::class)->catalog()->orderBy('id')->first();
        if (! $offer) {
            throw ValidationException::withMessages(['publish' => 'Disponibilize ao menos um curso no catálogo antes de publicar o pacote.']);
        }
        $this->validateCheckout($data['checkout_url']);
        $package = app(LicensingOfferWriter::class)->savePackage($offer, $data + ['is_free' => false, 'enabled' => $enabled]);
        $package->forceFill([
            'global_credits' => true, 'published_at' => now(),
            'description' => $data['description'],
            'original_price_cents' => $data['original_price_cents'],
            'bonus_credits' => $data['bonus_credits'], 'sales_badge' => $data['sales_badge'],
        ])->save();
        $this->linkCheckout($school, $package, $data);

        return $package;
    }

    private function linkCheckout(School $school, LicensingPackage $package, array $data): void
    {
        app(PaymentOfferWriter::class)->save($school, [
            'purpose' => 'licensing', 'payment_platform' => 'Kavoo', 'identification_strategy' => 'product_offer',
            'licensing_package_id' => $package->id, 'external_product_id' => $data['external_product_id'],
            'external_offer_id' => $data['external_offer_id'],
        ]);
    }

    private function originalPrice(mixed $original, int $price): ?int
    {
        if ($original === null || $original === '') {
            return null;
        }

        Validator::make(['original_price_cents' => $original, 'price_cents' => $price], [
            'original_price_cents' => 'bail|integer|gt:price_cents|max:999999999',
            'price_cents' => 'integer',
        ], [
            'original_price_cents.integer' => 'Informe um preço original válido.',
            'original_price_cents.gt' => 'O preço original deve ser maior que o preço de venda.',
            'original_price_cents.max' => 'O preço original deve ser de até R$ 9.999.999,99.',
        ])->validate();

        return (int) $original;
    }

    public function setOriginalPrice(int $id, ?int $original): void
    {
        $school = $this->official();
        DB::transaction(function () use ($school, $id, $original): void {
            $package = $this->packages()->where('global_credits', true)->lockForUpdate()->findOrFail($id);
            $price = $this->originalPrice($original, $package->price_cents);
            $package->forceFill(['original_price_cents' => $price])->save();
            $this->platform->audit($school->id, 'global_package_original_price', ['package' => $id, 'original_price_cents' => $price]);
        }, 3);
    }

    private function validateCheckout(string $url, ?int $except = null): void
    {
        if ($this->packages()->where('global_credits', true)->where('enabled', true)->where('checkout_url', $url)
            ->when($except, fn (Builder $query) => $query->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['checkout_url' => 'Este checkout já está em outro pacote ativo. Confira o link da oferta.']);
        }
    }

    public function setEnabled(int $id, bool $enabled): void
    {
        $school = $this->official();
        DB::transaction(function () use ($school, $id, $enabled): void {
            School::lockForUpdate()->findOrFail($school->id);
            $package = $this->packages()->where('global_credits', true)->lockForUpdate()->findOrFail($id);
            if ($enabled) {
                $this->validateCheckout($package->checkout_url, $id);
            }
            $package->forceFill(['enabled' => $enabled])->save();
            $this->platform->audit($school->id, 'global_package_availability', ['package' => $id, 'enabled' => $enabled]);
        }, 3);
    }
}
