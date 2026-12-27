<?php

namespace App\Filament\Resources\IssuedCertificates;

use App\Filament\Resources\IssuedCertificates\Pages\ListIssuedCertificates;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\IssuedCertificate;
use App\Services\IssuedCertificateStatus;
use App\Services\SchoolContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class IssuedCertificateResource extends Resource
{
    protected static ?string $model = IssuedCertificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $navigationLabel = 'Certificados emitidos';

    protected static ?string $modelLabel = 'certificado emitido';

    protected static ?string $pluralModelLabel = 'Certificados emitidos';

    public static function getNavigationGroup(): ?string
    {
        return SchoolResource::partnerSchoolNavigationGroup();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('issued_certificates.school_id', app(SchoolContext::class)->current()?->id ?? 0)
            ->finalized()->with('lead');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('issued_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('student_name')->label('Nome no certificado')->searchable()->wrap(),
                TextColumn::make('lead.name')->label('Aluno')->searchable()->wrap(),
                TextColumn::make('lead.whatsapp_normalized')->label('WhatsApp')->searchable(query: fn (Builder $query, string $search): Builder => $query
                    ->whereHas('lead', fn (Builder $leads): Builder => $leads->where('whatsapp_normalized', 'like', '%'.(preg_replace('/\D/', '', $search) ?: 'sem-numero').'%'))),
                TextColumn::make('lead.email')->label('E-mail')->searchable()->placeholder('—'),
                TextColumn::make('certificate_title_snapshot')->label('Certificado')->wrap(),
                TextColumn::make('course_title_snapshot')->label('Curso')->wrap(),
                TextColumn::make('issued_at')->label('Emissão')->dateTime('d/m/Y H:i', config('app.timezone')),
                self::statusColumn(),
            ])->filters([
                SelectFilter::make('course_id')->label('Curso')->options(fn (): array => app(SchoolContext::class)->current()?->courses()->orderBy('title')->pluck('title', 'id')->all() ?? []),
                SelectFilter::make('status')->label('Status')->options(['issued' => 'Ativo', 'disabled' => 'Desativado']),
            ])->recordActions([
                Action::make('lead')->label('Abrir aluno')->url(fn (IssuedCertificate $record): string => LeadResource::getUrl('view', ['record' => $record->lead_id])),
                ...self::certificateActions(),
                DeleteAction::make()
                    ->label('Excluir')
                    ->requiresConfirmation()
                    ->modalHeading('Excluir certificado emitido')
                    ->modalDescription('O certificado será excluído permanentemente do histórico do aluno. A verificação pública, as imagens e os downloads deixarão de funcionar. O aluno poderá emitir um novo certificado se ainda atender aos requisitos. Esta ação não pode ser desfeita.')
                    ->modalSubmitActionLabel('Excluir certificado'),
            ])->emptyStateHeading('Nenhum certificado emitido');
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')->label('Status')->badge()
            ->formatStateUsing(fn (IssuedCertificate $record): string => $record->statusLabel())
            ->color(fn (string $state): string => $state === 'issued' ? 'success' : 'gray');
    }

    /** @return array<Action> */
    public static function certificateActions(): array
    {
        $actions = [Action::make('verify')->label('Verificação pública')
            ->url(fn (IssuedCertificate $record): string => $record->verificationUrl(), shouldOpenInNewTab: true)];
        foreach (['disable' => false, 'activate' => true] as $name => $active) {
            $actions[] = Action::make($name)->label($active ? 'Ativar' : 'Desativar')
                ->color($active ? 'success' : 'danger')->requiresConfirmation()
                ->modalHeading($active ? 'Ativar certificado' : 'Desativar certificado')
                ->modalDescription($active ? 'O mesmo certificado voltará a ficar disponível para o aluno e na verificação pública.' : 'A consulta pública, as imagens e os downloads ficarão indisponíveis até a reativação.')
                ->visible(fn (IssuedCertificate $record): bool => $record->status === ($active ? 'disabled' : 'issued') && Gate::allows('update', $record))
                ->action(function (IssuedCertificate $record) use ($active): void {
                    app(IssuedCertificateStatus::class)->setActive(auth()->user(), $record, $active);
                    Notification::make()->title($active ? 'Certificado ativado' : 'Certificado desativado')->success()->send();
                });
        }

        return $actions;
    }

    public static function getPages(): array
    {
        return ['index' => ListIssuedCertificates::route('/')];
    }
}
