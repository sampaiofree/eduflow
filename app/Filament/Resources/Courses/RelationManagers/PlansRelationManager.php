<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\EditsPageIntroduction;
use App\Filament\Concerns\ReportsDomainErrors;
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
use Filament\Tables\Columns\IconColumn;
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
        return $schema->components([
            Section::make('Identificação e preço')->schema([
                TextInput::make('name')->label('Nome')->required()->maxLength(255),
                TextInput::make('subtitle')->label('Descrição curta')->maxLength(255),
                TextInput::make('price_cents')->live(onBlur: true)->label('Preço em reais')->prefix('R$')->required()->inputMode('decimal')->formatStateUsing(fn ($state): ?string => $state === null ? null : intdiv((int) $state, 100).','.str_pad((string) ((int) $state % 100), 2, '0', STR_PAD_LEFT))->rules(['regex:/^[0-9]+(?:[.,][0-9]{1,2})?$/'])->dehydrateStateUsing(function ($state): int {
                    $parts = explode('.', str_replace(',', '.', (string) $state));

                    return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
                }),
                Select::make('status')->options(['inactive' => 'Inativo', 'active' => 'Ativo'])->default('inactive')->required(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Benefícios e certificados')->schema([
                Repeater::make('benefits')->label('Benefícios')->simple(TextInput::make('benefit')->required()->maxLength(500))->reorderableWithButtons()->defaultItems(0)->columnSpanFull(),
                Select::make('certificate_ids')->label('Certificados incluídos')->options(fn (): array => $this->getOwnerRecord()->certificates()->orderBy('sort_order')->get()->mapWithKeys(fn ($c): array => [$c->id => $c->title.' — '.$c->hours.'h'])->all())->multiple()->searchable()->default([])->live()
                    ->helperText(function (Get $get): ?string {
                        $count = $this->getOwnerRecord()->certificates()->where('template_mode', 'school_default')->whereIn('id', $get('certificate_ids') ?? [])->count();

                        return $count > 1 ? 'Os certificados no padrão da escola compartilham a grade integral das videoaulas deste plano. Use personalizados para grades individuais.' : null;
                    }),
            ])->columns(2)->columnSpanFull(),
            Section::make('Checkout e entrega')->schema([
                Select::make('checkout_mode')->label('Modalidade')->options(['external' => 'Checkout externo', 'manual' => 'Matrícula manual'])->default('manual')->live()->visible(fn (): bool => $this->getOwnerRecord()->isLicensed())->required(),
                TextInput::make('button_text')->label('Texto do botão')->default(Plan::RECOMMENDED_TEXTS['button_text'])->required()->maxLength(100)
                    ->helperText('Com o texto padrão, o botão inclui o nome curto do plano.'),
                TextInput::make('checkout_url')->label('Link HTTPS do checkout')->helperText('Obrigatório para ativar o plano. Confira o preço e a entrega na plataforma externa.')->rules(['nullable', 'url:https'])->maxLength(2048)->columnSpanFull()->visible(fn (Get $get): bool => ! $this->getOwnerRecord()->isLicensed() || $get('checkout_mode') !== 'manual'),
                Textarea::make('delivery_info')->label('Plataforma de entrega e condições comerciais')->maxLength(10000)->columnSpanFull(),
                TextInput::make('highlight_text')->label('Texto de destaque quando recomendado')->default(Plan::RECOMMENDED_TEXTS['highlight_text'])->required()->maxLength(100),
            ])->columns(2)->columnSpanFull(),
            Section::make('Upsell')->collapsed()->visible(fn (Get $get): bool => ! $this->getOwnerRecord()->isLicensed() || $get('checkout_mode') !== 'manual')->schema([
                Toggle::make('upsell_enabled')->label('Ativar upsell pré-checkout')->default(false)->live(),
                Select::make('upsell_plan_id')->live()->visible(fn (Get $get): bool => (bool) $get('upsell_enabled'))->label('Plano sugerido')->nullable()->options(fn (?Plan $record): array => $this->getOwnerRecord()->plans()->where('status', 'active')->when($record, fn ($query) => $query->whereKeyNot($record->id)->where('price_cents', '>', $record->price_cents))->get()->mapWithKeys(fn (Plan $plan): array => [$plan->id => $plan->name.' — '.$plan->formattedPrice()])->all())->helperText('Benefícios e certificados vêm automaticamente do plano sugerido. Confira as condições comerciais.'),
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
            TextColumn::make('name')->label('Plano')->wrap(),
            TextColumn::make('upsell')->label('Upsell')->state(fn (Plan $record): string => ! $record->upsell_enabled ? 'Desativado' : (app(PlanUpsell::class)->offer($record) ? 'Configurado' : 'Pendente: revise o destino'))->wrap(), TextColumn::make('price_cents')->label('Preço')->formatStateUsing(fn (Plan $record): string => $record->formattedPrice()), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativo' : 'Inativo')->badge(), IconColumn::make('recommended')->label('Recomendado')->state(fn (Plan $record): bool => (int) $this->getOwnerRecord()->fresh()->recommended_plan_id === (int) $record->id)->boolean(), IconColumn::make('bar')->label('Barra')->state(fn (Plan $record): bool => (int) $this->getOwnerRecord()->fresh()->bar_plan_id === (int) $record->id)->boolean(),
        ])->headerActions([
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
            EditAction::make()->mutateRecordDataUsing(fn (array $data, Plan $record): array => $data + ['certificate_ids' => $record->certificates()->pluck('certificates.id')->all()])->using(fn (Plan $record, array $data): Plan => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Plan::class, $data, $record)),
            Action::make('duplicate')->label('Duplicar')->icon('heroicon-o-document-duplicate')
                ->modalHeading('Duplicar plano')
                ->modalDescription('A cópia será criada como inativa, com os mesmos certificados incluídos.')
                ->modalSubmitActionLabel('Duplicar')
                ->fillForm(fn (Plan $record): array => ['name' => Str::limit($record->name, 247, '').' (cópia)'])
                ->schema([TextInput::make('name')->label('Nome da cópia')->required()->maxLength(255)])
                ->action(function (Plan $record, array $data): void {
                    app(CourseRecordWriter::class)->duplicate($this->getOwnerRecord(), $record, $data['name']);
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Plano duplicado')->success()->send();
                }),
            Action::make('recommend')->label('Recomendado')->icon('heroicon-o-star')->visible(fn (Plan $record): bool => $record->status === 'active')->action(fn (Plan $record) => app(CourseRecordWriter::class)->markPlan($this->getOwnerRecord(), $record, 'recommended_plan_id')),
            Action::make('bar')->label('CTA')->icon('heroicon-o-bars-2')->visible(fn (Plan $record): bool => $record->status === 'active')->action(fn (Plan $record) => app(CourseRecordWriter::class)->markPlan($this->getOwnerRecord(), $record, 'bar_plan_id')),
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
