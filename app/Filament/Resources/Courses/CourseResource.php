<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Course;
use App\Services\CourseFiles;
use App\Services\SchoolContext;
use App\Services\SchoolStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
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
        return parent::getEloquentQuery()->where('school_id', app(SchoolContext::class)->current()?->id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Nome do curso')->required()->maxLength(255)->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $operation) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
            TextInput::make('slug')->required()->maxLength(150)->rules(fn (?Course $record): array => ['regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('courses', 'slug')->where('school_id', app(SchoolContext::class)->current()?->id)->ignore($record?->id)]),
            Textarea::make('description')->label('Descrição curta')->maxLength(3000)->columnSpanFull(),
            Section::make('Apresentação')->schema([
                Select::make('default_home_variant')->label('Modelo padrão da página pública')->options(Course::HOME_VARIANTS)->placeholder('Usar padrão da escola'),
                Select::make('default_plan_variant')->label('Modelo de planos')->options(Course::PLAN_VARIANTS)->placeholder('Usar padrão da escola'),
                Select::make('default_certificate_variant')->label('Modelo de certificados')->options(Course::CERTIFICATE_VARIANTS)->placeholder('Usar padrão da escola'),
            ])->columns(3)->columnSpanFull(),
            FileUpload::make('cover_path')->label('Capa horizontal (opcional)')->image()->acceptedFileTypes(CourseFiles::IMAGE_MIMES)
                ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))->preventFilePathTampering()
                ->getUploadedFileUsing(fn (string $file, ?Course $record): ?array => $record?->cover_path === $file
                    ? app(CourseFiles::class)->previewFile($file, route('preview.asset', [$record, 'cover', 0]))
                    : null)
                ->helperText(fn (?Course $record): string => $record && ! app(SchoolStorage::class)->settings($record->school_id)
                    ? SchoolStorage::SETUP_REQUIRED
                    : 'A imagem aparece inteira na variante comercial. Se quiser exibir a logo da escola no banner, inclua-a na própria arte.')
                ->disabled(fn (?Course $record): bool => $record && ! app(SchoolStorage::class)->settings($record->school_id))
                ->visibleOn('edit'),
            Section::make('Barra comercial')->description('O preço acompanha o plano selecionado. O botão leva à seção de planos do curso.')->schema([
                TextInput::make('bar_headline')->label('Chamada acima do preço')->maxLength(80)->placeholder(Course::DEFAULT_BAR_HEADLINE)->helperText('Até 80 caracteres. Deixe em branco para usar a chamada padrão.'),
                TextInput::make('bar_button_text')->label('Texto do botão')->maxLength(32)->placeholder(Course::DEFAULT_BAR_BUTTON_TEXT)->helperText('Até 32 caracteres. Deixe em branco para usar “Ver planos”.'),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->label('Curso')->searchable(), TextColumn::make('slug'), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => ['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'][$state])->badge(), TextColumn::make('updated_at')->label('Atualizado em')->dateTime('d/m/Y H:i')])->filters([SelectFilter::make('status')->options(['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'])])->recordActions([EditAction::make(), Action::make('preview')->label('Prévia')->icon('heroicon-o-eye')->url(fn (Course $record): string => route('preview.course', $record))->openUrlInNewTab()])->emptyStateHeading('Nenhum curso nesta escola')->emptyStateDescription('Selecione uma escola no topo do painel ou crie seu primeiro curso.');
    }

    public static function getRelations(): array
    {
        return [PdfsRelationManager::class, VideosRelationManager::class, CertificatesRelationManager::class, PlansRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListCourses::route('/'), 'create' => CreateCourse::route('/create'), 'edit' => EditCourse::route('/{record}/edit'), 'import' => ImportContents::route('/{record}/import')];
    }
}
