<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Pages\GlobalCreditSales;
use App\Filament\Pages\PartnerSettings;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Content;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Services\CatalogEditions;
use App\Services\CatalogMaterials;
use App\Services\CourseFiles;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerCatalog;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ManageLicensing extends Page
{
    use InteractsWithRecord;
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    protected static ?string $title = 'Licenciamento';

    protected string $view = 'filament.resources.courses.pages.manage-licensing';

    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $offer = $this->offer();
        $items = $offer ? app(LicensingOfferWriter::class)->items($offer) : collect();
        $this->form->fill(['headline' => $offer?->headline ?? $this->record->title, 'summary' => $offer?->summary ?? $this->record->description, 'selection_mode' => $offer?->selection_mode ?? 'all', 'recovery_policy' => $offer?->recovery_policy ?? LicensingOffer::DEFAULT_RECOVERY_POLICY, 'content_ids' => $items->pluck('content_id')->all(), 'free_ceilings' => $items->pluck('free_ceiling', 'content_id')->all() + $this->record->contents()->where('status', 'published')->pluck('access_level', 'id')->all()]);
    }

    public function offer(): ?LicensingOffer
    {
        return app(LicensingOfferWriter::class)->find($this->getRecord());
    }

    public function form(Schema $schema): Schema
    {
        $this->offer();
        $contents = $this->getRecord()->contents()->where('status', 'published')->with('module')->orderBy('type')->orderBy('sort_order')->get();

        return $schema->statePath('data')->components([
            Section::make('Conteúdo')->description('Escolha as aulas e apostilas publicadas que as escolas poderão usar. O curso pode ficar em rascunho.')->schema([
                Select::make('selection_mode')->label('Conteúdo licenciado')->options(['all' => 'Todo o curso (inclui novos itens)', 'selected' => 'Escolher aulas e apostilas'])->required()->live(),
                CheckboxList::make('content_ids')->label('Itens disponíveis')->options($contents->mapWithKeys(fn (Content $item): array => [$item->id => ($item->type === 'video' ? 'Aula' : 'Apostila').' · '.($item->module?->title ?? 'Sem módulo').' · '.$item->title])->all())->bulkToggleable()->visible(fn ($get): bool => $get('selection_mode') === 'selected'),
                Section::make('Amostras gratuitas')->collapsed()->schema($contents->map(fn (Content $item) => Select::make('free_ceilings.'.$item->id)->label($item->title)->options(Content::LEVELS)->default($item->access_level))->all()),
            ]),
            Section::make('Apresentação para escolas')->schema([
                TextInput::make('headline')->label('Título')->required()->maxLength(255),
                Textarea::make('summary')->label('Resumo')->maxLength(5000),
            ]),
            Section::make('Pacotes específicos deste curso · Cancelamento')->collapsed()->schema([
                Toggle::make('recovery_policy.enabled')->label('Recuperar crédito no cancelamento'),
                TextInput::make('recovery_policy.days')->label('Prazo em dias')->integer()->minValue(0)->maxValue(365)->required(),
                TextInput::make('recovery_policy.limit')->label('Recuperações por crédito')->integer()->minValue(0)->maxValue(10)->required(),
                Toggle::make('recovery_policy.free')->label('Permitir a devolução de créditos gratuitos no cancelamento')
                    ->helperText('Com a opção desligada, cada crédito gratuito é de uso único. Cancelar a matrícula não devolve o crédito ao saldo. A alteração vale para novos pedidos.'),
                Toggle::make('recovery_policy.block_certificate')->label('Bloquear após emissão de certificado'),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        unset($data['recovery_policy']['timezone']);
        app(LicensingOfferWriter::class)->save($this->getRecord(), $data);
        Notification::make()->title('Configuração salva')->success()->send();
    }

    protected function getViewData(): array
    {
        $offer = $this->offer();
        $packages = $offer?->packages()->where('global_credits', false)->with('offer.producer')->orderByDesc('enabled')->orderByDesc('id')->get() ?? collect();
        $writer = app(LicensingOfferWriter::class);

        return [
            'offer' => $offer,
            'materials' => $offer?->catalog_status === 'available' ? app(CatalogEditions::class)->statuses([$offer->id])[$offer->id] : null,
            'pageAvailable' => $offer && $writer->available($offer),
            'packages' => $packages,
            'needsPayment' => $packages->filter(fn (LicensingPackage $package): bool => $package->enabled && ! $package->is_free && ! $writer->paidReady($package))->keyBy('id'),
            'hasContent' => $offer && app(PartnerCatalog::class)->items()->where('i.offer_id', $offer->id)->exists(),
            'settingsUrl' => PartnerSettings::canAccess() ? PartnerSettings::getUrl(['section' => 'schools']) : null,
            'globalUrl' => GlobalCreditSales::canAccess() ? GlobalCreditSales::getUrl() : null,
        ];
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->title;
    }

    public function retryMaterials(): void
    {
        abort_unless(auth()->user()->is_superadmin, 403);
        $offer = $this->offer();
        abort_unless($offer?->catalog_status === 'available', 404);
        app(CatalogMaterials::class)->schedule($offer, app(LicensingOfferWriter::class)->items($offer));
        Notification::make()->title('Preparação das apostilas retomada')->success()->send();
    }

    public function catalogAction(): Action
    {
        return Action::make('catalog')->label(fn (): string => $this->offer()?->catalog_status === 'available' ? 'Gerenciar vitrine' : 'Disponibilizar para escolas')
            ->modalSubmitActionLabel('Atualizar vitrine')
            ->visible(fn (): bool => auth()->user()->is_superadmin && $this->offer() !== null)->fillForm(fn (): array => ['status' => $this->offer()->catalog_status ?? 'available', 'template' => (bool) $this->offer()->commercial_template])->schema([
                Select::make('status')->label('Vitrine de escolas')->options(['available' => 'Disponibilizar para escolas', 'partial' => 'Retirar com bloqueio parcial', 'commercial' => 'Retirar com bloqueio comercial'])->required()->live(),
                Toggle::make('template')->label('Preparar curso pronto para venda')->helperText('Autorizo a capa, os textos e os planos revisados para reutilização. Confira marcas, contatos e links antes de continuar.')->visible(fn ($get): bool => $get('status') === 'available'),
                Textarea::make('reason')->label('Motivo do bloqueio')->maxLength(500)->required()->visible(fn ($get): bool => $get('status') !== 'available'),
            ])->action(function (array $data): void {
                app(PartnerCatalog::class)->publish($this->offer(), $data['status'], $data['template'] ?? false, $data['reason'] ?? '');
                Notification::make()->title('Catálogo atualizado')->success()->send();
            });
    }

    public function previewAction(): Action
    {
        return Action::make('preview')->label('Prévia')->color('gray')->url(fn (): ?string => ($offer = $this->offer()) ? route('licensing.preview', $offer->public_key) : null)->openUrlInNewTab()->visible(fn (): bool => $this->offer() !== null);
    }

    public function publishAction(): Action
    {
        return Action::make('publish')->label(fn (): string => $this->offer()?->enabled ? 'Publicar alterações' : 'Publicar página')->visible(fn (): bool => $this->offer() !== null)->requiresConfirmation()->action(function (): void {
            $offer = $this->offer();
            abort_unless($offer, 404);
            app(LicensingOfferWriter::class)->publish($offer, true);
            Notification::make()->title('Página atualizada')->success()->send();
        });
    }

    public function withdrawAction(): Action
    {
        return Action::make('withdraw')->label('Retirar página')->color('gray')->requiresConfirmation()->visible(fn (): bool => (bool) $this->offer()?->enabled)->action(fn () => app(LicensingOfferWriter::class)->publish($this->offer(), false));
    }

    public function coverAction(): Action
    {
        return Action::make('cover')->label('Capa da oferta')->color('gray')->visible(fn (): bool => $this->offer() !== null)->schema([FileUpload::make('cover')->label('Imagem da oferta')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)->maxSize(config('eduflow.image_max_kb'))->storeFiles(false)->helperText('Deixe em branco para usar a capa do curso.')])->action(function (array $data): void {
            app(LicensingOfferWriter::class)->saveCover($this->offer(), $data['cover'] ?? null);
            Notification::make()->title('Capa atualizada')->success()->send();
        });
    }

    public function copyLinkAction(): Action
    {
        return Action::make('copyLink')->label('Copiar link')->color('gray')->visible(fn (): bool => (bool) $this->offer()?->enabled)->fillForm(fn (): array => ['url' => route('licensing.show', $this->offer()->public_key)])->schema([TextInput::make('url')->readOnly()->copyable()])->modalSubmitAction(false);
    }

    public function packageAction(): Action
    {
        return Action::make('package')->label('Adicionar pacote')->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Editar pacote' : 'Adicionar pacote')->modalSubmitActionLabel('Salvar pacote')->fillForm(function (array $arguments): array {
            $offer = $this->offer();

            return isset($arguments['id']) ? $offer->packages()->findOrFail($arguments['id'])->only(['label', 'quantity', 'is_free', 'price_cents', 'validity_days', 'checkout_url', 'enabled']) : ['is_free' => true, 'quantity' => 5, 'price_cents' => 0, 'enabled' => true];
        })->schema([
            TextInput::make('label')->label('Nome')->required()->maxLength(255),
            TextInput::make('quantity')->label('Quantidade de créditos')->integer()->minValue(1)->maxValue(10000)->required(),
            Toggle::make('is_free')->label('Gratuito')->live(),
            TextInput::make('price_cents')->label('Preço em reais')->prefix('R$')->required()->inputMode('decimal')->formatStateUsing(fn ($state): ?string => $state === null ? null : intdiv((int) $state, 100).','.str_pad((string) ((int) $state % 100), 2, '0', STR_PAD_LEFT))->rules(['regex:/^[0-9]+(?:[.,][0-9]{1,2})?$/'])->dehydrateStateUsing(function ($state): int {
                $parts = explode('.', str_replace(',', '.', (string) $state));

                return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
            })->visible(fn ($get): bool => ! $get('is_free')),
            TextInput::make('checkout_url')->label('Link de pagamento (HTTPS)')->url()->rule('url:https')->maxLength(2048)
                ->required(fn ($get): bool => ! $get('is_free'))->visible(fn ($get): bool => ! $get('is_free'))
                ->validationMessages(['required' => 'Informe o link de checkout HTTPS para o pacote pago.', 'url' => 'Informe um link de checkout HTTPS válido.']),
            TextInput::make('validity_days')->label('Validade em dias')->integer()->minValue(1)->maxValue(3650)->helperText('Deixe em branco para que os créditos não expirem.'),
            Toggle::make('enabled')->label('Disponível'),
        ])->action(function (array $data, array $arguments, Schema $schema): void {
            $offer = $this->offer();
            abort_unless($offer, 404);
            $data['price_cents'] = $data['is_free'] ? 0 : (int) $data['price_cents'];
            try {
                app(LicensingOfferWriter::class)->savePackage($offer, $data, isset($arguments['id']) ? (int) $arguments['id'] : null);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => [$schema->getStatePath().'.'.$field => $messages])
                    ->all());
            }
            Notification::make()->title('Pacote salvo')->success()->send();
        });
    }

    public function integrationsUrl(): string
    {
        return SchoolResource::getUrl('integrations', ['record' => $this->getRecord()->school_id]);
    }
}
