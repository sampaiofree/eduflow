<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'administrador';

    protected static ?string $pluralModelLabel = 'Administradores';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canGloballySearch(): bool
    {
        return ! in_array(app(SchoolContext::class)->adminMode(), ['school', 'support'], true) && parent::canGloballySearch();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return app(SchoolContext::class)->adminMode() === null && parent::shouldRegisterNavigation();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(255),
            TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            TextInput::make('password')->label('Senha')->password()->revealable()->rule(Password::min(12)->letters()->numbers())->dehydrated(fn ($state): bool => filled($state))->required(fn (string $operation): bool => $operation === 'create'),
            Toggle::make('is_superadmin')->label('Superadministrador')->default(false)->live(),
            Select::make('schools')->label('Escola autorizada')
                ->relationship('schools', 'name', modifyQueryUsing: fn ($query) => $query->when(app(SchoolCapabilities::class)->exclusive() && app(SchoolCapabilities::class)->officialSchoolId() !== null, fn ($schools) => $schools->where('schools.id', '!=', app(SchoolCapabilities::class)->officialSchoolId())))
                ->multiple()->maxItems(1)->preload()->searchable()
                ->hidden(fn (Get $get): bool => (bool) $get('is_superadmin'))
                ->validationMessages(['max' => 'Cada administrador pode gerenciar apenas uma escola.']),
            Select::make('status')->options(['active' => 'Ativo', 'inactive' => 'Inativo'])->default('active')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $capabilities = app(SchoolCapabilities::class);
        $exclusive = $capabilities->exclusive();
        $officialId = $exclusive ? $capabilities->officialSchoolId() : null;
        $officialName = $officialId === null ? null : School::whereKey($officialId)->value('name');

        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with('schools'))
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                IconColumn::make('is_superadmin')->label('Superadmin')->boolean(),
                TextColumn::make('schools.name')->label('Escolas')->badge()
                    ->state(function (User $record) use ($exclusive, $officialId, $officialName): array {
                        if ($exclusive && $record->is_superadmin && $record->status === 'active') {
                            return $officialName === null ? ['Todas as escolas'] : [$officialName.' · Oficial', 'Todas as escolas'];
                        }

                        return $record->schools->where('id', '!=', $officialId)->pluck('name')->all();
                    }),
                TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativo' : 'Inativo'),
            ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/'), 'create' => CreateUser::route('/create'), 'edit' => EditUser::route('/{record}/edit')];
    }
}
