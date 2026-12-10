<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Models\Enrollment;
use App\Services\EnrollmentWriter;
use App\Services\SchoolContext;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Matrículas';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $service = app(EnrollmentWriter::class);
        $deliveryLabels = ['pending' => 'Pendente', 'sending' => 'Em envio', 'accepted' => 'Aceito', 'failed' => 'Falhou', 'skipped' => 'Não enviado'];

        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->where('enrollments.school_id', app(SchoolContext::class)->current()?->id)->with('lead'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('course.title')->label('Curso'),
                TextColumn::make('plan.name')->label('Plano'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Ativa' : 'Revogada'),
                TextColumn::make('source')->label('Origem')->formatStateUsing(fn (string $state): string => $state === 'manual' ? 'Manual' : $state),
                TextColumn::make('created_at')->label('Matrícula')->dateTime('d/m/Y H:i'),
                TextColumn::make('delivery.email.status')->label('E-mail')->placeholder('—')->formatStateUsing(fn (string $state): string => $deliveryLabels[$state] ?? $state),
                TextColumn::make('delivery.chait.status')->label('Chait')->placeholder('—')->formatStateUsing(fn (string $state): string => $deliveryLabels[$state] ?? $state),
            ])->recordActions([
                $this->operation('revoke', 'Revogar acesso', fn (Enrollment $record): bool => $record->status === 'active',
                    fn (Enrollment $record) => $service->changeStatus(auth()->user(), $record, false)),
                $this->operation('reactivate', 'Reativar matrícula', fn (Enrollment $record): bool => $record->status === 'revoked' && $record->source === 'manual',
                    fn (Enrollment $record) => $service->changeStatus(auth()->user(), $record, true)),
                $this->operation('resend', 'Reenviar confirmação', fn (Enrollment $record): bool => $record->status === 'active' && ! $record->lead->must_change_password,
                    fn (Enrollment $record) => $service->resend(auth()->user(), $record, false)),
                $this->operation('reissue', 'Reemitir acesso', fn (Enrollment $record): bool => $record->status === 'active' && $record->lead->must_change_password,
                    fn (Enrollment $record) => $service->resend(auth()->user(), $record, true)),
            ]);
    }

    private function operation(string $name, string $label, Closure $visible, Closure $run): Action
    {
        return Action::make($name)->label($label)->requiresConfirmation()
            ->visible(fn (Enrollment $record): bool => app(SchoolContext::class)->current()?->status === 'active' && $visible($record))
            ->action(function (Enrollment $record, Action $action) use ($run): void {
                try {
                    $run($record);
                } catch (ValidationException $exception) {
                    Notification::make()->title('Confira a matrícula')->body($exception->validator->errors()->first())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title('Matrícula atualizada')->success()->send();
            });
    }
}
