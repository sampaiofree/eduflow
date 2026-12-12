<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Concerns\EditsPageIntroduction;
use App\Filament\Concerns\ReportsDomainErrors;
use App\Models\Certificate;
use App\Models\CertificateFormation;
use App\Models\Course;
use App\Services\CertificateMedia;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseFiles;
use App\Services\CourseOrdering;
use App\Services\CourseRecordWriter;
use App\Services\SchoolStorage;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CertificatesRelationManager extends RelationManager
{
    use EditsPageIntroduction;
    use ReportsDomainErrors;

    protected static string $relationship = 'certificates';

    protected static ?string $title = 'Certificados';

    protected static ?string $modelLabel = 'certificado';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(255),
            Select::make('formation_id')->label('Formação')->searchable()
                ->helperText('Certificados da mesma formação aparecem juntos. Deixe vazio para apresentar separadamente.')
                ->options(fn (): array => CertificateFormation::where('school_id', $this->getOwnerRecord()->school_id)->where('course_id', $this->getOwnerRecord()->id)->orderBy('name')->pluck('name', 'id')->all())
                ->createOptionForm([TextInput::make('name')->label('Nome da formação')->required()->maxLength(255)])
                ->createOptionUsing(fn (array $data): int => app(CourseRecordWriter::class)->createFormation($this->getOwnerRecord(), $data['name'])->id)
                ->createOptionAction(fn (Action $action): Action => $action->authorize(fn (): bool => auth()->user()->can('update', $this->getOwnerRecord()))),
            TextInput::make('hours')->label('Carga horária (horas)')->integer()->minValue(1)->maxValue(100000)->required(),
            Repeater::make('model_images')
                ->label('Imagens do certificado')
                ->helperText(fn (): string => app(SchoolStorage::class)->settings($this->getOwnerRecord()->school_id) ? 'A primeira imagem será a capa. Use imagens sem dados pessoais reais. Salve o certificado para aplicar as alterações.' : SchoolStorage::SETUP_REQUIRED)
                ->defaultItems(0)
                ->maxItems(Certificate::MAX_MODEL_IMAGES)
                ->addActionLabel('Adicionar imagem')
                ->reorderableWithButtons()
                ->schema([
                    FileUpload::make('path')
                        ->label('Imagem')
                        ->required()
                        ->image()
                        ->acceptedFileTypes(CourseFiles::IMAGE_MIMES)
                        ->storeFiles(false)
                        ->fetchFileInformation(false)
                        ->uploadingMessage('Enviando imagem…')
                        ->disabled(fn (): bool => ! app(SchoolStorage::class)->settings($this->getOwnerRecord()->school_id))
                        ->saved()
                        ->getUploadedFileUsing(function (string $file, ?Certificate $record): ?array {
                            $index = $record ? array_search($file, array_column($record->modelImages(), 'path'), true) : false;

                            return $index === false ? null : app(CourseFiles::class)->previewFile($file, route('preview.asset', [$this->getOwnerRecord(), 'certificate', $record->id, 'imagem' => $index + 1]));
                        })
                        ->maxSize(config('eduflow.image_max_kb'))
                        ->preventFilePathTampering(allowFilePathUsing: fn (string $file, ?Certificate $record): bool => $record && in_array($file, array_column($record->modelImages(), 'path'), true)),
                    TextInput::make('label')->label('Rótulo')->placeholder('Ex.: Frente')->maxLength(Certificate::MAX_IMAGE_LABEL_LENGTH),
                ])
                ->columnSpanFull(),
            Select::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado'])->default('draft')->required(),
            Textarea::make('description')->label('Descrição')->maxLength(10000),
            Textarea::make('requirements')->label('Requisitos reais para obtenção')->maxLength(10000),
            Select::make('plan_ids')->label('Planos vinculados')->options(fn (): array => $this->getOwnerRecord()->plans()->orderBy('sort_order')->pluck('name', 'id')->all())->multiple()->searchable()->default([]),
            Textarea::make('curriculum_text')->label('Conteúdo programático manual')->maxLength(60000)->rows(8)
                ->helperText('Usado na vitrine e no verso dos modelos personalizados, quando a variável estiver mapeada.')
                ->visible(fn (Get $get): bool => $get('template_mode') === 'custom'),
            Section::make('Emissão do certificado')->columnSpanFull()->schema([
                Toggle::make('issue_enabled')->label('Habilitar emissão')->default(false),
                Select::make('template_mode')->label('Modelo de emissão')->options(function (?Certificate $record): array {
                    $resolver = app(CertificateTemplateResolver::class);
                    $available = $resolver->ready($resolver->school($this->getOwnerRecord()->school));

                    return ['custom' => 'Personalizado'] + ($available || $record?->template_mode === 'school_default' ? ['school_default' => 'Padrão da escola'] : []);
                })->default(function (): string {
                    $resolver = app(CertificateTemplateResolver::class);

                    return $resolver->ready($resolver->school($this->getOwnerRecord()->school)) ? 'school_default' : 'custom';
                })->required()->live(),
                Text::make('Usa a arte e o mapa da escola. A grade automática reúne todas as videoaulas publicadas do plano de referência. Para conferir a arte, abra a prévia abaixo.')
                    ->visible(fn (Get $get): bool => $get('template_mode') === 'school_default'),
                ViewField::make('school_template_preview')->view('filament.resources.courses.school-certificate-preview')->dehydrated(false)
                    ->visible(fn (Get $get): bool => $get('template_mode') === 'school_default')->columnSpanFull(),
                $this->templateUpload('front', 'Imagem base da frente'),
                $this->templateUpload('back', 'Imagem base do verso'),
                ViewField::make('layout_map')->label('Posições dos campos')->default([])->view('filament.resources.courses.certificate-layout')
                    ->visible(fn (Get $get): bool => $get('template_mode') === 'custom')->columnSpanFull(),
            ]),
        ]);
    }

    private function templateUpload(string $side, string $label): FileUpload
    {
        $attribute = 'template_'.$side.'_path';

        return FileUpload::make($attribute)->visible(fn (Get $get): bool => $get('template_mode') === 'custom')->label($label)->image()->acceptedFileTypes(CertificateMedia::TEMPLATE_MIMES)
            ->helperText('Salve a arte para posicionar os campos. Trocar a arte desativa a emissão até revisar o mapa.')
            ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))
            ->disabled(fn (): bool => ! app(SchoolStorage::class)->settings($this->getOwnerRecord()->school_id))->saved()
            ->getUploadedFileUsing(function (string $file, ?Certificate $record) use ($attribute, $side): ?array {
                return $file === $record?->$attribute
                    ? ['type' => 'image/png'] + app(CourseFiles::class)->previewFile($file, route('preview.certificate.template', [$this->getOwnerRecord(), $record->id, $side]))
                    : null;
            })
            ->preventFilePathTampering(allowFilePathUsing: fn (string $file, ?Certificate $record): bool => $file === $record?->$attribute);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('plans'))->recordTitleAttribute('title')->defaultSort('sort_order')->reorderable('sort_order')->paginated(false)->columns([
            TextColumn::make('title')->label('Certificação')->wrap(), TextColumn::make('hours')->label('Horas'), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'published' ? 'Publicado' : 'Rascunho')->badge(), TextColumn::make('plans.name')->label('Planos')->badge(), TextColumn::make('eligibility')->label('Publicação')->state(fn (Certificate $record): string => $record->plans->contains('status', 'active') ? 'Com oferta ativa' : 'Oculto: sem plano ativo')->color(fn (Certificate $record): string => $record->plans->contains('status', 'active') ? 'success' : 'warning'),
        ])->headerActions([
            $this->editPageIntroductionAction('certificate_page_title', 'certificate_page_description', fn (Course $course): array => $course->certificatePageIntroduction()),
            CreateAction::make()->using(fn (array $data): Certificate => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Certificate::class, $data)),
        ])->recordActions([
            EditAction::make()
                ->mutateRecordDataUsing(fn (array $data, Certificate $record): array => array_replace($data, [
                    'model_images' => $record->modelImages(),
                    'plan_ids' => $record->plans()->pluck('plans.id')->all(),
                ]))
                ->using(fn (Certificate $record, array $data): Certificate => app(CourseRecordWriter::class)->save($this->getOwnerRecord(), Certificate::class, $data, $record)),
            Action::make('duplicate')->label('Duplicar')->icon('heroicon-o-document-duplicate')
                ->modalHeading('Duplicar certificado')
                ->modalDescription('A cópia será criada em rascunho, com as mesmas imagens e planos vinculados.')
                ->modalSubmitActionLabel('Duplicar')
                ->fillForm(fn (Certificate $record): array => ['title' => Str::limit($record->title, 247, '').' (cópia)'])
                ->schema([TextInput::make('title')->label('Título da cópia')->required()->maxLength(255)])
                ->action(function (Certificate $record, array $data): void {
                    app(CourseRecordWriter::class)->duplicate($this->getOwnerRecord(), $record, $data['title']);
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Certificado duplicado')->success()->send();
                }),
            Action::make('up')->label('Subir')->icon('heroicon-o-arrow-up')->iconButton()->action(fn (Certificate $record) => app(CourseOrdering::class)->move($record, 'up')),
            Action::make('down')->label('Descer')->icon('heroicon-o-arrow-down')->iconButton()->action(fn (Certificate $record) => app(CourseOrdering::class)->move($record, 'down')),
            DeleteAction::make()->using(fn (Certificate $record) => app(CourseRecordWriter::class)->delete($this->getOwnerRecord(), $record)),
        ]);
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        app(CourseOrdering::class)->reorder($this->getOwnerRecord(), Certificate::class, $order);
        $this->flushCachedTableRecords();
    }
}
