<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\Plan;
use App\Services\ContentMarkdownEditor;
use App\Services\CourseOrdering;
use App\Services\CourseRecordWriter;
use App\Services\SchoolCapabilities;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

abstract class ContentsRelationManager extends RelationManager
{
    use ReportsDomainErrors;

    protected static string $relationship = 'contents';

    protected static ?string $recordTitleAttribute = 'title';

    protected string $contentType;

    /** @var array<int, array{id: int, before: array, after: array}> */
    #[Locked]
    public array $markdownReview = [];

    /** @var array<int, string>|null */
    protected ?array $moduleGroupTitles = null;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')->schema([
                TextInput::make('title')->label('Título')->required()->maxLength(255),
                Select::make('module_id')->label('Módulo')->placeholder('Sem módulo')->options(fn (): array => $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->pluck('title', 'id')->all())->searchable(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Acesso e publicação')->schema([
                Select::make('access_level')->label('Nível de acesso')->options(Content::LEVELS)->default('paid')->required()->live(),
                Select::make('plan_ids')->label('Planos que liberam este conteúdo')->multiple()->searchable()
                    ->options(fn (): array => $this->getOwnerRecord()->plans()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn (Get $get): bool => $get('access_level') === 'paid'),
                Select::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado'])->default('draft')->required(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Conteúdo')->schema([
                TextInput::make('video_url')->label('URL do YouTube ou Vimeo')->rules(['nullable', 'url:https'])->visible(fn (?Content $record): bool => $this->contentType === 'video' && ! $record?->isLicensed())->required(fn (Get $get, ?Content $record): bool => $this->contentType === 'video' && ! $record?->isLicensed() && $get('access_level') !== 'paid' && $get('status') === 'published'),
                Textarea::make('description')->label('Descrição (opcional)')->maxLength(10000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('type', $this->contentType)->with('plans')->withExists(['pages', 'plans']))->recordTitleAttribute('title')->defaultSort('sort_order')->reorderable('sort_order', fn (): bool => filled($this->getTableFilterState('module_group')['value'] ?? null))->paginated(false)
            ->extraAttributes(['class' => 'course-contents-table'])
            ->emptyStateDescription($this->contentType === 'video' ? 'Crie uma aula ou importe videoaulas para começar.' : 'Crie uma apostila ou importe materiais para começar.')
            ->description('Expanda os módulos para ver os conteúdos. Selecione módulos ou itens para vincular a planos.')
            ->searchPlaceholder($this->contentType === 'video' ? 'Buscar aula…' : 'Buscar apostila…')
            ->content(fn (): ?View => $this->isTableReordering() ? null : view('filament.resources.courses.contents-table', [
                'groups' => $this->contentGroups(),
                'table' => $this->getTable(),
                'manager' => $this,
            ]))
            ->defaultGroup(
                Group::make('module_id')->label('Módulo')->titlePrefixedWithLabel(false)->collapsible()
                    ->getTitleFromRecordUsing(fn (Content $record): string => $this->moduleGroupTitle($record))
                    ->getDescriptionFromRecordUsing(function (Content $record): string {
                        $count = $this->getTableRecords()->where('module_id', $record->module_id)->count();
                        $label = $this->contentType === 'video' ? ($count === 1 ? 'aula' : 'aulas') : ($count === 1 ? 'apostila' : 'apostilas');

                        return $count.' '.$label;
                    })
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('contents.module_id is null')
                        ->orderBy(Module::select('sort_order')->whereColumn('modules.id', 'contents.module_id'), $direction)
                        ->orderBy('module_id', $direction))
            )
            ->collapsedGroupsByDefault()
            ->groupingSettingsHidden()
            ->deselectAllRecordsWhenFiltered()
            ->columns([TextColumn::make('title')->label('Título')->searchable()->wrap()
                ->icon($this->contentType === 'video' ? 'heroicon-o-play-circle' : 'heroicon-o-document-text')->iconColor('gray')
                ->extraCellAttributes(['class' => 'course-content-title']), TextColumn::make('origin')->label('Origem')->state(fn (Content $record): string => $record->isLicensed() ? 'EduFlow' : 'Da escola')->badge()->visible(fn (): bool => app(SchoolCapabilities::class)->exclusive() && $this->getOwnerRecord()->isLicensed()), TextColumn::make('access_level')->label('Nível de acesso')->formatStateUsing(fn (string $state): string => Content::LEVELS[$state])->badge(), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'published' ? 'Publicado' : 'Rascunho')->badge(),
                TextColumn::make('plans.name')->label('Planos vinculados')
                    ->state(fn (Content $record): array => $record->access_level === 'paid' ? $record->plans->pluck('name')->all() : [])
                    ->badge()
                    ->placeholder(fn (Content $record): string => $record->access_level === 'paid' ? 'Sem plano vinculado' : 'Não se aplica'),
                TextColumn::make('paid_delivery')->label('Entrega')->state(function (Content $record): ?string {
                    if ($record->access_level !== 'paid') {
                        return null;
                    }
                    if (! $record->plans_exists) {
                        return 'Sem plano vinculado';
                    }

                    $hasMedia = $record->type === 'pdf' ? $record->material_format === 'images' && $record->pages_exists : filled($record->video_url);

                    return $hasMedia ? 'Configurada' : 'Sem mídia';
                })->placeholder('—'),
            ])
            ->filters([SelectFilter::make('module_group')->label('Módulo')->options(fn (): array => ['none' => 'Sem módulo'] + $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->pluck('title', 'id')->all())->query(function (Builder $query, array $data): Builder {
                $value = $data['value'] ?? null;

                return filled($value) ? ($value === 'none' ? $query->whereNull('module_id') : $query->where('module_id', $value)) : $query;
            })])
            ->headerActions([
                $this->createContentAction(),
                Action::make('import')->label('Importar')->url(fn (): string => CourseResource::getUrl('import', ['record' => $this->getOwnerRecord(), 'type' => $this->contentType])),
                $this->modulesAction(),
            ])
            ->toolbarActions([
                Action::make('selectAllContents')->label('Selecionar todos')->link()->color('gray')
                    ->alpineClickHandler('selectAllRecords()')
                    ->extraAttributes(['x-show' => 'canSelectAllRecords()', 'x-cloak' => ''])
                    ->tooltip('Seleciona os conteúdos que correspondem à pesquisa e aos filtros.'),
                $this->plansBulkAction(),
                $this->markdownBulkAction(),
                BulkActionGroup::make([
                    $this->plansBulkAction(detach: true),
                    $this->accessLevelBulkAction(),
                    BulkAction::make('moveToModule')->label('Mover para módulo')->icon('heroicon-o-arrows-right-left')
                        ->modalDescription('Os conteúdos selecionados serão adicionados ao final do módulo de destino. Os planos vinculados serão preservados.')
                        ->modalSubmitActionLabel('Mover conteúdos')
                        ->schema([
                            Select::make('module_id')->label('Módulo de destino')->required()->default('none')->searchable()
                                ->options(fn (): array => ['none' => 'Sem módulo'] + $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->orderBy('id')->pluck('title', 'id')->all()),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            Validator::make($data, ['module_id' => ['required', 'regex:/\A(?:none|[1-9][0-9]*)\z/']])->validate();
                            $moved = app(CourseOrdering::class)->moveToModule($this->getOwnerRecord(), $records->modelKeys(), $this->contentType, $data['module_id'] === 'none' ? null : (int) $data['module_id']);
                            Notification::make()->title('Conteúdos movidos')->body($moved.' conteúdo(s) movido(s). Os planos vinculados foram preservados.')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('publish')->label('Publicar selecionados')->requiresConfirmation()->action(function (Collection $records): void {
                        DB::transaction(function () use ($records): void {
                            foreach ($records as $record) {
                                app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['status' => 'published'], $record);
                            }
                        });
                    })->deselectRecordsAfterCompletion(),
                    BulkAction::make('unpublish')->label('Retirar selecionados de publicação')->requiresConfirmation()->action(function (Collection $records): void {
                        DB::transaction(function () use ($records): void {
                            foreach ($records as $record) {
                                app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['status' => 'draft'], $record);
                            }
                        });
                    })->deselectRecordsAfterCompletion(),
                    BulkAction::make('delete')->label('Excluir selecionados')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->modalHeading('Excluir conteúdos selecionados?')
                        ->modalDescription(fn (Collection $records): string => 'Você vai excluir '.$records->count().' conteúdo(s) e seus vínculos com planos. Os alunos perderão acesso a esses conteúdos. Esta ação não pode ser desfeita.')
                        ->modalSubmitActionLabel('Excluir conteúdos')
                        ->action(function (Collection $records): void {
                            DB::transaction(function () use ($records): void {
                                foreach ($records as $record) {
                                    app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record);
                                }
                            });
                            Notification::make()->title('Conteúdos excluídos')->body($records->count().' conteúdo(s) excluído(s).')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                ])->label('Outras ações')->button(),
            ])
            ->recordActions([
                $this->editContentAction(),
                Action::make('up')->label('Subir')->icon('heroicon-o-arrow-up')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'up')),
                Action::make('down')->label('Descer')->icon('heroicon-o-arrow-down')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'down')),
                DeleteAction::make()->using(fn (Content $record) => app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record)),
            ]);
    }

    protected function moduleGroupTitle(Content $record): string
    {
        $this->moduleGroupTitles ??= $this->getOwnerRecord()->modules()->where('type', $this->contentType)
            ->whereHas('contents', fn (Builder $query): Builder => $query->where('type', $this->contentType)->where('course_id', $this->getOwnerRecord()->id))
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])
            ->mapWithKeys(fn (Module $module, int $index): array => [$module->id => str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).' · '.$module->title])->all();

        return $this->moduleGroupTitles[$record->module_id] ?? 'Sem módulo';
    }

    /**
     * @return array<int, array{key: string, title: string, count: string, records: SupportCollection<int, Content>, recordKeys: array<int, string>, access: string, status: string, plans: array<int, string>, delivery: string}>
     */
    protected function contentGroups(): array
    {
        return $this->getTableRecords()->groupBy(fn (Content $record): string => (string) ($record->module_id ?? 'none'))
            ->map(function (SupportCollection $contents, string|int $key): array {
                $paid = $contents->where('access_level', 'paid');
                $plans = $paid->flatMap(fn (Content $content): SupportCollection => $content->plans)->unique('id')->sortBy('name');
                $unit = $this->contentType === 'video' ? 'aula' : 'apostila';
                $configured = $paid->filter(fn (Content $content): bool => $content->plans->isNotEmpty() && ($content->type === 'video'
                    ? filled($content->video_url)
                    : $content->material_format === 'images' && $content->pages_exists))->count();

                return [
                    'key' => (string) $key,
                    'title' => $this->moduleGroupTitle($contents->first()),
                    'count' => $contents->count().' '.$unit.($contents->count() === 1 ? '' : 's'),
                    'records' => $contents,
                    'recordKeys' => $contents->filter(fn (Content $content): bool => $this->getTable()->isRecordSelectable($content))
                        ->map(fn (Content $content): string => (string) $content->getKey())->values()->all(),
                    'access' => $contents->pluck('access_level')->unique()->count() === 1 ? Content::LEVELS[$contents->first()->access_level] : 'Variados',
                    'status' => $contents->pluck('status')->unique()->count() === 1 ? ($contents->first()->status === 'published' ? 'Publicado' : 'Rascunho') : 'Variados',
                    'plans' => $plans->map(fn (Plan $plan): string => $plan->name.' · '.$paid->filter(fn (Content $content): bool => $content->plans->contains('id', $plan->id))->count().'/'.$paid->count().' '.$unit.($paid->count() === 1 ? ' paga' : 's pagas'))->values()->all(),
                    'delivery' => $paid->isEmpty() ? 'Não se aplica' : $configured.'/'.$paid->count().' configurados',
                ];
            })->values()->all();
    }

    protected function accessLevelBulkAction(): BulkAction
    {
        return BulkAction::make('changeAccessLevel')->label('Alterar nível de acesso')->icon('heroicon-o-lock-closed')
            ->requiresConfirmation()->modalSubmitActionLabel('Alterar nível de acesso')
            ->modalDescription(fn (Collection $records): string => 'O novo nível será aplicado aos '.$records->count().' conteúdos selecionados e afetará o acesso dos alunos atuais. Se algum conteúdo não atender às regras de publicação, nenhuma alteração será salva.')
            ->schema([
                Select::make('access_level')->label('Nível de acesso')->options(Content::LEVELS)->required()->live()
                    ->helperText(fn (Get $get): string => match ($get('access_level')) {
                        'public' => 'Qualquer visitante poderá acessar os conteúdos publicados. Os vínculos com planos serão removidos.',
                        'registered' => 'Será aplicada a regra de acesso após cadastro do curso. Os vínculos com planos serão removidos.',
                        'paid' => 'O acesso dependerá dos planos vinculados. Os vínculos existentes serão preservados; vínculos removidos anteriormente não serão restaurados. Use Vincular a planos para liberar conteúdos sem plano.',
                        default => 'Escolha Público, Após cadastro ou Pago para todos os conteúdos selecionados.',
                    }),
            ])
            ->action(function (Collection $records, array $data): void {
                Validator::make($data, ['access_level' => 'required|in:public,registered,paid'])->validate();
                $result = DB::transaction(function () use ($records, $data): array {
                    $updated = 0;
                    $withoutPlans = 0;
                    foreach ($records as $record) {
                        $previousLevel = $record->access_level;
                        $saved = app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['access_level' => $data['access_level']], $record);
                        if ($previousLevel !== $saved->access_level) {
                            $updated++;
                        }
                        if ($saved->access_level === 'paid' && ! $saved->plans()->exists()) {
                            $withoutPlans++;
                        }
                    }

                    return ['updated' => $updated, 'without_plans' => $withoutPlans];
                });
                $notification = Notification::make()->title('Nível de acesso atualizado')
                    ->body($result['updated'].' conteúdo(s) alterado(s).'.($result['without_plans'] > 0 ? ' Atenção: '.$result['without_plans'].' conteúdo(s) pago(s) estão sem plano vinculado. Use Vincular a planos para liberar o acesso.' : ''));
                if ($result['without_plans'] > 0) {
                    $notification->warning()->persistent();
                } else {
                    $notification->success();
                }
                $notification->send();
            })->deselectRecordsAfterCompletion();
    }

    protected function plansBulkAction(bool $detach = false): BulkAction
    {
        return BulkAction::make($detach ? 'detachPlans' : 'attachPlans')
            ->label($detach ? 'Desvincular de planos' : 'Vincular a planos')
            ->icon($detach ? 'heroicon-o-link-slash' : 'heroicon-o-link')
            ->color($detach ? 'danger' : 'primary')
            ->requiresConfirmation()
            ->modalDescription(function (Collection $records) use ($detach): string {
                $paid = $records->where('access_level', 'paid')->count();
                $skipped = $records->count() - $paid;
                $summary = $records->count().' conteúdo(s) selecionado(s): '.$paid.' pago(s) serão considerados; '.$skipped.' gratuito(s) permanecerão sem alteração. ';

                return $summary.($detach
                    ? 'Serão removidos somente os vínculos com os planos escolhidos. Isso pode retirar o acesso de alunos já matriculados. Conteúdos que ficarem sem plano não serão liberados por nenhuma matrícula.'
                    : 'Os vínculos existentes serão preservados. A alteração vale para os conteúdos selecionados agora; novos conteúdos do módulo não herdam esses planos.');
            })
            ->modalSubmitActionLabel($detach ? 'Confirmar desvinculação' : 'Vincular a planos')
            ->schema([
                Select::make('plan_ids')->label('Planos')->multiple()->searchable()->required()->minItems(1)
                    ->options(fn (): array => $this->getOwnerRecord()->plans()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(function (Collection $records, array $data) use ($detach): void {
                $result = app(CourseRecordWriter::class)->updateContentPlans($this->getOwnerRecord(), $records->modelKeys(), $data['plan_ids'], $detach);
                $notification = Notification::make()->title($detach ? 'Desvinculação concluída' : 'Vinculação concluída')
                    ->body($result['updated'].' conteúdo(s) alterado(s). '.$result['skipped'].' gratuito(s) ignorado(s).'.($result['without_plans'] > 0 ? ' Atenção: '.$result['without_plans'].' conteúdo(s) pago(s) ficaram sem plano vinculado.' : ''));
                if ($result['without_plans'] > 0) {
                    $notification->warning()->persistent();
                } else {
                    $notification->success();
                }
                $notification->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    protected function markdownBulkAction(): BulkAction
    {
        return BulkAction::make('editMarkdown')
            ->label('Editar em Markdown')->icon('heroicon-o-pencil-square')->slideOver()->modalWidth('6xl')
            ->modalDescription('Edite títulos, descrições, módulos e links. Preserve os comentários com identificadores. Use # [Sem módulo] para conteúdos sem módulo. Arquivos, planos, acesso e publicação serão preservados.')
            ->modalSubmitActionLabel('Salvar alterações')
            ->fillForm(fn (Collection $records): array => app(ContentMarkdownEditor::class)->open($this->getOwnerRecord(), $this->contentType, $records->modelKeys()))
            ->steps([
                Step::make('Editar')->schema([
                    Hidden::make('snapshot')->required(),
                    Textarea::make('markdown')->label('Conteúdos em Markdown')->required()->maxLength(100000)->rows(24)
                        ->helperText('Use # Módulo, Título | URL para aulas e Descrição: texto. Para títulos com caracteres especiais, preserve a representação escapada gerada pelo editor.')
                        ->extraInputAttributes(['class' => 'font-mono']),
                ])->afterValidation(function (Get $get): void {
                    $this->markdownReview = app(ContentMarkdownEditor::class)->review($this->getOwnerRecord(), $this->contentType, $get('markdown'), $get('snapshot'));
                }),
                Step::make('Revisar alterações')->schema([
                    SchemaView::make('filament.resources.courses.markdown-review')
                        ->viewData(fn (): array => ['changes' => $this->markdownReview]),
                ]),
            ])
            ->action(function (array $data): void {
                $count = app(ContentMarkdownEditor::class)->save($this->getOwnerRecord(), $this->contentType, $data['markdown'], $data['snapshot']);
                $this->moduleGroupTitles = null;
                Notification::make()->title('Conteúdos atualizados')->body($count.' conteúdo(s) alterado(s).')->success()->send();
            })->deselectRecordsAfterCompletion();
    }

    protected function createContentAction(): Action
    {
        return CreateAction::make()->label('Nova aula')->using(fn (array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['type' => $this->contentType] + $data));
    }

    protected function editContentAction(): Action
    {
        return EditAction::make()->mutateRecordDataUsing(fn (array $data, Content $record): array => $data + ['plan_ids' => $record->plans()->pluck('plans.id')->all()] + ($record->isLicensed() ? [] : ['video_url' => $record->video_url]))->using(fn (Content $record, array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, $data, $record));
    }

    protected function modulesAction(): Action
    {
        return Action::make('modules')->label('Organizar módulos')->modalDescription('Arraste ou use as setas para ordenar. Ao remover um módulo, suas apostilas ou aulas serão preservadas sem módulo. Módulos vazios ficam disponíveis aqui e aparecem na lista quando recebem conteúdos.')->fillForm(fn (): array => ['modules' => $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])->toArray()])->schema([
            Repeater::make('modules')->label('Módulos')->schema([Hidden::make('id'), TextInput::make('title')->label('Nome do módulo')->required()->maxLength(255)])->reorderableWithButtons()->addActionLabel('Adicionar módulo')->deleteAction(fn (Action $action) => $action->requiresConfirmation())->defaultItems(0),
        ])->extraModalFooterActions([
            Action::make('deleteAllModules')->label('Excluir todos os módulos')->icon('heroicon-o-trash')->color('danger')
                ->disabled(fn (): bool => ! $this->getOwnerRecord()->modules()->where('type', $this->contentType)->exists())
                ->requiresConfirmation()->modalHeading('Excluir todos os módulos desta aba?')
                ->modalDescription('Todos os módulos desta aba e deste curso serão excluídos. Os conteúdos serão preservados em Sem módulo, mantendo os planos vinculados. Alterações não salvas nesta janela serão descartadas.')
                ->modalSubmitActionLabel('Excluir todos os módulos')->cancelParentActions()
                ->action(function (): void {
                    $deleted = app(CourseRecordWriter::class)->deleteModules($this->getOwnerRecord(), $this->contentType);
                    $this->moduleGroupTitles = null;
                    $this->removeTableFilter('module_group');
                    $this->deselectAllTableRecords();
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Módulos excluídos')->body($deleted.' módulo(s) excluído(s). Os conteúdos e seus planos foram preservados.')->success()->send();
                }),
        ])->action(function (array $data): void {
            $course = $this->getOwnerRecord();
            Gate::authorize('update', $course);
            Validator::make($data, ['modules' => 'array|max:100', 'modules.*.id' => 'nullable|integer', 'modules.*.title' => 'required|string|max:255'])->validate();
            DB::transaction(function () use ($course, $data): void {
                Course::lockForUpdate()->findOrFail($course->id);
                $existing = $course->modules()->where('type', $this->contentType)->get()->keyBy('id');
                $keep = [];
                foreach (array_values($data['modules']) as $index => $row) {
                    $record = filled($row['id'] ?? null) ? $existing->get($row['id']) : null;
                    if (filled($row['id'] ?? null) && (! $record || in_array($row['id'], $keep))) {
                        throw ValidationException::withMessages(['modules' => 'Módulo inválido ou repetido.']);
                    }
                    $saved = app(CourseRecordWriter::class)->save($course, Module::class, ['title' => $row['title'], 'type' => $this->contentType, 'sort_order' => $index + 1], $record);
                    $keep[] = $saved->id;
                }
                foreach ($existing as $id => $record) {
                    if (! in_array($id, $keep)) {
                        app(CourseRecordWriter::class)->delete($course, $record);
                    }
                }
            });
            $this->moduleGroupTitles = null;
            $this->flushCachedTableRecords();
        });
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        $group = $this->getTableFilterState('module_group')['value'] ?? null;
        abort_unless(filled($group), 422);
        app(CourseOrdering::class)->reorder($this->getOwnerRecord(), Content::class, $order, $this->contentType, $group === 'none' ? null : (int) $group);
        $this->flushCachedTableRecords();
    }
}
