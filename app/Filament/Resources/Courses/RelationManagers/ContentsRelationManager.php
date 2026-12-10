<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Services\CourseOrdering;
use App\Services\CourseRecordWriter;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

abstract class ContentsRelationManager extends RelationManager
{
    use ReportsDomainErrors;

    protected static string $relationship = 'contents';

    protected static ?string $recordTitleAttribute = 'title';

    protected string $contentType;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(255),
            Select::make('module_id')->label('Módulo')->placeholder('Sem módulo')->options(fn (): array => $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->pluck('title', 'id')->all())->searchable(),
            Select::make('access_level')->label('Nível de acesso')->options(Content::LEVELS)->default('paid')->required()->live(),
            Select::make('plan_ids')->label('Planos que liberam este conteúdo')->multiple()->searchable()
                ->options(fn (): array => $this->getOwnerRecord()->plans()->orderBy('name')->pluck('name', 'id')->all())
                ->visible(fn (Get $get): bool => $get('access_level') === 'paid'),
            Select::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado'])->default('draft')->required(),
            TextInput::make('video_url')->label('URL do YouTube ou Vimeo')->rules(['nullable', 'url:https'])->visible(fn (): bool => $this->contentType === 'video')->required(fn (Get $get): bool => $this->contentType === 'video' && $get('access_level') !== 'paid' && $get('status') === 'published'),
            Textarea::make('description')->label('Descrição (opcional)')->maxLength(10000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('type', $this->contentType)->with('module')->withExists(['pages', 'plans']))->recordTitleAttribute('title')->defaultSort('sort_order')->reorderable('sort_order', fn (): bool => filled($this->getTableFilterState('module_group')['value'] ?? null))->paginated(false)
            ->columns([TextColumn::make('title')->label('Título')->searchable()->wrap(), TextColumn::make('module.title')->label('Módulo')->placeholder('Sem módulo'), TextColumn::make('access_level')->label('Nível de acesso')->formatStateUsing(fn (string $state): string => Content::LEVELS[$state])->badge(), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'published' ? 'Publicado' : 'Rascunho')->badge(),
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
            ])
            ->recordActions([
                $this->editContentAction(),
                Action::make('up')->label('Subir')->icon('heroicon-o-arrow-up')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'up')),
                Action::make('down')->label('Descer')->icon('heroicon-o-arrow-down')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'down')),
                DeleteAction::make()->using(fn (Content $record) => app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record)),
            ]);
    }

    protected function createContentAction(): Action
    {
        return CreateAction::make()->label('Nova aula')->using(fn (array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['type' => $this->contentType] + $data));
    }

    protected function editContentAction(): Action
    {
        return EditAction::make()->mutateRecordDataUsing(fn (array $data, Content $record): array => $data + ['plan_ids' => $record->plans()->pluck('plans.id')->all(), 'video_url' => $record->video_url])->using(fn (Content $record, array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, $data, $record));
    }

    protected function modulesAction(): Action
    {
        return Action::make('modules')->label('Organizar módulos')->modalDescription('Arraste ou use as setas para ordenar. Ao remover um módulo, suas apostilas ou aulas serão preservadas sem módulo.')->fillForm(fn (): array => ['modules' => $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])->toArray()])->schema([
            Repeater::make('modules')->label('Módulos')->schema([Hidden::make('id'), TextInput::make('title')->label('Nome do módulo')->required()->maxLength(255)])->reorderableWithButtons()->addActionLabel('Adicionar módulo')->deleteAction(fn (Action $action) => $action->requiresConfirmation())->defaultItems(0),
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
