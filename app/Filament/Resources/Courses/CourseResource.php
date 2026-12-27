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
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Course;
use App\Services\CourseCover;
use App\Services\CourseFiles;
use App\Services\LicenseBalance;
use App\Services\LicensingSettings;
use App\Services\PartnerCatalog;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use App\Services\SchoolStorage;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

use function Filament\Support\original_request;

class CourseResource extends Resource
{
    private const RELATION_ICONS = [
        PdfsRelationManager::class => Heroicon::OutlinedBookOpen,
        VideosRelationManager::class => Heroicon::OutlinedPlayCircle,
        CertificatesRelationManager::class => Heroicon::OutlinedAcademicCap,
        PlansRelationManager::class => Heroicon::OutlinedBanknotes,
    ];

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
                TextInput::make('slug')->label('Endereço do curso')->helperText('Use letras minúsculas, números e hífens. O endereço é sugerido a partir do nome.')->required()->maxLength(150)->rules(fn (?Course $record): array => ['regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('courses', 'slug')->where('school_id', app(SchoolContext::class)->current()?->id)->ignore($record?->id)]),
                Textarea::make('description')->label('Descrição curta')->maxLength(3000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Textos de venda')
                ->description(fn (CreateCourse|EditCourse $livewire): string => match (true) {
                    $livewire instanceof CreateCourse => 'O curso já começa com as frases recomendadas. Você pode personalizá-las abaixo.',
                    $livewire->applySalesTextsOnSave => 'Textos preenchidos. Salve o curso para atualizar também os títulos das páginas e os botões e destaques de todos os planos.',
                    default => 'Personalize o cadastro e os botões abaixo. Nas abas Planos e Certificados, use “Editar texto da página” para ajustar os títulos e as descrições.',
                })
                ->schema([
                    Action::make('applyRecommendedTexts')
                        ->label('Usar textos recomendados')->icon(Heroicon::OutlinedSparkles)
                        ->requiresConfirmation()
                        ->modalHeading('Usar textos recomendados?')
                        ->modalDescription(fn (string $operation): string => $operation === 'create'
                            ? 'Vamos preencher novamente os botões, os rótulos e as mensagens de cadastro. Você pode ajustar as frases antes de criar o curso.'
                            : 'Ao salvar, você substituirá as mensagens de cadastro, os rótulos, a barra comercial, o título da seção de benefícios, os textos das páginas de planos e certificados e os botões e destaques de todos os planos. O aviso de compra volta a seguir o padrão da escola. Preços, links e condições de entrega serão mantidos.')
                        ->modalSubmitActionLabel('Preencher textos')
                        ->action(function (CreateCourse|EditCourse $livewire): void {
                            $livewire->data = array_replace($livewire->data, Course::RECOMMENDED_SALES_TEXTS);
                            if ($livewire instanceof EditCourse) {
                                $livewire->applySalesTextsOnSave = true;
                            }
                            Notification::make()->success()->title('Textos preenchidos')->body('Revise e salve o curso para aplicar as alterações.')->send();
                        }),
                    Toggle::make('capture_enabled')->label('Ativar captação')->default(false)
                        ->helperText('O cadastro libera os materiais marcados para acesso após cadastro. Os planos continuam públicos.')->visibleOn('edit'),
                    Section::make('Botões e rótulos')->collapsed()->schema([
                        self::salesText('register', 'Cadastro na apresentação', 48),
                        self::salesText('plans', 'Acesso aos planos e preços', 48),
                        self::salesText('certificate', 'Botão do certificado', 80),
                        self::salesText('available', 'Conteúdo disponível', 80),
                        self::salesText('paid', 'Conteúdo pago', 80),
                        self::salesText('locked', 'Conteúdo antes do cadastro', 80),
                        self::salesText('unlocked', 'Conteúdo após o cadastro', 80),
                    ])->columns(2),
                    Section::make('Mensagens de cadastro')->collapsed()->schema([
                        self::salesText('bar_headline', 'Chamada ao lado do botão', 80)
                            ->helperText('A quantidade de aulas e apostilas é exibida automaticamente.'),
                        self::salesText('bar', 'Botão da barra de cadastro', 48),
                        self::salesText('title', 'Título do cadastro', 120),
                        self::salesText('submit', 'Botão do formulário', 48),
                        Textarea::make('conversion_texts.description')->label('Descrição do cadastro')->maxLength(500)
                            ->default(Course::RECOMMENDED_SALES_TEXTS['conversion_texts']['description'])->placeholder(Course::CONVERSION_TEXTS['description']),
                        self::salesText('success', 'Confirmação do cadastro', 255),
                    ])->columns(2),
                ])->columnSpanFull(),
            Section::make('Capa do curso')->schema([
                ViewField::make('cover_design')->hiddenLabel()->label('Personalizar capa')
                    ->view('filament.resources.courses.cover-editor')
                    ->default(CourseCover::DEFAULT_DESIGN)
                    ->afterStateHydrated(function (ViewField $component, ?Course $record): void {
                        if ($record && ! $record->cover_path && $component->getState() === null) {
                            $component->state(CourseCover::DEFAULT_DESIGN);
                        }
                    })
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (validator(['cover_design' => $value], CourseCover::rules())->fails()) {
                            $fail('Confira o fundo, o ícone e a categoria da capa.');
                        }
                    })
                    ->viewData(fn (?Course $record): array => [
                        'coverSummary' => $record ? CourseCover::editorSummary($record) : '',
                    ]),
            ])->columnSpanFull(),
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
                        .($record && ! app(SchoolStorage::class)->brand($record->school_id)
                            ? ' '.SchoolStorage::SETUP_REQUIRED
                            : ' Clique em Salvar alterações para aplicar a capa. A imagem aparece inteira na variante comercial. Se quiser exibir a logo da escola no banner, inclua-a na própria arte.'))
                    ->disabled(fn (?Course $record): bool => $record && ! app(SchoolStorage::class)->brand($record->school_id))
                    ->visible(fn (string $operation): bool => $operation === 'edit' && config('eduflow.course_cover_upload')),

                Textarea::make('presentation_description')->label('Descrição comercial')->maxLength(3000)->columnSpanFull(),
                TextInput::make('presentation_video_url')->label('Vídeo de apresentação')->url()->maxLength(2048),
                TextInput::make('learning_title')->label('Título da seção de benefícios')->placeholder(Course::RECOMMENDED_SALES_TEXTS['learning_title'])->maxLength(255),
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
            Section::make('Barra comercial')->description('O preço acompanha o plano selecionado. A captação tem prioridade antes do cadastro. O botão leva à página pública de planos.')->schema([
                Toggle::make('commercial_bar_enabled')->label('Exibir barra comercial')->default(true)->live()->columnSpanFull(),
                TextInput::make('bar_headline')->label('Chamada acima do preço')->maxLength(80)->default(Course::RECOMMENDED_SALES_TEXTS['bar_headline'])->placeholder(Course::DEFAULT_BAR_HEADLINE)->helperText('Até 80 caracteres. Deixe em branco para usar a chamada padrão.')
                    ->visible(fn ($get): bool => (bool) $get('commercial_bar_enabled')),
                TextInput::make('bar_button_text')->label('Texto do botão')->maxLength(32)->default(Course::RECOMMENDED_SALES_TEXTS['bar_button_text'])->placeholder(Course::DEFAULT_BAR_BUTTON_TEXT)->helperText('Até 32 caracteres. Deixe em branco para usar “Ver planos”.')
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

    private static function salesText(string $key, string $label, int $limit): TextInput
    {
        return TextInput::make('conversion_texts.'.$key)->label($label)->maxLength($limit)
            ->default(Course::RECOMMENDED_SALES_TEXTS['conversion_texts'][$key])
            ->placeholder(Course::CONVERSION_TEXTS[$key]);
    }

    public static function table(Table $table): Table
    {
        $school = app(SchoolContext::class)->current();
        $mode = app(SchoolContext::class)->adminMode();
        $platform = $mode === 'platform';
        $canLicense = $mode !== 'school' && $school && app(LicensingSettings::class)->producerEnabled($school)
            && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $school);

        if ($platform) {
            $table->modifyQueryUsing(fn (Builder $query): Builder => $query->addSelect([
                'catalog_offer' => app(PartnerCatalog::class)->catalog()->select('id')->whereColumn('source_course_id', 'courses.id')->limit(1),
            ]));
        }

        return $table->columns([
            TextColumn::make('title')->label('Curso')->searchable(),
            TextColumn::make('slug')->label('Endereço')->visible(! $platform),
            TextColumn::make('catalog_offer')->label('Catálogo')->visible($platform)
                ->state(fn (Course $record): string => $record->catalog_offer ? 'Na vitrine' : 'Fora da vitrine')
                ->color(fn (Course $record): string => $record->catalog_offer ? 'success' : 'gray')->badge(),
            TextColumn::make('licensing')->label($platform ? 'Acesso' : 'Licenciamento')
                ->state(fn (Course $record): ?string => $record->course_licenses_exists
                    ? 'Licenciado · '.app(LicenseBalance::class)->capacity($record).' matrículas'
                    : ($canLicense ? ($platform ? 'Licenciamento' : 'Vitrine e créditos') : null))
                ->url(fn (Course $record): ?string => $canLicense && ! $record->course_licenses_exists
                    ? static::getUrl('licensing', ['record' => $record]) : null)
                ->visible(fn (): bool => $canLicense || ($school && app(SchoolCapabilities::class)->isLicensed($school)))
                ->badge(),
            TextColumn::make('status')->label($platform ? 'Venda direta' : 'Status')->formatStateUsing(fn (string $state): string => ['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'][$state])->badge(),
            TextColumn::make('updated_at')->label('Atualizado em')->dateTime('d/m/Y H:i'),
        ])->filters([
            SelectFilter::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado']),
        ])->recordActions([
            EditAction::make(),
            Action::make('preview')->label('Prévia')->icon('heroicon-o-eye')->url(fn (Course $record): string => route('preview.course', $record))->openUrlInNewTab(),
        ])->emptyStateHeading($platform ? 'Nenhum curso modelo' : 'Nenhum curso nesta escola')->emptyStateDescription($platform ? 'Crie um curso e disponibilize conteúdos para as parceiras.' : fn (): string => $school && app(SchoolCapabilities::class)->exclusive() && app(SchoolCapabilities::class)->isLicensed($school) ? 'Escolha um curso do EduFlow para começar.' : 'Selecione uma escola no topo do painel ou crie seu primeiro curso.');
    }

    public static function getRelations(): array
    {
        return array_keys(self::RELATION_ICONS);
    }

    public static function plansUrl(Course $course): string
    {
        return static::getUrl('edit', [
            'record' => $course,
            'relation' => array_search(PlansRelationManager::class, static::getRelations(), true),
        ]);
    }

    public static function courseNavigation(): NavigationBuilder|bool
    {
        $request = original_request();
        if (! $request->routeIs(static::getNavigationItemActiveRoutePattern()) || ! $request->route('record')) {
            return true;
        }

        return once(fn (): NavigationBuilder|bool => static::buildCourseNavigation($request));
    }

    private static function buildCourseNavigation(Request $request): NavigationBuilder|bool
    {
        $course = static::resolveRecordRouteBinding($request->route('record'));
        if (! $course || ! static::canEdit($course)) {
            return true;
        }

        $relations = array_filter(static::getRelations(), fn (string $manager): bool => $manager::canViewForRecord($course, EditCourse::class));
        $active = match ($request->route()->getControllerClass()) {
            EditMaterial::class => PdfsRelationManager::class,
            ImportContents::class => $request->query('type') === 'pdf' ? PdfsRelationManager::class : VideosRelationManager::class,
            EditCourse::class => $relations[$request->query('relation', '')] ?? EditCourse::class,
            default => null,
        };

        $items = [
            NavigationItem::make('Dados do curso')
                ->icon(Heroicon::OutlinedDocumentText)
                ->activeWhen(fn (): bool => $active === EditCourse::class)
                ->url(static::getUrl('edit', ['record' => $course])),
        ];
        $platform = app(SchoolContext::class)->isPlatform();
        $commercial = [];
        foreach ($relations as $key => $manager) {
            $item = NavigationItem::make($manager::getTitle($course, EditCourse::class))
                ->icon(self::RELATION_ICONS[$manager])
                ->activeWhen(fn (): bool => $active === $manager)
                ->url(static::getUrl('edit', ['record' => $course, 'relation' => $key]));
            if ($platform && in_array($manager, [PlansRelationManager::class, CertificatesRelationManager::class], true)) {
                $commercial[] = $item;
            } else {
                $items[] = $item;
            }
        }

        if ($platform && ! $course->isLicensed() && app(LicensingSettings::class)->producerEnabled($course->school)
            && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $course->school)) {
            $items[] = NavigationItem::make('Licenciamento')->icon(Heroicon::OutlinedBuildingLibrary)
                ->activeWhen(fn (): bool => $request->route()->getControllerClass() === ManageLicensing::class)
                ->url(static::getUrl('licensing', ['record' => $course]));
        }

        return (new NavigationBuilder)
            ->item(NavigationItem::make('Voltar aos cursos')->icon(Heroicon::OutlinedArrowLeft)->url(static::getUrl()))
            ->group(NavigationGroup::make($course->title)->collapsible(false)->items($items)
                ->extraSidebarAttributes(['class' => 'course-navigation']))
            ->group('Modelo comercial', $commercial, false);
    }

    public static function getNavigationGroup(): ?string
    {
        return SchoolResource::partnerSchoolNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return app(SchoolContext::class)->current()?->partner_since ? -6 : parent::getNavigationSort();
    }

    public static function hasTitleCaseModelLabel(): bool
    {
        return ! app(SchoolContext::class)->isPlatform() && parent::hasTitleCaseModelLabel();
    }

    public static function getPluralModelLabel(): string
    {
        return app(SchoolContext::class)->isPlatform() ? 'Cursos modelo' : parent::getPluralModelLabel();
    }

    public static function getNavigationLabel(): string
    {
        return app(SchoolContext::class)->current()?->partner_since ? 'Meus cursos' : parent::getNavigationLabel();
    }

    public static function getPages(): array
    {
        return ['index' => ListCourses::route('/'), 'create' => CreateCourse::route('/create'), 'edit' => EditCourse::route('/{record}/edit'), 'licensing' => ManageLicensing::route('/{record}/licensing'), 'import' => ImportContents::route('/{record}/import'), 'material' => EditMaterial::route('/{record}/apostilas/{material?}')];
    }
}
