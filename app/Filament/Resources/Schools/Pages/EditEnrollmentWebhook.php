<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\PaymentOfferMapping;
use App\Services\EnrollmentWebhookPayload;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use SensitiveParameter;

class EditEnrollmentWebhook extends Page
{
    use InteractsWithRecord, ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    protected static ?string $title = 'Configurar webhook';

    protected string $view = 'filament.resources.schools.pages.edit-enrollment-webhook';

    #[Locked]
    public int $webhookId;

    #[Locked]
    public string $sampleId;

    #[Locked]
    public array $fields = [];

    public array $mappingData = [];

    public string $name = '';

    public static function canAccess(array $parameters = []): bool
    {
        return ManageIntegrations::canAccess($parameters);
    }

    public function mount(int|string $record, int|string $webhook): void
    {
        $this->record = $this->resolveRecord($record);
        $this->webhookId = (int) $webhook;
        $this->sampleId = (string) Str::uuid();
        $current = $this->webhook();
        $this->name = $current->name;
        $this->mappingForm->fill($this->selection($current->mapping ?? []));
    }

    public function nameForm(Schema $schema): Schema
    {
        return $schema->components([TextInput::make('name')->label('Nome do webhook')->required()->maxLength(255)]);
    }

    public function mappingForm(Schema $schema): Schema
    {
        $components = [Section::make('Identificação comercial')->schema([
            Select::make('identification_strategy')->label('Estratégia de identificação')
                ->options(EnrollmentWebhook::IDENTIFICATION_STRATEGIES)->required()->live()
                ->disabled(fn (): bool => $this->webhook()->enrollments()->exists())->dehydrated()
                ->helperText(fn (): string => $this->webhook()->enrollments()->exists()
                    ? 'Este webhook já possui matrículas registradas. Para proteger o histórico de compras, a estratégia de identificação não pode ser alterada. Crie um novo webhook e evite enviar a mesma compra aos dois endpoints.'
                    : 'Produto + oferta é recomendado para novas integrações. Cada estratégia utiliza somente os vínculos correspondentes.'),
        ])];
        foreach (EnrollmentWebhookPayload::fields('product_offer') as $field => $label) {
            $select = $this->fieldSelect($field, $label);
            if ($field === 'external_product_id') {
                $select->visible(fn (): bool => ($this->mappingData['identification_strategy'] ?? null) === 'product_offer')
                    ->required(fn (): bool => ($this->mappingData['identification_strategy'] ?? null) === 'product_offer');
            } else {
                $select->required();
            }
            $components[] = $select;
        }
        $components[] = Section::make('Opções avançadas')->collapsible()->collapsed()->schema([
            $this->fieldSelect('external_reference', 'Identificador da transação (opcional)')
                ->helperText('Se configurado, este campo deverá estar presente em todas as compras. Não altere a estratégia após iniciar as matrículas.'),
        ]);

        return $schema->statePath('mappingData')->components($components);
    }

    public function analyzePayload(#[SensitiveParameter] string $json): bool
    {
        $webhook = $this->webhook();
        try {
            $this->fields = app(EnrollmentWebhookSettings::class)->analyze($webhook, $this->sampleId, $json);
        } catch (ValidationException $exception) {
            $this->addError('payload', $exception->validator->errors()->first());

            return false;
        }
        $this->resetErrorBag();
        $this->suggestMapping();
        Notification::make()->title('Payload analisado — nenhuma matrícula criada')->success()->send();

        return true;
    }

    public function refreshSample(): void
    {
        $webhook = $this->webhook();
        if (! $webhook->isTesting()) {
            return;
        }
        $settings = app(EnrollmentWebhookSettings::class);
        $received = Cache::get($settings->sampleKey($webhook, 'received'));
        if ($received && $received !== $this->fields) {
            $this->fields = $received;
            Cache::put($settings->sampleKey($webhook, $this->sampleId), $received, now()->addMinutes(15));
            $this->suggestMapping();
            Notification::make()->title('Evento recebido — nenhuma matrícula criada')->success()->send();
        }
    }

    public function save(): void
    {
        $webhook = $this->webhook();
        $settings = app(EnrollmentWebhookSettings::class);
        if ($this->fields === [] && $this->mappingData === $this->selection($webhook->mapping ?? []) && $webhook->mapping_validated_at) {
            $settings->rename($webhook, $this->name);
        } else {
            $selection = $this->mappingForm->getState();
            $settings->save($webhook, $this->name, $selection, $this->sampleId, $selection['identification_strategy'] ?? $webhook->identification_strategy);
        }
        Notification::make()->title('Webhook salvo')->body('Ative o recebimento após conferir os vínculos de ofertas.')->success()->send();
    }

    public function revealUrl(): string
    {
        return app(EnrollmentWebhookSettings::class)->url($this->webhook());
    }

    public function activateAction(): Action
    {
        return Action::make('activate')->label(fn (): string => app(EnrollmentWebhookSettings::class)->hasFinancialDestination($this->webhook()) ? 'Ativar recebimento financeiro' : 'Ativar matrícula automática')->color('success')->requiresConfirmation()
            ->visible(fn (): bool => ! $this->webhook()->enabled)
            ->disabled(fn (): bool => ! app(EnrollmentWebhookSettings::class)->canActivate($this->webhook()))
            ->modalDescription('Valide uma compra controlada antes de iniciar a operação. Um JSON colado confirma a interpretação, mas não confirma a entrega da plataforma.')
            ->schema([Checkbox::make('approved_only')->label(fn (): string => app(EnrollmentWebhookSettings::class)->hasFinancialDestination($this->webhook()) ? 'Confirmei a autenticação, aprovação, estorno e chargeback do adaptador financeiro.' : 'Confirmei que a plataforma envia exclusivamente compras aprovadas.')->accepted()->required()])
            ->action(function (array $data): void {
                app(EnrollmentWebhookSettings::class)->activate($this->webhook(), (bool) ($data['approved_only'] ?? false));
                Notification::make()->title('Matrícula automática ativada')->success()->send();
            });
    }

    public function disableAction(): Action
    {
        return Action::make('disable')->label('Desativar webhook')->color('danger')->requiresConfirmation()
            ->visible(fn (): bool => $this->webhook()->enabled)
            ->modalDescription('Compras recebidas enquanto o webhook estiver desativado ou em teste não gerarão matrícula e precisarão de reconciliação manual.')
            ->action(fn () => app(EnrollmentWebhookSettings::class)->disable($this->webhook()));
    }

    public function receiveTestAction(): Action
    {
        return Action::make('receiveTest')->label('Receber evento de teste')->color('gray')->requiresConfirmation()
            ->disabled(fn (): bool => $this->webhook()->enabled)
            ->modalDescription('A URL aguardará um exemplo por 15 minutos, sem criar alunos ou matrículas. Compras recebidas nesse período precisam ser reconciliadas manualmente. O webhook não será ativado automaticamente.')
            ->action(fn () => app(EnrollmentWebhookSettings::class)->startTest($this->webhook()));
    }

    public function rotateUrlAction(): Action
    {
        return Action::make('rotateUrl')->label('Regenerar URL')->color('gray')->requiresConfirmation()
            ->modalDescription('A URL antiga deixará de funcionar imediatamente. O webhook será desativado até você validar uma amostra novamente e atualizar a plataforma.')
            ->action(function (): void {
                app(EnrollmentWebhookSettings::class)->rotate($this->webhook());
                $this->dispatch('enrollment-webhook-url-cleared');
                Notification::make()->title('URL regenerada')->success()->send();
            });
    }

    protected function getViewData(): array
    {
        $webhook = $this->webhook();
        $strategy = $this->mappingData['identification_strategy'] ?? $webhook->identification_strategy;
        $preview = [];
        foreach (EnrollmentWebhookPayload::fields($strategy) as $field => $label) {
            $preview[$label] = $this->fields[$this->mappingData[$field] ?? '']['samples'][$field] ?? 'Selecione um campo';
        }
        $preview['Identificador da transação'] = $this->fields[$this->mappingData['external_reference'] ?? '']['samples']['external_reference'] ?? 'Não configurado';
        $commercialError = null;
        try {
            $offers = app(EnrollmentWebhookPayload::class)->commercialSamples($this->fields, $this->mappingData, $strategy);
        } catch (ValidationException $exception) {
            $offers = [];
            $commercialError = $exception->validator->errors()->first();
        }
        $mappings = $offers === [] ? collect() : PaymentOfferMapping::where('school_id', $webhook->school_id)->with(['plan.course', 'licensingPackage.offer.sourceCourse'])->get()
            ->keyBy(fn (PaymentOfferMapping $offer): string => app(EnrollmentWebhookPayload::class)->identityHash($offer->external_product_id, $offer->external_offer_id));
        $destinations = [];
        foreach ($offers as $hash => $sample) {
            $destination = $mappings->get($hash);
            $available = $destination?->plan && $destination->plan->school_id === $webhook->school_id && $destination->plan->status === 'active'
                && $destination->plan->course->school_id === $webhook->school_id
                && $destination->plan->course->status === 'published';
            if ($destination?->purpose === 'licensing') {
                $available = $destination->licensingPackage?->enabled && $destination->licensingPackage?->offer?->producer_school_id === $webhook->school_id;
            }
            $destinations[] = ['product' => $sample['product'], 'offer' => $sample['offer'], 'course' => $destination?->licensingPackage?->global_credits ? 'Créditos globais' : ($destination?->plan?->course?->title ?? $destination?->licensingPackage?->offer?->sourceCourse?->title),
                'plan' => $destination?->plan?->name ?? $destination?->licensingPackage?->label, 'status' => $available ? 'Vinculada' : ($destination ? 'Indisponível' : 'Não vinculada')];
        }

        return ['webhook' => $webhook, 'commercialError' => $commercialError, 'diagnostic' => app(EnrollmentWebhookSettings::class)->diagnostics($webhook), 'preview' => $preview, 'destinations' => $destinations,
            'purchases' => EnrollmentWebhookPurchase::where('school_id', $webhook->school_id)->where('enrollment_webhook_id', $webhook->id)
                ->whereIn('status', ['partial', 'pending'])->latest('id')->limit(25)->get(),
            'backUrl' => SchoolResource::getUrl('webhooks', ['record' => $webhook->school_id])];
    }

    public function retryPurchase(int $purchaseId): void
    {
        $result = app(EnrollmentWriter::class)->retryWebhookPurchase($this->webhook(), $purchaseId);
        Notification::make()->title($result['processing_status'] === 'complete' ? 'Compra recuperada' : 'Compra ainda possui pendências')
            ->color($result['processing_status'] === 'complete' ? 'success' : 'warning')->send();
    }

    private function fieldSelect(string $field, string $label): Select
    {
        return Select::make($field)->label($label)->searchable()->live()->options(function () use ($field): array {
            $this->webhook();
            $options = [];
            foreach ($this->fields as $id => $entry) {
                if ($entry['valid'][$field] ?? false) {
                    $options[$id] = $entry['label'];
                }
            }
            if ($this->fields === []) {
                $segments = $this->webhook()->mapping[$field] ?? null;
                if ($segments) {
                    $options[$this->pathId($segments)] = app(EnrollmentWebhookPayload::class)->pathLabel($segments);
                }
            }

            return $options;
        })->helperText(fn ($state): string => $this->fields[$state ?? '']['samples'][$field] ?? 'Analise um exemplo para selecionar e conferir a amostra.');
    }

    private function suggestMapping(): void
    {
        $selection = $this->selection($this->webhook()->mapping ?? []);
        $selection['identification_strategy'] = $this->mappingData['identification_strategy'] ?? $selection['identification_strategy'];
        $known = ['name' => ['name', 'nome', 'full_name'], 'email' => ['email', 'e-mail'], 'whatsapp' => ['whatsapp', 'phone', 'mobile', 'telefone'], 'external_offer_id' => ['offer_id', 'offer_code', 'code', 'codigo'], 'external_product_id' => ['product_id', 'product_code', 'produto_id']];
        foreach ($known as $field => $names) {
            if (isset($selection[$field], $this->fields[$selection[$field]])) {
                continue;
            }
            foreach ($names as $name) {
                foreach ($this->fields as $id => $entry) {
                    $last = end($entry['segments']);
                    if ($entry['valid'][$field] && is_string($last) && Str::lower($last) === $name) {
                        $selection[$field] = $id;
                        break 2;
                    }
                }
            }
        }
        $this->mappingForm->fill($selection);
    }

    private function selection(array $mapping): array
    {
        $selection = [];
        foreach ([...array_keys(EnrollmentWebhookPayload::fields('product_offer')), 'external_reference'] as $field) {
            $selection[$field] = isset($mapping[$field]) ? $this->pathId($mapping[$field]) : null;
        }

        return $selection + ['identification_strategy' => $this->webhook()->identification_strategy];
    }

    private function pathId(array $segments): string
    {
        return hash('sha256', json_encode($segments, JSON_THROW_ON_ERROR));
    }

    private function webhook(): EnrollmentWebhook
    {
        $school = $this->getRecord()->refresh();
        app(EnrollmentWebhookSettings::class)->authorize($school);

        return EnrollmentWebhook::where('school_id', $school->id)->findOrFail($this->webhookId);
    }
}
