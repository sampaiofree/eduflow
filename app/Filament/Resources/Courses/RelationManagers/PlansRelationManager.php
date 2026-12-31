<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\EditsPageIntroduction;
use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Pages\PartnerSalesPage;
use App\Models\Course;
use App\Models\Plan;
use App\Services\CourseOrdering;
use App\Services\CourseRecordWriter;
use App\Services\PlanUpsell;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class PlansRelationManager extends RelationManager
{
    use EditsPageIntroduction;
    use ReportsDomainErrors;

    protected static string $relationship = 'plans';

    protected static ?string $title = 'Planos';

    protected static ?string $modelLabel = 'plano';

    public function form(Schema $schema): Schema
    {
        $course = $this->getOwnerRecord();
        $modes = ['external' => 'Checkout externo'];
        if (Plan::supportsPix($course->school)) {
            $modes['pix'] = 'Pix manual';
        }
        if ($course->isLicensed()) {
            $modes['manual'] = 'Matrícula manual';
        }
        $usesExternalCheckout = fn (Get $get): bool => count($modes) === 1 || $get('checkout_mode') === 'external';
        $usesPix = fn (Get $get): bool => isset($modes['pix']) && $get('checkout_mode') === 'pix';
        $editingActivePlan = fn (?Plan $record, Get $get): bool => $record !== null && $get('status') === 'active';

        return $schema->components([
            Section::make('Identificação e preço')->schema([
                TextInput::make('name')->label('Nome')->required()->maxLength(255),
                TextInput::make('subtitle')->label('Descrição curta')->maxLength(255),
                TextInput::make('price_cents')->live(onBlur: true)->label('Preço em reais')->prefix('R$')->required()->inputMode('decimal')->formatStateUsing(fn ($state): ?string => $state === null ? null : intdiv((int) $state, 100).','.str_pad((string) ((int) $state % 100), 2, '0', STR_PAD_LEFT))->rules(['regex:/^[0-9]+(?:[.,][0-9]{1,2})?$/'])->dehydrateStateUsing(function ($state): int {
                    $parts = explode('.', str_replace(',', '.', (string) $state));

                    return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
                }),
                Select::make('status')->options(['inactive' => 'Inativo', 'active' => 'Ativo'])->default('inactive')->live()->required(),
                Toggle::make('is_recommended')->label('Recomendado')->visible($editingActivePlan)
                    ->helperText('Destaca este plano na lista de planos do curso.'),
                Toggle::make('use_in_bar')->label('Usar na barra de CTA')->visible($editingActivePlan)
                    ->helperText('Exibe o preço deste plano na barra de oferta. Sem seleção, a barra usa o primeiro plano ativo.'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Benefícios e certificado')->schema([
                Repeater::make('benefits')->label('Benefícios')->simple(TextInput::make('benefit')->required()->maxLength(500))->reorderableWithButtons()->defaultItems(0)->columnSpanFull(),
                TextInput::make('certificate_hours')->label('Carga horária do certificado')->suffix('horas')
                    ->integer()->minValue(1)->maxValue(100000)->nullable()
                    ->helperText('Deixe em branco para não oferecer certificado. Alterações valem apenas para novas matrículas.'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Checkout e entrega')->schema([
                Select::make('checkout_mode')->label('Modalidade')->options($modes)
                    ->default(isset($modes['manual']) && ! $course->school->partner_since ? 'manual' : 'external')
                    ->helperText(fn (Get $get): string => match ($get('checkout_mode')) {
                        'manual' => 'A escola registra a matrícula sem exibir um link de pagamento.',
                        'pix' => 'O aluno paga pelo Pix e envia o comprovante ao WhatsApp de suporte. Confira o pagamento no banco antes de matricular o aluno.',
                        default => 'O aluno abre a página de pagamento pelo link deste plano.',
                    })
                    ->live()->visible(count($modes) > 1)->required(),
                TextInput::make('button_text')->label('Texto do botão')->default(Plan::RECOMMENDED_TEXTS['button_text'])->required()->maxLength(100)
                    ->hidden($usesPix)
                    ->helperText('Com o texto padrão, o botão inclui o nome curto do plano.'),
                TextInput::make('checkout_url')->label('Link HTTPS do checkout')->helperText('Obrigatório para ativar o plano. Confira o preço e a entrega na plataforma externa.')->rules(['nullable', 'url:https'])->maxLength(2048)->columnSpanFull()->visible($usesExternalCheckout),
                Textarea::make('pix_code')->label('Pix Copia e Cola')->rows(4)->maxLength(512)->columnSpanFull()
                    ->visible($usesPix)
                    ->required(fn (Get $get): bool => $get('status') === 'active')
                    ->placeholder('Cole o código completo gerado pelo banco')
                    ->helperText('Gere um Pix estático e reutilizável no banco com o preço do plano. O código ficará visível aos compradores. Prefira uma chave aleatória. Cadastre o WhatsApp de suporte nos dados da escola.'),
                Textarea::make('delivery_info')->label('Plataforma de entrega e condições comerciais')->hidden($usesPix)->maxLength(10000)->columnSpanFull(),
                TextInput::make('highlight_text')->label('Texto de destaque quando recomendado')->default(Plan::RECOMMENDED_TEXTS['highlight_text'])->required()->maxLength(100),
            ])->columns(2)->columnSpanFull(),
            Section::make('Upsell')->collapsed()->visible($usesExternalCheckout)->schema([
                Toggle::make('upsell_enabled')->label('Ativar upsell pré-checkout')->default(false)->live(),
                Select::make('upsell_plan_id')->live()->visible(fn (Get $get): bool => (bool) $get('upsell_enabled'))->label('Plano sugerido')->nullable()->options(fn (?Plan $record): array => $this->getOwnerRecord()->plans()->where('status', 'active')->where('checkout_mode', 'external')->when($record, fn ($query) => $query->whereKeyNot($record->id)->where('price_cents', '>', $record->price_cents))->get()->mapWithKeys(fn (Plan $plan): array => [$plan->id => $plan->name.' — '.$plan->formattedPrice()])->all())->helperText('Benefícios e certificado vêm automaticamente do plano sugerido. Confira as condições comerciais.'),
                TextEntry::make('upsell_difference')->visible(fn (Get $get): bool => (bool) $get('upsell_enabled'))->label('Diferença de preço')->state(function (Get $get): string {
                    $target = $this->getOwnerRecord()->plans()->find($get('upsell_plan_id'));
                    $parts = explode('.', str_replace(',', '.', (string) $get('price_cents')));
                    $price = (int) ($parts[0] ?? 0) * 100 + (int) str_pad($parts[1] ?? '', 2, '0');

                    return $target ? 'R$ '.number_format(($target->price_cents - $price) / 100, 2, ',', '.') : '—';
                }),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('name')->defaultSort('sort_order')->reorderable('sort_order')->paginated(false)->columns([
            TextColumn::make('name')->label('Plano')->wrap()
                ->description(fn (Plan $record): string => match ($record->checkout_mode) {
                    'pix' => 'Pix manual',
                    'manual' => 'Matrícula manual',
                    default => 'Checkout externo',
                }),
            TextColumn::make('certificate_hours')->label('Certificado')->suffix('h')->placeholder('Sem certificado'),
            TextColumn::make('upsell')->label('Upsell')->state(fn (Plan $record): string => ! $record->upsell_enabled ? 'Desativado' : (app(PlanUpsell::class)->offer($record) ? 'Configurado' : 'Pendente: revise o destino'))->wrap(),
            TextColumn::make('price_cents')->label('Preço')->formatStateUsing(fn (Plan $record): string => $record->formattedPrice()),
            TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativo' : 'Inativo')->badge(),
        ])->headerActions([
            Action::make('configureSales')->label('Configurar vendas')
                ->visible(fn (): bool => $this->getOwnerRecord()->school->partner_since && ! $this->getOwnerRecord()->licensing_import_pending)
                ->tooltip('Voltar às formas de pagamento e à publicação do curso')
                ->url(fn (): string => PartnerSalesPage::getUrl(['course' => $this->getOwnerRecord()->id])),
            Action::make('editPlansLayout')->label('Formato de exibição dos planos')
                ->modalSubmitActionLabel('Salvar')
                ->authorize(fn (): bool => auth()->user()->can('update', $this->getOwnerRecord()))
                ->fillForm(fn (): array => ['plans_layout' => $this->getOwnerRecord()->fresh()->plans_layout])
                ->schema([
                    Select::make('plans_layout')->label('Formato de exibição dos planos')
                        ->options(Course::PLANS_LAYOUTS)->required()->in(array_keys(Course::PLANS_LAYOUTS))
                        ->helperText('Recomendamos a lista vertical para comparar os planos no celular. No carrossel, o aluno desliza para os lados e vê primeiro o plano recomendado, se houver. Confira na prévia pública.'),
                ])
                ->action(function (array $data, Action $action): void {
                    app(CourseRecordWriter::class)->updateCourse($this->getOwnerRecord(), ['plans_layout' => $data['plans_layout']]);
                    $action->success();
                })
                ->successNotificationTitle('Formato dos planos atualizado'),
            $this->editPageIntroductionAction('plan_page_title', 'plan_page_description', fn (Course $course): array => $course->planPageIntroduction()),
            CreateAction::make()->using(fn (array $data): Plan => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Plan::class, $data)),
        ])->recordActions([
            EditAction::make()
                ->mutateRecordDataUsing(function (array $data, Plan $record): array {
                    $course = $this->getOwnerRecord()->fresh();

                    return $data + [
                        'pix_code' => $record->pix_code,
                        'is_recommended' => (int) $course->recommended_plan_id === (int) $record->id,
                        'use_in_bar' => (int) $course->bar_plan_id === (int) $record->id,
                    ];
                })
                ->using(fn (Plan $record, array $data): Plan => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Plan::class, $data, $record)),
            Action::make('duplicate')->label('Duplicar')->icon('heroicon-o-document-duplicate')
                ->modalHeading('Duplicar plano')
                ->modalDescription(fn (Plan $record): string => $record->checkout_mode === 'pix'
                    ? 'A cópia será criada como inativa, com a mesma carga horária e sem o código Pix.'
                    : 'A cópia será criada como inativa, com a mesma carga horária.')
                ->modalSubmitActionLabel('Duplicar')
                ->fillForm(fn (Plan $record): array => ['name' => Str::limit($record->name, 247, '').' (cópia)'])
                ->schema([TextInput::make('name')->label('Nome da cópia')->required()->maxLength(255)])
                ->action(function (Plan $record, array $data): void {
                    app(CourseRecordWriter::class)->duplicate($this->getOwnerRecord(), $record, $data['name']);
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Plano duplicado')->success()->send();
                }),
            Action::make('up')->label('Subir')->icon('heroicon-o-arrow-up')->iconButton()->action(fn (Plan $record) => app(CourseOrdering::class)->move($record, 'up')),
            Action::make('down')->label('Descer')->icon('heroicon-o-arrow-down')->iconButton()->action(fn (Plan $record) => app(CourseOrdering::class)->move($record, 'down')),
            DeleteAction::make()->using(fn (Plan $record) => app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record)),
        ]);
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        app(CourseOrdering::class)->reorder($this->getOwnerRecord(), Plan::class, $order);
        $this->flushCachedTableRecords();
    }
}
