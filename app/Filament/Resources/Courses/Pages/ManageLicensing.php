<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Content;
use App\Models\LicensingOffer;
use App\Services\CourseFiles;
use App\Services\LicensingOfferWriter;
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
use Illuminate\Support\Collection;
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
            Section::make('Conteúdo')->schema([
                Select::make('selection_mode')->label('Conteúdo licenciado')->options(['all' => 'Todo o curso (inclui novos itens)', 'selected' => 'Escolher aulas e apostilas'])->required()->live(),
                CheckboxList::make('content_ids')->label('Itens disponíveis')->options($contents->mapWithKeys(fn (Content $item): array => [$item->id => ($item->type === 'video' ? 'Aula' : 'Apostila').' · '.($item->module?->title ?? 'Sem módulo').' · '.$item->title])->all())->bulkToggleable()->visible(fn ($get): bool => $get('selection_mode') === 'selected'),
                Section::make('Amostras gratuitas')->collapsed()->schema($contents->map(fn (Content $item) => Select::make('free_ceilings.'.$item->id)->label($item->title)->options(Content::LEVELS)->default($item->access_level))->all()),
            ]),
            Section::make('Página de apresentação')->schema([
                TextInput::make('headline')->label('Título')->required()->maxLength(255),
                Textarea::make('summary')->label('Resumo')->maxLength(5000),
            ]),
            Section::make('Configurações avançadas')->collapsed()->schema([
                Toggle::make('recovery_policy.enabled')->label('Recuperar crédito no cancelamento'),
                TextInput::make('recovery_policy.days')->label('Prazo em dias')->integer()->minValue(0)->maxValue(365)->required(),
                TextInput::make('recovery_policy.limit')->label('Recuperações por crédito')->integer()->minValue(0)->maxValue(10)->required(),
                Toggle::make('recovery_policy.free')->label('Incluir créditos gratuitos'),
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

    public function packages(): Collection
    {
        return $this->offer()?->packages()->orderByDesc('enabled')->orderByDesc('id')->get() ?? collect();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Prévia')->url(fn (): ?string => ($offer = $this->offer()) ? route('licensing.preview', $offer->public_key) : null)->openUrlInNewTab()->visible(fn (): bool => $this->offer() !== null),
            Action::make('publish')->label(fn (): string => $this->offer()?->enabled ? 'Publicar alterações' : 'Publicar página')->visible(fn (): bool => $this->offer() !== null)->requiresConfirmation()->action(function (): void {
                $offer = $this->offer();
                abort_unless($offer, 404);
                app(LicensingOfferWriter::class)->publish($offer, true);
                Notification::make()->title('Página atualizada')->success()->send();
            }),
            Action::make('withdraw')->label('Retirar página')->color('gray')->requiresConfirmation()->visible(fn (): bool => (bool) $this->offer()?->enabled)->action(fn () => app(LicensingOfferWriter::class)->publish($this->offer(), false)),
            Action::make('cover')->label('Capa da oferta')->visible(fn (): bool => $this->offer() !== null)->schema([FileUpload::make('cover')->label('Imagem da oferta')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)->maxSize(config('eduflow.image_max_kb'))->storeFiles(false)->helperText('Deixe em branco para usar a capa do curso.')])->action(function (array $data): void {
                app(LicensingOfferWriter::class)->saveCover($this->offer(), $data['cover'] ?? null);
                Notification::make()->title('Capa atualizada')->success()->send();
            }),
            Action::make('copyLink')->label('Copiar link')->visible(fn (): bool => (bool) $this->offer()?->enabled)->fillForm(fn (): array => ['url' => route('licensing.show', $this->offer()->public_key)])->schema([TextInput::make('url')->readOnly()->copyable()])->modalSubmitAction(false),
        ];
    }

    public function packageAction(): Action
    {
        return Action::make('package')->label('Adicionar pacote')->modalSubmitActionLabel('Salvar pacote')->fillForm(function (array $arguments): array {
            $offer = $this->offer();

            return isset($arguments['id']) ? $offer->packages()->findOrFail($arguments['id'])->only(['label', 'quantity', 'is_free', 'price_cents', 'validity_days', 'checkout_url', 'enabled']) : ['is_free' => true, 'quantity' => 5, 'price_cents' => 0, 'enabled' => true];
        })->schema([
            TextInput::make('label')->label('Nome')->required()->maxLength(255),
            TextInput::make('quantity')->label('Créditos')->integer()->minValue(1)->maxValue(10000)->required(),
            Toggle::make('is_free')->label('Gratuito')->live(),
            TextInput::make('price_cents')->label('Preço em reais')->prefix('R$')->required()->inputMode('decimal')->formatStateUsing(fn ($state): ?string => $state === null ? null : intdiv((int) $state, 100).','.str_pad((string) ((int) $state % 100), 2, '0', STR_PAD_LEFT))->rules(['regex:/^[0-9]+(?:[.,][0-9]{1,2})?$/'])->dehydrateStateUsing(function ($state): int {
                $parts = explode('.', str_replace(',', '.', (string) $state));

                return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
            })->visible(fn ($get): bool => ! $get('is_free')),
            TextInput::make('checkout_url')->label('Link de checkout')->url()->rule('url:https')->maxLength(2048)
                ->required(fn ($get): bool => ! $get('is_free'))->visible(fn ($get): bool => ! $get('is_free'))
                ->validationMessages(['required' => 'Informe o link de checkout HTTPS para o pacote pago.', 'url' => 'Informe um link de checkout HTTPS válido.']),
            TextInput::make('validity_days')->label('Validade em dias')->integer()->minValue(1)->maxValue(3650)->helperText('Deixe em branco para sem vencimento.'),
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
