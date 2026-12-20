<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\EditMaterial;
use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ManageLicensing;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Course;
use App\Services\CourseFiles;
use App\Services\LicenseBalance;
use App\Services\LicensingSettings;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use App\Services\SchoolStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $modelLabel = 'curso';

    protected static ?string $pluralModelLabel = 'Cursos / Produtos';

    protected static ?string $recordTitleAttribute = 'title';

    public static function canCreate(): bool
    {
        return parent::canCreate() && app(SchoolContext::class)->current() !== null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('school_id', app(SchoolContext::class)->current()?->id ?? 0)->where('licensing_import_pending', false)->withExists('courseLicenses');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados básicos')->schema([
                TextInput::make('title')->label('Nome do curso')->required()->maxLength(255)->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $operation) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
                TextInput::make('certificate_title')->label('Nome padrão para certificados')->maxLength(255)->helperText('Em branco, utiliza o nome comercial do curso.'),
                TextInput::make('slug')->required()->maxLength(150)->rules(fn (?Course $record): array => ['regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('courses', 'slug')->where('school_id', app(SchoolContext::class)->current()?->id)->ignore($record?->id)]),
                Textarea::make('description')->label('Descrição curta')->maxLength(3000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Apresentação')->schema([
                FileUpload::make('cover_path')->label('Capa horizontal (opcional)')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)
                    ->aboveContent([
                        Image::make(
                            url: fn (Course $record): string => route('preview.asset', [$record, 'cover', 0, 'largura' => 480, 'v' => hash('sha256', $record->cover_path)]),
                            alt: 'Capa salva do curso',
                        )->imageWidth('min(100%, 240px)')->imageHeight('auto')->tooltip('Capa salva')
                            ->visible(fn (?Course $record): bool => filled($record?->cover_path)),
                    ])
                    ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))->preventFilePathTampering()
                    ->uploadingMessage('Enviando capa…')
                    ->getUploadedFileUsing(fn (string $file, ?Course $record): ?array => $record?->cover_path === $file
                        ? app(CourseFiles::class)->previewFile($file, route('preview.asset', [$record, 'cover', 0]))
                        : null)
                    ->helperText(fn (?Course $record): string => 'Recomendado: 960 × 540 px (16:9), em formato horizontal. Aceita JPG, PNG ou WebP estático de até '.(config('eduflow.image_max_kb') / 1024).' MB.'
                        .($record && ! app(SchoolStorage::class)->settings($record->school_id)
                            ? ' '.SchoolStorage::SETUP_REQUIRED
                            : ' Clique em Salvar alterações para aplicar a capa. A imagem aparece inteira na variante comercial. Se quiser exibir a logo da escola no banner, inclua-a na própria arte.'))
                    ->disabled(fn (?Course $record): bool => $record && ! app(SchoolStorage::class)->settings($record->school_id))
                    ->visibleOn('edit'),

                Textarea::make('presentation_description')->label('Descrição comercial')->maxLength(3000)->columnSpanFull(),
                TextInput::make('presentation_video_url')->label('Vídeo de apresentação')->url()->maxLength(2048),
                TextInput::make('learning_title')->label('Título da seção de benefícios')->placeholder('O que você vai aprender')->maxLength(255),
                Textarea::make('learning_description')->label('Descrição da seção de benefícios')->maxLength(3000)->columnSpanFull(),
                Repeater::make('presentation_benefits')->label('Benefícios profissionais')->simple(TextInput::make('benefit')->required()->maxLength(500))
                    ->reorderableWithButtons()->defaultItems(0)->maxItems(20)->columnSpanFull(),
                Repeater::make('presentation_testimonials')->label('Depoimentos')->collapsible()->collapsed()
                    ->itemLabel(fn (array $state): string => filled($state['name'] ?? null) ? $state['name'] : 'Novo depoimento')
                    ->schema([
                        TextInput::make('name')->label('Nome de exibição')->required()->maxLength(120)->live(onBlur: true),
                        Textarea::make('text')->label('Depoimento')->required()->maxLength(1000),
                        TextInput::make('rating')->label('Nota de 1 a 5')->integer()->minValue(1)->maxValue(5),
                        FileUpload::make('photo')->label('Foto')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)->storeFiles(false)->fetchFileInformation(false)->previewable(false)
                            ->preventFilePathTampering(
                                allowFilePathUsing: fn (string $file, ?Course $record): bool => in_array(
                                    $file,
                                    array_column($record?->getOriginal('presentation_testimonials') ?? [], 'photo'),
                                    strict: true,
                                ),
                            )
                            ->maxSize(config('eduflow.image_max_kb'))
                            ->getUploadedFileUsing(function (string $file, ?Course $record): ?array {
                                foreach ($record?->presentation_testimonials ?? [] as $index => $testimonial) {
                                    if (($testimonial['photo'] ?? null) === $file) {
                                        return app(CourseFiles::class)->previewFile($file, route('preview.asset', [$record, 'testimonial', $index]));
                                    }
                                }

                                return null;
                            }),
                        Toggle::make('authorized')->label('Publicação autorizada')->default(false),
                    ])->reorderableWithButtons()->defaultItems(0)->maxItems(20)->columnSpanFull(),
            ])->columns(2)->columnSpanFull()->visibleOn('edit'),
            Section::make('Captação')->description('Quando ativa, exige cadastro para liberar materiais após cadastro e prioriza a inscrição no rodapé. Os planos continuam públicos.')->schema([
                Toggle::make('capture_enabled')->label('Ativar captação')->default(false)->live(),
                Section::make('Textos personalizados')->collapsed()->schema([
                    TextInput::make('conversion_texts.title')->label('Título do cadastro')->maxLength(120)->placeholder(Course::CONVERSION_TEXTS['title'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    Textarea::make('conversion_texts.description')->label('Descrição do cadastro')->maxLength(500)->placeholder(Course::CONVERSION_TEXTS['description'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.bar_headline')->label('Texto ao lado do botão de cadastro')->maxLength(80)
                        ->helperText('Deixe em branco para mostrar somente o botão.')
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.bar')->label('Botão da barra de cadastro')->maxLength(48)->placeholder(Course::CONVERSION_TEXTS['bar'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.submit')->label('Botão do formulário')->maxLength(48)->placeholder(Course::CONVERSION_TEXTS['submit'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.locked')->label('Rótulo bloqueado antes do cadastro')->maxLength(80)->placeholder(Course::CONVERSION_TEXTS['locked'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.unlocked')->label('Rótulo após cadastro')->maxLength(80)->placeholder(Course::CONVERSION_TEXTS['unlocked'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.success')->label('Confirmação do cadastro')->maxLength(255)->placeholder(Course::CONVERSION_TEXTS['success'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.available')->label('Rótulo disponível')->maxLength(80)->placeholder(Course::CONVERSION_TEXTS['available'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.paid')->label('Rótulo de conteúdo pago')->maxLength(80)->placeholder(Course::CONVERSION_TEXTS['paid'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                    TextInput::make('conversion_texts.certificate')->label('Botão do certificado')->maxLength(80)->placeholder(Course::CONVERSION_TEXTS['certificate'])
                        ->visible(fn ($get): bool => (bool) $get('capture_enabled')),
                ])->columns(2)->columnSpanFull()->visible(fn ($get): bool => (bool) $get('capture_enabled')),
            ])->columns(2)->columnSpanFull()->visibleOn('edit'),
            Section::make('Barra comercial')->description('O preço acompanha o plano selecionado. A captação tem prioridade antes do cadastro. O botão leva à página pública de planos.')->schema([
                Toggle::make('commercial_bar_enabled')->label('Exibir barra comercial')->default(true)->live()->columnSpanFull(),
                TextInput::make('bar_headline')->label('Chamada acima do preço')->maxLength(80)->placeholder(Course::DEFAULT_BAR_HEADLINE)->helperText('Até 80 caracteres. Deixe em branco para usar a chamada padrão.')
                    ->visible(fn ($get): bool => (bool) $get('commercial_bar_enabled')),
                TextInput::make('bar_button_text')->label('Texto do botão')->maxLength(32)->placeholder(Course::DEFAULT_BAR_BUTTON_TEXT)->helperText('Até 32 caracteres. Deixe em branco para usar “Ver planos”.')
                    ->visible(fn ($get): bool => (bool) $get('commercial_bar_enabled')),
            ])->columns(2)->columnSpanFull(),
            Section::make('Rastreamento')->collapsed()->schema([
                TextInput::make('meta_pixel_id')->label('Pixel Meta do curso')->autocomplete('off')->regex('/^[0-9]{5,25}$/')->maxLength(25)
                    ->helperText(fn (?Course $record): string => filled($record?->meta_pixel_id) ? 'Pixel Meta cadastrado neste curso.' : 'Pixel Meta não cadastrado neste curso.'),
                TextInput::make('meta_access_token')->label('Token da API de Conversões do curso')->password()->maxLength(1024)
                    ->autocomplete('new-password')
                    ->helperText(fn (?Course $record): string => filled($record?->meta_access_token)
                        ? 'Token cadastrado neste curso. Preencha apenas para substituir. Deixe em branco para manter o token salvo.'
                        : 'Token não cadastrado neste curso. Preencha para cadastrar e salve as alterações.')
                    ->formatStateUsing(fn (): ?string => null)->dehydrated(fn (?string $state): bool => filled($state)),
            ])->columns(2)->columnSpanFull()->visibleOn('edit'),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->label('Curso')->searchable(), TextColumn::make('slug'), TextColumn::make('licensing')->label('Licenciamento')->state(fn (Course $record): ?string => $record->course_licenses_exists ? 'Licenciado · '.app(LicenseBalance::class)->capacity($record).' matrículas' : null)->visible(fn (): bool => app(LicensingSettings::class)->enabled() || app(SchoolCapabilities::class)->exclusive())->badge(), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => ['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'][$state])->badge(), TextColumn::make('updated_at')->label('Atualizado em')->dateTime('d/m/Y H:i')])->filters([SelectFilter::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'])])->recordActions([EditAction::make(), Action::make('preview')->label('Prévia')->icon('heroicon-o-eye')->url(fn (Course $record): string => route('preview.course', $record))->openUrlInNewTab()])->emptyStateHeading('Nenhum curso nesta escola')->emptyStateDescription(fn (): string => ($school = app(SchoolContext::class)->current()) && app(SchoolCapabilities::class)->exclusive() && app(SchoolCapabilities::class)->isLicensed($school) ? 'Escolha um curso do EduFlow para começar.' : 'Selecione uma escola no topo do painel ou crie seu primeiro curso.');
    }

    public static function getRelations(): array
    {
        return [PdfsRelationManager::class, VideosRelationManager::class, CertificatesRelationManager::class, PlansRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListCourses::route('/'), 'create' => CreateCourse::route('/create'), 'edit' => EditCourse::route('/{record}/edit'), 'licensing' => ManageLicensing::route('/{record}/licensing'), 'import' => ImportContents::route('/{record}/import'), 'material' => EditMaterial::route('/{record}/apostilas/{material?}')];
    }
}
