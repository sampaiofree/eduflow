<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Models\IssuedCertificate;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class IssuedCertificatesRelationManager extends RelationManager
{
    protected static string $relationship = 'issuedCertificates';

    protected static ?string $title = 'Certificados emitidos';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->where('school_id', app(SchoolContext::class)->current()?->id)->issued())
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('certificate_title_snapshot')->label('Certificado'),
                TextColumn::make('course_title_snapshot')->label('Curso'),
                TextColumn::make('issued_at')->label('Emissão')->dateTime('d/m/Y H:i', config('app.timezone')),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (): string => 'Emitido'),
            ])
            ->recordActions([
                Action::make('verify')->label('Verificação pública')
                    ->url(fn (IssuedCertificate $record): string => $record->verificationUrl(), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Nenhum certificado emitido');
    }
}
