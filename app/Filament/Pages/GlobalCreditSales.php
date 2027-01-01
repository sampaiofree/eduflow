<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Schools\SchoolResource;
use App\Services\GlobalCreditPlans;
use App\Services\LicensingOfferWriter;
use App\Services\LicensingSettings;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use App\Services\SchoolIntegrationConnections;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class GlobalCreditSales extends Page
{
    protected static ?string $title = 'Venda de créditos globais';

    protected static ?string $slug = 'creditos-globais';

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::FINANCE_NAVIGATION_GROUP;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected string $view = 'filament.pages.global-credit-sales';

    #[Locked]
    public ?string $draft = null;

    #[Locked]
    public ?int $packageId = null;

    public array $plan = ['publish' => false];

    #[Locked]
    public ?int $originalPricePackageId = null;

    public string $originalPrice = '';

    private const string PRICE_FORMAT = 'regex:/^[0-9]{1,7}(?:[.,][0-9]{1,2})?$/D';

    public static function shouldRegisterNavigation(): bool
    {
        return app(SchoolContext::class)->adminMode() === null && parent::shouldRegisterNavigation();
    }

    public static function canAccess(): bool
    {
        $school = app(SchoolContext::class)->current();

        return PartnerSettings::canAccess() && app(LicensingSettings::class)->producerEnabled($school);
    }

    public function editDraft(string $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clearForm();
        $this->plan = app(GlobalCreditPlans::class)->drafts()[$id] ?? abort(404);
        $this->draft = $id;
        $this->formatPrices();
    }

    public function editPackage(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $package = app(GlobalCreditPlans::class)->packages()->where('global_credits', true)->findOrFail($id);
        $mapping = app(LicensingOfferWriter::class)->globalMappings($package->offer->producer, [$id])->get($id);

        $this->clearForm();
        $this->packageId = $id;
        $this->plan = $package->only(GlobalCreditPlans::PACKAGE_FIELDS) + [
            'publish' => true,
            'external_product_id' => $mapping?->external_product_id,
            'external_offer_id' => $mapping?->external_offer_id,
        ];
        $this->formatPrices();
    }

    private function formatPrices(): void
    {
        $this->plan['price'] = number_format($this->plan['price_cents'] / 100, 2, ',', '');
        $this->plan['original_price'] = isset($this->plan['original_price_cents'])
            ? number_format($this->plan['original_price_cents'] / 100, 2, ',', '') : '';
    }

    public function clearForm(): void
    {
        $this->reset('draft', 'plan', 'packageId', 'originalPricePackageId', 'originalPrice');
        $this->resetValidation();
    }

    private function priceInCents(?string $price): ?int
    {
        if (blank($price)) {
            return null;
        }

        $parts = explode('.', str_replace(',', '.', $price));

        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'plan.price' => ['required', self::PRICE_FORMAT],
            'plan.original_price' => ['nullable', self::PRICE_FORMAT],
        ], [
            'plan.price.regex' => 'Informe o preço em reais, por exemplo 149,90.',
            'plan.original_price.regex' => 'Informe o preço original em reais, por exemplo 199,90.',
        ]);
        $this->plan['price_cents'] = $this->priceInCents($this->plan['price']);
        $this->plan['original_price_cents'] = $this->priceInCents($this->plan['original_price'] ?? null);

        try {
            $plans = app(GlobalCreditPlans::class);
            if ($this->packageId !== null) {
                $plans->update($this->packageId, $this->plan);
                $message = 'Pacote atualizado';
            } else {
                $plans->save($this->plan, $this->draft);
                $message = $this->plan['publish'] ? 'Pacote publicado' : 'Rascunho salvo';
            }
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => ['plan.'.($field === 'original_price_cents' ? 'original_price' : $field) => $messages])->all());
        }
        Notification::make()->title($message)->success()->send();
        $this->clearForm();
    }

    public function editOriginalPrice(?int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $package = $id === null ? null : app(GlobalCreditPlans::class)->packages()->where('global_credits', true)->findOrFail($id);
        $this->originalPricePackageId = $id;
        $this->originalPrice = $package?->original_price_cents ? number_format($package->original_price_cents / 100, 2, ',', '') : '';
        $this->resetValidation('originalPrice');
    }

    public function saveOriginalPrice(): void
    {
        abort_unless(static::canAccess() && $this->originalPricePackageId !== null, 403);
        $this->validate(['originalPrice' => ['nullable', self::PRICE_FORMAT]], [
            'originalPrice.regex' => 'Informe o preço original em reais, por exemplo 199,90.',
        ]);
        try {
            app(GlobalCreditPlans::class)->setOriginalPrice($this->originalPricePackageId, $this->priceInCents($this->originalPrice));
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['originalPrice' => $exception->validator->errors()->first()]);
        }

        Notification::make()->title(blank($this->originalPrice) ? 'Preço original removido' : 'Preço original atualizado')->success()->send();
        $this->editOriginalPrice(null);
    }

    public function setEnabled(int $id, bool $enabled): void
    {
        app(GlobalCreditPlans::class)->setEnabled($id, $enabled);
        Notification::make()->title($enabled ? 'Pacote reativado' : 'Pacote pausado')->success()->send();
    }

    public function testChait(): void
    {
        abort_unless(static::canAccess(), 403);
        $school = app(SchoolContext::class)->requireCurrent();
        try {
            app(SchoolIntegrationConnections::class)->testChait($school, credits: true);
        } catch (ValidationException $exception) {
            Notification::make()->title('Teste não concluído')->body($exception->validator->errors()->first())->danger()->send();

            return;
        }
        Notification::make()->title('Amostra de créditos recebida pelo Chait')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $school = app(SchoolContext::class)->requireCurrent();
        $plans = app(GlobalCreditPlans::class);
        $count = app(PartnerCatalog::class)->catalog()->count();
        $writer = app(LicensingOfferWriter::class);
        $checks = $writer->globalChecks($school, $count);
        $packages = $plans->packages()->where('global_credits', true)->get();

        return compact('school', 'checks', 'count', 'packages') + [
            'drafts' => $plans->drafts(),
            'publicRegistration' => app(PartnerPlatform::class)->open(),
            'mappings' => $writer->globalMappings($school, $packages->modelKeys()),
            'chaitReady' => $school->chait_enabled && $school->chait_verified_at,
            'integrations' => SchoolResource::getUrl('integrations', ['record' => $school]),
            'webhooks' => SchoolResource::getUrl('webhooks', ['record' => $school]),
        ];
    }
}
