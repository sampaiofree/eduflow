<?php

namespace App\Filament\Resources\Schools;

use App\Filament\Concerns\FillsPageTexts;
use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Schools\Pages\EditEnrollmentWebhook;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Filament\Resources\Schools\Pages\ListSchools;
use App\Filament\Resources\Schools\Pages\ManageCertificateTemplate;
use App\Filament\Resources\Schools\Pages\ManageEnrollmentWebhooks;
use App\Filament\Resources\Schools\Pages\ManageIntegrations;
use App\Filament\Resources\Schools\Pages\ManageStorage;
use App\Models\School;
use App\Services\CourseFiles;
use App\Services\PageTextDefaults;
use App\Services\PartnerPlatform;
use App\Services\PartnerRegistration;
use App\Services\SchoolBanners;
use App\Services\SchoolContext;
use App\Services\SchoolLegalDocuments;
use App\Services\SchoolLogo;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

use function Filament\Support\original_request;

class SchoolResource extends Resource
{
    use FillsPageTexts;

    public const string SCHOOL_NAVIGATION_GROUP = 'Minha escola';

    public const string CATALOG_NAVIGATION_GROUP = 'Catálogo EduFlow';

    public const string FINANCE_NAVIGATION_GROUP = 'Financeiro';

    public const string SETTINGS_NAVIGATION_GROUP = 'Configurações da escola';

    protected static ?string $model = School::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $modelLabel = 'escola';

    protected static ?string $pluralModelLabel = 'Escolas';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canGloballySearch(): bool
    {
        return ! in_array(app(SchoolContext::class)->adminMode(), ['school', 'support'], true) && parent::canGloballySearch();
    }

    public static function partnerSchoolNavigationGroup(): ?string
    {
        return once(fn (): ?string => app(SchoolContext::class)->current()?->partner_since ? self::SCHOOL_NAVIGATION_GROUP : null);
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        $school = app(SchoolContext::class)->current();

        if (! $school) {
            return $items;
        }

        $recordPageIsActive = fn (string $page): bool => original_request()->routeIs(static::getRouteBaseName().'.'.$page)
            && (string) original_request()->route('record') === (string) $school->getRouteKey();
        $schoolRoutePattern = static::getNavigationItemActiveRoutePattern();

        foreach ($items as $item) {
            $item->isActiveWhen(fn (): bool => original_request()->routeIs($schoolRoutePattern)
                && ! $recordPageIsActive('edit') && ! $recordPageIsActive('storage') && ! $recordPageIsActive('integrations')
                && ! $recordPageIsActive('certificate-template') && ! $recordPageIsActive('webhooks') && ! $recordPageIsActive('webhook'));
        }

        return [
            ...($school->partner_since || app(SchoolContext::class)->adminMode() !== null ? [] : $items),
            NavigationItem::make('Dados da escola')
                ->icon(Heroicon::OutlinedBuildingLibrary)
                ->group(self::SETTINGS_NAVIGATION_GROUP)
                ->sort(1)
                ->isActiveWhen(fn (): bool => $recordPageIsActive('edit'))
                ->url(static::getUrl('edit', ['record' => $school])),
            NavigationItem::make('Modelo de certificado')
                ->visible(auth()->user()->can('update', $school))
                ->icon(Heroicon::OutlinedDocumentText)->group(self::SETTINGS_NAVIGATION_GROUP)->sort(4)
                ->isActiveWhen(fn (): bool => $recordPageIsActive('certificate-template'))
                ->url(static::getUrl('certificate-template', ['record' => $school])),
            NavigationItem::make('Armazenamento')
                ->visible(! $school->partner_since)
                ->icon(Heroicon::OutlinedCircleStack)
                ->group(self::SETTINGS_NAVIGATION_GROUP)
                ->sort(2)
                ->isActiveWhen(fn (): bool => $recordPageIsActive('storage'))
                ->url(static::getUrl('storage', ['record' => $school])),
            NavigationItem::make('Integrações')
                ->visible(auth()->user()->can('manageIntegrations', $school))
                ->icon(Heroicon::OutlinedPuzzlePiece)
                ->group(self::SETTINGS_NAVIGATION_GROUP)
                ->sort(3)
                ->isActiveWhen(fn (): bool => $recordPageIsActive('integrations') || $recordPageIsActive('webhooks') || $recordPageIsActive('webhook'))
                ->url(static::getUrl('integrations', ['record' => $school])),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user?->is_superadmin ? $query : $query->whereHas('users', fn (Builder $q) => $q->whereKey($user?->id));
    }

    public static function form(Schema $schema): Schema
    {
        $whatsAppButtonEnabled = fn (Get $get): bool => (bool) $get('whatsapp_button_enabled');

        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(255)->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $operation) => $operation === 'create' ? $set('slug', app(PartnerRegistration::class)->address((string) $state)) : null),
            TextInput::make('slug')->label('Endereço da escola')->helperText(fn (?School $record): string => $record ? 'Use este endereço para seus alunos entrarem na escola. '.route('student.login', $record->slug) : 'Geramos uma sugestão disponível a partir do nome.')->required()->maxLength(100)->unique(ignoreRecord: true)->rules(['regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(config('eduflow.reserved_slugs'))]),
            Section::make('Logotipo')->schema([
                ViewField::make('logo_design')->label('Criar logotipo')->hiddenLabel()
                    ->view('filament.resources.schools.logo-editor')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (validator(['logo_design' => $value], SchoolLogo::rules())->fails()) {
                            $fail('Escolha uma cor e um ícone disponíveis para o logotipo.');
                        }
                    }),
                FileUpload::make('logo_path')->label('Logotipo atual')->image()
                    ->view('filament.resources.schools.legacy-logo')
                    ->disabled()->dehydrated(false)->deletable(false)->fetchFileInformation(false)->preventFilePathTampering()
                    ->getUploadedFileUsing(fn (string $file, ?School $record): ?array => $record?->logo_path === $file
                        ? app(CourseFiles::class)->previewFile($file, route('preview.school-logo', $record))
                        : null)
                    ->hiddenJs('!! $get("logo_design")')
                    ->visible(fn (?School $record): bool => filled($record?->logo_path)),
            ])->columnSpanFull(),
            Section::make('Visual das páginas de venda')
                ->description('O azul destaca a escola e o verde identifica as ações de cadastro e matrícula. Ao salvar, a paleta vale para todos os cursos da escola.')
                ->schema([
                    ColorPicker::make('primary_color')->label('Cor principal')->default(School::RECOMMENDED_COLORS['primary_color'])->required(),
                    ColorPicker::make('cta_color')->label('Cor dos botões comerciais')->default(School::RECOMMENDED_COLORS['cta_color'])->required(),
                    Action::make('applyRecommendedColors')
                        ->label('Usar cores recomendadas')->icon(Heroicon::OutlinedSwatch)
                        ->action(function (CreateSchool|EditSchool $livewire): void {
                            $livewire->data = array_replace($livewire->data, School::RECOMMENDED_COLORS);
                            Notification::make()->title('Paleta preenchida')->body('Confira as cores e salve a escola para aplicar.')->success()->send();
                        }),
                ])->columns(2)->columnSpanFull(),
            static::schoolPageSection(),
            Section::make('WhatsApp de atendimento')
                ->description('Este número é público e aparece nos links de suporte da escola mesmo com o botão flutuante desligado. O WhatsApp pessoal do seu cadastro permanece separado.')
                ->schema([
                    View::make('filament.support-whatsapp-settings')
                        ->visible(fn (?School $record): bool => (bool) $record?->requiresIntegrationAccess()),
                    TextInput::make('whatsapp')->label('Número de atendimento')
                        ->visible(fn (?School $record): bool => ! $record?->requiresIntegrationAccess())
                        ->prefix('+')->placeholder('5511999999999')->inputMode('numeric')->autocomplete('off')
                        ->helperText('Informe o código do país, o DDD e o número, apenas com dígitos. Os alunos enviarão os comprovantes de Pix para este WhatsApp.')
                        ->required($whatsAppButtonEnabled)
                        ->trim()->regex('/^[1-9][0-9]{9,14}$/')
                        ->validationMessages(['regex' => 'Informe de 10 a 15 dígitos, incluindo o código do país.']),
                    Toggle::make('whatsapp_button_enabled')->label('Exibir botão flutuante')
                        ->disabled(fn (?School $record): bool => $record?->requiresIntegrationAccess() && ! $record->supportWhatsapp())
                        ->helperText('Este botão vale para as páginas dos cursos. Para a vitrine, use a opção em Página da escola.')
                        ->default(false)->live(),
                    CheckboxList::make('whatsapp_button_pages')->label('Onde exibir o botão')
                        ->options(School::WHATSAPP_BUTTON_PAGES)->columns(3)->bulkToggleable()
                        ->helperText('Aulas e Apostilas incluem as páginas individuais de cada conteúdo.')
                        ->visible($whatsAppButtonEnabled)->required()->columnSpanFull(),
                    TextInput::make('whatsapp_button_delay')->label('Tempo até exibir o botão')
                        ->integer()->minValue(0)->maxValue(School::WHATSAPP_BUTTON_MAX_DELAY)->default(0)->suffix('segundos')
                        ->helperText('Defina uma espera de até '.School::WHATSAPP_BUTTON_MAX_DELAY.' segundos. Use 0 para exibir imediatamente.')
                        ->visible($whatsAppButtonEnabled)->required(),
                    Textarea::make('whatsapp_button_message')->label('Mensagem inicial')
                        ->placeholder('Olá! Tenho uma dúvida sobre o curso.')->rows(3)
                        ->helperText('O WhatsApp abre com esse texto de até '.School::WHATSAPP_BUTTON_MAX_MESSAGE_LENGTH.' caracteres. O aluno pode editá-lo antes de enviar.')
                        ->visible($whatsAppButtonEnabled)->trim()->maxLength(School::WHATSAPP_BUTTON_MAX_MESSAGE_LENGTH),
                ])->columns(2)->columnSpanFull(),
            Textarea::make('legal_info')->label('Dados legais do vendedor')->columnSpanFull(),
            Textarea::make('footer_notice')->label('Aviso sobre acesso, compra e certificação')->maxLength(10000)->columnSpanFull(),
            Textarea::make('plan_purchase_notice')
                ->label('Aviso de compra na aba Planos')
                ->helperText('Deixe em branco para ocultar o aviso em todos os cursos da escola.')
                ->rules(['nullable', 'string'])
                ->maxLength(10000)
                ->trim()
                ->columnSpanFull()
                ->visibleOn('edit'),
            Textarea::make('terms_text')->label('Texto dos termos')
                ->default(SchoolLegalDocuments::TERMS_TEXT)
                ->formatStateUsing(fn (?string $state): string => filled($state) ? $state : SchoolLegalDocuments::TERMS_TEXT)
                ->helperText('Personalize os termos ou deixe em branco para usar o modelo padrão.')
                ->rules(['nullable', 'string'])->maxLength(10000)->rows(12)->trim()->columnSpanFull(),
            Textarea::make('privacy_text')->label('Texto da política de privacidade')
                ->default(SchoolLegalDocuments::PRIVACY_TEXT)
                ->formatStateUsing(fn (?string $state): string => filled($state) ? $state : SchoolLegalDocuments::PRIVACY_TEXT)
                ->helperText('Personalize a política de privacidade ou deixe em branco para usar o modelo padrão.')
                ->rules(['nullable', 'string'])->maxLength(10000)->rows(12)->trim()->columnSpanFull(),
            Section::make('Links externos de termos e privacidade')
                ->key('external-legal-links')
                ->collapsible()
                ->collapsed(fn (Get $get): bool => blank($get('terms_url')) && blank($get('privacy_url')))
                ->schema([
                    TextInput::make('terms_url')->label('Link dos termos')->rules(['nullable', 'url:https'])
                        ->helperText('Se preenchido, este link tem prioridade sobre o texto dos termos.'),
                    TextInput::make('privacy_url')->label('Link de privacidade')->rules(['nullable', 'url:https'])
                        ->helperText('Se preenchido, este link tem prioridade sobre o texto da política de privacidade.'),
                ])->columns(2)->columnSpanFull(),
            Toggle::make('tracking_notice_enabled')->label('Exibir aviso de rastreamento')->default(false),
            Toggle::make('tracking_requires_consent')->label('Aguardar aceite para rastrear')->default(false)
                ->helperText('Quando ativado, o aviso permite aceitar ou recusar.'),
            TextInput::make('tracking_notice')->label('Mensagem do aviso de rastreamento')->maxLength(255),
            TextInput::make('tracking_button')->label('Texto do botão do aviso')->maxLength(48),
            TextInput::make('meta_access_token')->label('Token da API de Conversões da escola')->password()->maxLength(1024)
                ->autocomplete('new-password')
                ->helperText('Preencha apenas para cadastrar ou substituir o token. Deixe em branco para manter o token salvo.')
                ->formatStateUsing(fn (): ?string => null)->dehydrated(fn (?string $state): bool => filled($state)),
            TextInput::make('meta_pixel_id')
                ->label('ID do Pixel da Meta')
                ->helperText('Informe apenas os dígitos. O Pixel acompanha a página da escola e os cursos sem um ID próprio.')
                ->inputMode('numeric')
                ->autocomplete('off')
                ->trim()
                ->regex(School::META_PIXEL_ID_PATTERN)
                ->validationMessages(['regex' => 'Informe um ID de 5 a 25 dígitos.']),
            Select::make('status')->options(['active' => 'Ativa', 'inactive' => 'Inativa'])->default('active')->required(),
        ]);
    }

    private static function schoolPageSection(): Section
    {
        return Section::make('Página da escola')
            ->id('pagina-da-escola')->extraAttributes(['class' => 'scroll-mt-24'])
            ->description('Preencha o título, a apresentação e os diferenciais com sugestões ou escreva seus próprios textos. Revise e salve para publicar.')
            ->headerActions([
                Action::make('viewSchoolPage')->label('Abrir página')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (School $record): string => route('public.school', $record->slug))->openUrlInNewTab()
                    ->visible(fn (?School $record): bool => $record?->status === 'active' && ! app(PartnerPlatform::class)->missingSupport($record)),
            ])
            ->schema([
                TextInput::make('school_page.title')->label('Título de abertura')->trim()->maxLength(100)
                    ->afterLabel(self::fillTextsAction('fillSchoolPage', 'Preencher apresentação', [
                        'school_page.title' => PageTextDefaults::SCHOOL['title'],
                        'school_page.description' => PageTextDefaults::SCHOOL['description'],
                    ], 'school_page.highlights', PageTextDefaults::HIGHLIGHTS, 'title', 3))
                    ->placeholder(PageTextDefaults::SCHOOL['title'])->columnSpanFull(),
                Textarea::make('school_page.description')->label('Apresentação da escola')->trim()->maxLength(400)->rows(3)
                    ->placeholder('Conte em poucas palavras quem pode estudar aqui e o que vai aprender.')->columnSpanFull(),
                ViewField::make('school_page.banner')->label('Foto de abertura')->view('filament.resources.schools.banner-gallery')
                    ->default('estudos')->required()->rules(['string', Rule::in(array_keys(SchoolBanners::OPTIONS))])
                    ->validationMessages(['in' => 'Escolha uma das fotos da galeria.'])->columnSpanFull(),
                Select::make('school_page.featured_course_ids')->label('Cursos em destaque')
                    ->options(fn (?School $record): array => $record?->showcaseCourses()->orderBy('title')->pluck('title', 'id')->all() ?? [])
                    ->multiple()->searchable()->maxItems(3)->placeholder('Escolher cursos')
                    ->helperText('Escolha até 3 cursos publicados para aparecerem primeiro.'),
                Toggle::make('school_page.show_prices')->label('Mostrar preços nos cursos')->default(false)
                    ->helperText('Mostra o menor preço disponível quando a venda está liberada.'),
                Toggle::make('school_page.show_whatsapp')->label('Botão flutuante do WhatsApp')->default(true)
                    ->helperText(fn (?School $record): string => $record?->supportWhatsapp()
                        ? 'Permite falar com a escola pelo WhatsApp de atendimento na página da escola.'
                        : 'Confirme o WhatsApp de atendimento para o botão aparecer na página da escola.')
                    ->columnSpanFull(),
                Repeater::make('school_page.highlights')->label('Diferenciais da escola')
                    ->helperText('Mostre até 3 motivos para estudar aqui.')->addActionLabel('Adicionar diferencial')
                    ->schema([
                        TextInput::make('title')->label('Diferencial')->placeholder('Aulas práticas')->trim()->required()->maxLength(60),
                        Textarea::make('description')->label('Descrição')->trim()->required()->maxLength(200)->rows(2),
                    ])->reorderableWithButtons()->defaultItems(0)->maxItems(3)->columnSpanFull(),
                self::testimonialsField('school_page.testimonials', 'A página da escola mostra até 3 relatos autorizados e completa os espaços livres com depoimentos dos cursos.'),
                Repeater::make('faq')->label('Perguntas frequentes')->addActionLabel('Adicionar pergunta')
                    ->afterLabel(self::fillTextsAction('fillFaq', 'Preencher perguntas', list: 'faq', suggestions: PageTextDefaults::FAQ, key: 'question', limit: 100))
                    ->collapsible()->collapsed()->itemLabel(fn (array $state): string => filled($state['question'] ?? null) ? $state['question'] : 'Nova pergunta')
                    ->helperText('As respostas também aparecem na apresentação dos cursos.')
                    ->schema([
                        TextInput::make('question')->label('Pergunta')->required()->maxLength(255),
                        Textarea::make('answer')->label('Resposta')->required()->maxLength(10000)->rows(4),
                    ])->reorderableWithButtons()->defaultItems(0)->maxItems(100)->columnSpanFull(),
            ])->columns(2)->columnSpanFull()->visibleOn('edit');
    }

    public static function table(Table $table): Table
    {
        $officialId = app(SchoolContext::class)->isPlatform() ? app(SchoolContext::class)->current()?->id : null;

        return $table->columns([TextColumn::make('name')->label('Nome')->searchable(), TextColumn::make('slug'), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativa' : 'Inativa')->badge()])->recordActions([
            EditAction::make(),
            Action::make('support')->label('Entrar em suporte')->icon(Heroicon::OutlinedLifebuoy)
                ->visible(fn (School $record): bool => $officialId !== null && $record->id !== $officialId)
                ->action(function (School $record): void {
                    $context = app(SchoolContext::class);
                    abort_unless($context->isPlatform(), 403);
                    $context->switchMode('support', $record);
                    redirect()->route('filament.admin.pages.dashboard');
                }),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchools::route('/'),
            'create' => CreateSchool::route('/create'),
            'edit' => EditSchool::route('/{record}/edit'),
            'certificate-template' => ManageCertificateTemplate::route('/{record}/certificate-template'),
            'storage' => ManageStorage::route('/{record}/storage'),
            'integrations' => ManageIntegrations::route('/{record}/integrations'),
            'webhooks' => ManageEnrollmentWebhooks::route('/{record}/integrations/webhooks'),
            'webhook' => EditEnrollmentWebhook::route('/{record}/integrations/webhooks/{webhook}'),
        ];
    }
}
