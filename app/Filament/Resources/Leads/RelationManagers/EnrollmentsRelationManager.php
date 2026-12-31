<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Models\Enrollment;
use App\Models\SchoolLicense;
use App\Services\CreditLedger;
use App\Services\EnrollmentWriter;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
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
        $deliveryLabels = ['pending' => 'Pendente', 'sending' => 'Em envio', 'accepted' => 'Aceito', 'attention' => 'Requer atenção', 'failed' => 'Falhou', 'skipped' => 'Não enviado'];

        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->where('enrollments.school_id', app(SchoolContext::class)->current()?->id)->with('lead'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('course.title')->label('Curso'),
                TextColumn::make('plan.name')->label('Plano'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                    'active' => 'Ativa', 'cancelled' => 'Cancelada', default => 'Revogada'
                }),
                TextColumn::make('source')->label('Origem')->formatStateUsing(fn (string $state): string => $state === 'manual' ? 'Manual' : $state),
                TextColumn::make('created_at')->label('Matrícula')->dateTime('d/m/Y H:i'),
                TextColumn::make('delivery.email.status')->label('E-mail')->placeholder('—')->formatStateUsing(fn (string $state): string => $deliveryLabels[$state] ?? $state),
                TextColumn::make('delivery.chait.status')->label('Chait')->placeholder('—')->formatStateUsing(fn (string $state): string => $deliveryLabels[$state] ?? $state),
                TextColumn::make('delivery.chait.updated_at')->label('Última tentativa Chait')->dateTime('d/m/Y H:i')->placeholder('—')->toggleable(),
                TextColumn::make('delivery.chait.reason')->label('Diagnóstico Chait')->formatStateUsing(fn (string $state): string => match ($state) {
                    'flow_started' => 'Fluxo iniciado; entrega da mensagem não confirmada',
                    'ignored' => 'Evento ignorado pelo Chait',
                    'flow_not_confirmed' => 'Evento processado sem confirmação de início do fluxo',
                    'flow_unavailable' => 'Fluxo indisponível',
                    'connection_unavailable', 'conversation_unavailable' => 'Canal de conversa indisponível',
                    'human', 'paused', 'blocked' => 'Fluxo bloqueado por regra do Chait',
                    'expired', 'retry_exceeds_expiry', 'access_unavailable' => 'Acesso indisponível ou expirado; reemita se necessário',
                    'confirmation_unknown' => 'Envio interrompido; confirme no Chait antes de reenviar',
                    default => 'Confirmação não recebida; confira a integração',
                })->placeholder('—')->toggleable(),
                TextColumn::make('delivery.chait.id')->label('Evento Chait')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('delivery.chait.receipt_id')->label('Recibo Chait')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])->recordActions([
                Action::make('delete')->label('Excluir matrícula')->color('danger')->icon('heroicon-o-trash')
                    ->requiresConfirmation()->modalHeading('Excluir matrícula definitivamente?')
                    ->modalDescription('Esta ação não pode ser desfeita. A matrícula, seus certificados e os registros de compra vinculados serão excluídos em cascata. O acesso concedido por esta matrícula será removido. O cadastro do aluno e as demais matrículas serão mantidos.')
                    ->modalSubmitActionLabel('Excluir definitivamente')
                    ->visible(fn (Enrollment $record): bool => app(SchoolContext::class)->current()?->status === 'active' && ! $record->course->isLicensed())
                    ->action(function (Enrollment $record) use ($service): void {
                        $service->delete(auth()->user(), $record);
                        Notification::make()->title('Matrícula excluída')->success()->send();
                    }),
                Action::make('cancel')->label('Cancelar matrícula')->color('danger')->requiresConfirmation()
                    ->visible(fn (Enrollment $record): bool => $record->course->isLicensed() && $record->status !== 'cancelled' && app(SchoolContext::class)->current()?->status === 'active')
                    ->modalDescription(fn (Enrollment $record): string => collect(app(CreditLedger::class)->recoveryPreview($record))->map(fn ($row) => SchoolLicense::findOrFail($row['license_id'])->offer->headline.': '.$row['reason'])->join(' · '))
                    ->fillForm(fn (Enrollment $record): array => ['preview_hash' => hash('sha256', json_encode(app(CreditLedger::class)->recoveryPreview($record), JSON_THROW_ON_ERROR))])->schema([Hidden::make('preview_hash')->required(), Textarea::make('reason')->label('Motivo')->required()->maxLength(500)])
                    ->action(function (Enrollment $record, array $data) use ($service): void {
                        $service->cancel(auth()->user(), $record, $data['reason'], $data['preview_hash']);
                        Notification::make()->title('Matrícula cancelada')->success()->send();
                    }),
                $this->operation('revoke', 'Revogar acesso', fn (Enrollment $record): bool => $record->status === 'active',
                    fn (Enrollment $record) => $service->changeStatus(auth()->user(), $record, false))->label(fn (Enrollment $record): string => $record->course->isLicensed() ? 'Suspender acesso' : 'Revogar acesso'),
                $this->operation('reactivate', 'Reativar matrícula', fn (Enrollment $record): bool => $record->status === 'revoked' && $record->source === 'manual',
                    fn (Enrollment $record) => $service->changeStatus(auth()->user(), $record, true)),
                $this->operation('resend', 'Reenviar acesso', fn (Enrollment $record): bool => $record->status === 'active' && ! $record->lead->must_change_password,
                    fn (Enrollment $record, array $data) => $service->resendAccess(auth()->user(), $record,
                        $data['channels'], (bool) ($data['generate_new_password'] ?? false))),
                $this->operation('reissue', 'Reenviar acesso', fn (Enrollment $record): bool => $record->status === 'active' && $record->lead->must_change_password,
                    fn (Enrollment $record, array $data) => $service->resendAccess(auth()->user(), $record,
                        $data['channels'], (bool) ($data['generate_new_password'] ?? false))),
            ]);
    }

    private function operation(string $name, string $label, Closure $visible, Closure $run): Action
    {
        return Action::make($name)->label($label)->requiresConfirmation()
            ->modalDescription(in_array($name, ['resend', 'reissue'], true)
                ? 'A senha atual será mantida, a menos que você escolha gerar uma nova.'
                : null)
            ->schema(in_array($name, ['resend', 'reissue'], true) ? [
                Checkbox::make('generate_new_password')->label('Gerar nova senha temporária')->default(false)
                    ->helperText('Ao marcar, a senha atual deixará de funcionar e o aluno precisará criar uma senha pessoal.'),
                CheckboxList::make('channels')->label('Enviar por')->required()->minItems(1)
                    ->options(['email' => 'E-mail', 'chait' => 'WhatsApp via Chait'])
                    ->default(fn (Enrollment $record): array => EnrollmentWriter::availableChannels(app(SchoolContext::class)->requireCurrent(), $record->lead))
                    ->disableOptionWhen(fn (string $value, Enrollment $record): bool => ! in_array($value,
                        EnrollmentWriter::availableChannels(app(SchoolContext::class)->requireCurrent(), $record->lead), true)),
            ] : [])
            ->visible(fn (Enrollment $record): bool => app(SchoolContext::class)->current()?->status === 'active' && $visible($record)
                && (! in_array($name, ['resend', 'reissue'], true) || ! app(PartnerPlatform::class)->usesSupport(app(SchoolContext::class)->requireCurrent())))
            ->action(function (Enrollment $record, array $data, Action $action) use ($run): void {
                try {
                    $run($record, $data);
                } catch (ValidationException $exception) {
                    Notification::make()->title('Confira a matrícula')->body($exception->validator->errors()->first())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title('Matrícula atualizada')->success()->send();
            });
    }
}
