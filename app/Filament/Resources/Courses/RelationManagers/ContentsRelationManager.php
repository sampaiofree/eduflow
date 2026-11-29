<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Services\CourseFiles;
use App\Services\CourseOrdering;
use App\Services\CourseRecordWriter;
use App\Services\SchoolStorage;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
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
            Toggle::make('is_free')->label('Gratuito')->default(false)->live(),
            Select::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado'])->default('draft')->required(),
            FileUpload::make('pdf_path')->label('Arquivo PDF')->storeFiles(false)->fetchFileInformation(false)->acceptedFileTypes(['application/pdf'])->maxSize(config('eduflow.pdf_max_kb'))->preventFilePathTampering()->previewable(false)
                ->getUploadedFileUsing(fn (string $file, ?Content $record): ?array => $record?->pdf_path === $file
                    ? app(CourseFiles::class)->previewFile($file, route('preview.asset', [$this->getOwnerRecord(), 'pdf', $record->id]))
                    : null)
                ->helperText(fn (): ?string => app(SchoolStorage::class)->settings($this->getOwnerRecord()->school_id) ? null : SchoolStorage::SETUP_REQUIRED)
                ->disabled(fn (): bool => ! app(SchoolStorage::class)->settings($this->getOwnerRecord()->school_id))
                ->visible(fn (Get $get): bool => $this->contentType === 'pdf' && (bool) $get('is_free'))->required(fn (Get $get): bool => $this->contentType === 'pdf' && $get('is_free') && $get('status') === 'published'),
            TextInput::make('video_url')->label('URL do YouTube ou Vimeo')->rules(['nullable', 'url:https'])->visible(fn (Get $get): bool => $this->contentType === 'video' && (bool) $get('is_free'))->required(fn (Get $get): bool => $this->contentType === 'video' && $get('is_free') && $get('status') === 'published'),
            Textarea::make('description')->label('Descrição (opcional)')->maxLength(10000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('type', $this->contentType)->with('module'))->recordTitleAttribute('title')->defaultSort('sort_order')->reorderable('sort_order', fn (): bool => filled($this->getTableFilterState('module_group')['value'] ?? null))->paginated(false)
            ->columns([TextColumn::make('title')->label('Título')->searchable()->wrap(), TextColumn::make('module.title')->label('Módulo')->placeholder('Sem módulo'), IconColumn::make('is_free')->label('Gratuito')->boolean(), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'published' ? 'Publicado' : 'Rascunho')->badge()])
            ->filters([SelectFilter::make('module_group')->label('Módulo')->options(fn (): array => ['none' => 'Sem módulo'] + $this->getOwnerRecord()->modules()->where('type', $this->contentType)->orderBy('sort_order')->pluck('title', 'id')->all())->query(function (Builder $query, array $data): Builder {
                $value = $data['value'] ?? null;

                return filled($value) ? ($value === 'none' ? $query->whereNull('module_id') : $query->where('module_id', $value)) : $query;
            })])
            ->headerActions([
                CreateAction::make()->label($this->contentType === 'pdf' ? 'Nova apostila' : 'Nova aula')->using(fn (array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, ['type' => $this->contentType] + $data)),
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
                EditAction::make()->mutateRecordDataUsing(fn (array $data, Content $record): array => $data + ['pdf_path' => $record->pdf_path, 'video_url' => $record->video_url])->using(fn (Content $record, array $data): Content => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Content::class, $data, $record)),
                Action::make('up')->label('Subir')->icon('heroicon-o-arrow-up')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'up')),
                Action::make('down')->label('Descer')->icon('heroicon-o-arrow-down')->iconButton()->action(fn (Content $record) => app(CourseOrdering::class)->move($record, 'down')),
                DeleteAction::make()->using(fn (Content $record) => app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record)),
            ]);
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
