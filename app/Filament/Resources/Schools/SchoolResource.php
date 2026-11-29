<?php

namespace App\Filament\Resources\Schools;

use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Filament\Resources\Schools\Pages\ListSchools;
use App\Filament\Resources\Schools\Pages\ManageStorage;
use App\Models\Course;
use App\Models\School;
use App\Services\CourseFiles;
use App\Services\SchoolStorage;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SchoolResource extends Resource
{
    protected static ?string $model = School::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $modelLabel = 'escola';

    protected static ?string $pluralModelLabel = 'Escolas';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user?->is_superadmin ? $query : $query->whereHas('users', fn (Builder $q) => $q->whereKey($user?->id));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(255)->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $operation) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
            TextInput::make('slug')->required()->maxLength(100)->unique(ignoreRecord: true)->rules(['regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(config('eduflow.reserved_slugs'))]),
            FileUpload::make('logo_path')->label('Logotipo')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)
                ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))->preventFilePathTampering()
                ->getUploadedFileUsing(fn (string $file, ?School $record): ?array => $record?->logo_path === $file
                    ? app(CourseFiles::class)->previewFile($file, route('preview.school-logo', $record))
                    : null)
                ->helperText(fn (?School $record): ?string => $record && ! app(SchoolStorage::class)->settings($record->id) ? SchoolStorage::SETUP_REQUIRED : null)
                ->disabled(fn (?School $record): bool => $record && ! app(SchoolStorage::class)->settings($record->id))
                ->visibleOn('edit'),
            ColorPicker::make('primary_color')->label('Cor principal')->default('#06498F')->required(),
            ColorPicker::make('cta_color')->label('Cor dos botões comerciais')->default('#087E30')->required(),
            TextInput::make('whatsapp')->label('WhatsApp')->helperText('Código do país e número, somente dígitos. Ex.: 5511999999999')->rules(['nullable', 'regex:/^[1-9][0-9]{9,14}$/']),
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
            TextInput::make('terms_url')->label('Link dos termos')->rules(['nullable', 'url:https']),
            TextInput::make('privacy_url')->label('Link de privacidade')->rules(['nullable', 'url:https']),
            TextInput::make('meta_pixel_id')
                ->label('ID do Pixel da Meta')
                ->helperText('Informe apenas os dígitos. Deixe em branco para desativar o Pixel nos cursos da escola.')
                ->inputMode('numeric')
                ->trim()
                ->regex(School::META_PIXEL_ID_PATTERN)
                ->validationMessages(['regex' => 'Informe um ID de 5 a 25 dígitos.']),
            Select::make('status')->options(['active' => 'Ativa', 'inactive' => 'Inativa'])->default('active')->required(),
            Section::make('Padrões de apresentação')->schema([
                Select::make('default_home_variant')->label('Modelo padrão da página pública')->options(Course::HOME_VARIANTS)->default(School::DEFAULT_LAYOUTS['default_home_variant'])->required(),
                Select::make('default_plan_variant')->label('Modelo de planos')->options(Course::PLAN_VARIANTS)->default(School::DEFAULT_LAYOUTS['default_plan_variant'])->required(),
                Select::make('default_certificate_variant')->label('Modelo de certificados')->options(Course::CERTIFICATE_VARIANTS)->default(School::DEFAULT_LAYOUTS['default_certificate_variant'])->required(),
            ])->columns(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Nome')->searchable(), TextColumn::make('slug'), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativa' : 'Inativa')->badge()])->recordActions([EditAction::make()]);
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([EditSchool::class, ManageStorage::class]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSchools::route('/'), 'create' => CreateSchool::route('/create'), 'edit' => EditSchool::route('/{record}/edit'), 'storage' => ManageStorage::route('/{record}/storage')];
    }
}
