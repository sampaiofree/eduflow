<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Course;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Services\EnrollmentWebhookSettings;
use App\Services\LicensingContext;
use App\Services\LicensingSettings;
use App\Services\PaymentOfferWriter;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManageEnrollmentWebhooks extends Page implements HasTable
{
    use InteractsWithRecord, InteractsWithTable, ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    protected static ?string $title = 'Webhooks de matrícula';

    protected string $view = 'filament.resources.schools.pages.manage-enrollment-webhooks';

    public string $offerSearch = '';

    public static function canAccess(array $parameters = []): bool
    {
        return ManageIntegrations::canAccess($parameters);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->school();
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('licensingPayment')->label('Autenticação de créditos')->visible(fn (): bool => app(LicensingSettings::class)->producerEnabled($this->school()))->schema([TextInput::make('secret')->label('Segredo do servidor de pagamentos')->password()->required()->minLength(32)->maxLength(255)])->action(function (array $data): void {
            $school = app(LicensingContext::class)->producer();
            abort_unless($school->id === $this->school()->id, 403);
            DB::transaction(function () use ($school, $data): void {
                $current = School::lockForUpdate()->findOrFail($school->id);
                $current->forceFill(['licensing_payment_account' => $current->licensing_payment_account ?? (string) Str::ulid(), 'licensing_payment_secret' => $data['secret']])->save();
            });
            Notification::make()->title('Autenticação salva')->success()->send();
        }), Action::make('createWebhook')->label('Criar webhook')->icon('heroicon-o-plus')
            ->schema([TextInput::make('name')->label('Nome do webhook')->placeholder('Ex.: Hotmart — Cursos')->required()->maxLength(255)])
            ->action(function (array $data): void {
                $webhook = app(EnrollmentWebhookSettings::class)->create($this->school(), $data['name']);
                $this->redirect(SchoolResource::getUrl('webhook', ['record' => $webhook->school_id, 'webhook' => $webhook->id]));
            })];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => EnrollmentWebhook::where('school_id', $this->school()->id))
            ->columns([
                TextColumn::make('name')->label('Nome do webhook')->searchable()->weight('bold'),
                TextColumn::make('key_hash')->label('URL do webhook')->formatStateUsing(fn (): string => 'Copiar URL')->icon('heroicon-o-clipboard-document')->color('primary')
                    ->action(Action::make('copyWebhookUrl')->label('Copiar URL')->action(function (EnrollmentWebhook $record): void {
                        $this->dispatch('copy-enrollment-webhook-url', url: app(EnrollmentWebhookSettings::class)->url($record));
                    }))->tooltip('Clique para copiar a URL completa'),
                TextColumn::make('created_at')->label('Criado em')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('enabled')->label('Status')->formatStateUsing(fn (EnrollmentWebhook $record): string => $record->stateLabel())->badge()
                    ->color(fn (EnrollmentWebhook $record): string => $record->enabled ? 'success' : 'gray'),
            ])->recordActions([
                Action::make('edit')->label('Editar')->icon('heroicon-o-pencil-square')->url(fn (EnrollmentWebhook $record): string => SchoolResource::getUrl('webhook', ['record' => $record->school_id, 'webhook' => $record->id])),
                Action::make('delete')->label('Excluir')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                    ->modalDescription('A URL deixará de receber compras. As matrículas e os vínculos de ofertas serão preservados.')
                    ->action(fn (EnrollmentWebhook $record) => app(EnrollmentWebhookSettings::class)->delete($record)),
            ])->defaultSort('created_at', 'desc')->emptyStateHeading('Nenhum webhook cadastrado')->emptyStateDescription('Crie um webhook para conectar sua plataforma de pagamento.');
    }

    public function updatedOfferSearch(): void
    {
        $this->resetPage(pageName: 'offersPage');
    }

    protected function getViewData(): array
    {
        return ['offers' => $this->offers()];
    }

    public function offers(): LengthAwarePaginator
    {
        $search = trim($this->offerSearch);

        return PaymentOfferMapping::where('school_id', $this->school()->id)->with(['plan.course', 'licensingPackage.offer.sourceCourse'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('external_offer_id', 'like', '%'.$search.'%')
                ->orWhere('external_product_id', 'like', '%'.$search.'%')
                ->orWhereHas('plan', fn ($plan) => $plan->where('name', 'like', '%'.$search.'%')->orWhereHas('course', fn ($course) => $course->where('title', 'like', '%'.$search.'%')))))
            ->orderBy('external_offer_id')->orderBy('external_product_id')->orderBy('id')->paginate(20, pageName: 'offersPage');
    }

    public function addOfferAction(): Action
    {
        return Action::make('addOffer')->label('Adicionar oferta')->icon('heroicon-o-plus')->schema($this->offerSchema())
            ->action(function (array $data): void {
                app(PaymentOfferWriter::class)->save($this->school(), $data);
                Notification::make()->title('Oferta vinculada')->success()->send();
            });
    }

    public function editOfferAction(): Action
    {
        return Action::make('editOffer')->label('Editar')->color('gray')->schema($this->offerSchema())
            ->fillForm(function (array $arguments): array {
                $offer = $this->offer((int) ($arguments['id'] ?? 0));

                return ['identification_strategy' => $offer->external_product_id === null ? 'offer_only' : 'product_offer', 'external_product_id' => $offer->external_product_id, 'external_offer_id' => $offer->external_offer_id, 'payment_platform' => $offer->payment_platform, 'purpose' => $offer->purpose, 'course_id' => $offer->plan?->course_id, 'plan_id' => $offer->plan_id, 'licensing_package_id' => $offer->licensing_package_id];
            })
            ->action(function (array $data, array $arguments): void {
                $offer = $this->offer((int) ($arguments['id'] ?? 0));
                app(PaymentOfferWriter::class)->save($this->school(), $data, $offer->id);
                Notification::make()->title('Vínculo salvo')->success()->send();
            });
    }

    public function deleteOfferAction(): Action
    {
        return Action::make('deleteOffer')->label('Remover')->color('danger')->requiresConfirmation()
            ->modalDescription('Novas compras desta oferta não gerarão matrícula. As matrículas existentes serão preservadas.')
            ->action(fn (array $arguments) => app(PaymentOfferWriter::class)->delete($this->school(), (int) ($arguments['id'] ?? 0)));
    }

    private function offerSchema(): array
    {
        return [
            TextInput::make('payment_platform')->label('Plataforma de pagamento')->placeholder('Ex.: Hotmart, Kiwify, Kavoo')->maxLength(255),
            Select::make('identification_strategy')->label('Identificação comercial')->options(EnrollmentWebhook::IDENTIFICATION_STRATEGIES)->default('offer_only')->required()->live()
                ->afterStateUpdated(fn ($set) => $set('external_product_id', null)),
            TextInput::make('external_product_id')->label('ID do produto na plataforma de pagamento')->maxLength(255)->live(onBlur: true)
                ->visible(fn (Get $get): bool => $get('identification_strategy') === 'product_offer')
                ->required(fn (Get $get): bool => $get('identification_strategy') === 'product_offer'),
            TextInput::make('external_offer_id')->label('ID da oferta na plataforma de pagamento')->required()->maxLength(255)->live(onBlur: true)
                ->helperText(fn (Get $get): string => 'Identificação comercial do vínculo: '.($get('identification_strategy') === 'product_offer' ? ($get('external_product_id') ?: 'Produto').' + ' : '').($get('external_offer_id') ?: 'Oferta')),
            Select::make('purpose')->label('Finalidade')->options(['enrollment' => 'Matricular aluno', 'licensing' => 'Liberar créditos'])->default('enrollment')->live()->visible(fn (): bool => app(LicensingSettings::class)->producerEnabled($this->school())),
            Select::make('licensing_package_id')->label('Pacote de créditos')->options(fn (): array => LicensingPackage::where('is_free', false)->where('enabled', true)->whereHas('offer', fn ($query) => $query->where('producer_school_id', $this->school()->id))->with('offer')->get()->mapWithKeys(fn ($package) => [$package->id => ($package->global_credits ? 'Créditos globais' : $package->offer->headline).' · '.$package->label])->all())->searchable()->required(fn (Get $get): bool => $get('purpose') === 'licensing')->visible(fn (Get $get): bool => $get('purpose') === 'licensing'),
            Select::make('course_id')->label('Curso')->options(fn (): array => Course::where('school_id', $this->school()->id)->publiclyVisible()->orderBy('title')->pluck('title', 'id')->all())
                ->searchable()->required(fn (Get $get): bool => $get('purpose') !== 'licensing')->visible(fn (Get $get): bool => $get('purpose') !== 'licensing')->live()->afterStateUpdated(fn ($set) => $set('plan_id', null)),
            Select::make('plan_id')->label('Plano que será liberado')->options(fn (Get $get): array => Plan::where('school_id', $this->school()->id)
                ->where('course_id', $get('course_id'))->where('status', 'active')->where('checkout_mode', '!=', 'pix')->orderBy('name')->pluck('name', 'id')->all())->searchable()->required(fn (Get $get): bool => $get('purpose') !== 'licensing')->visible(fn (Get $get): bool => $get('purpose') !== 'licensing'),
        ];
    }

    private function offer(int $id): PaymentOfferMapping
    {
        return PaymentOfferMapping::where('school_id', $this->school()->id)->with('plan')->findOrFail($id);
    }

    private function school(): School
    {
        $school = $this->getRecord()->refresh();
        app(EnrollmentWebhookSettings::class)->authorize($school);

        return $school;
    }
}
