<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use App\Services\StudentRecovery;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Text;
use Illuminate\Validation\ValidationException;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LeadResource::enrollAction(),
            Action::make('supportCode')->label('Gerar código de acesso')->icon('heroicon-o-key')
                ->visible(function (): bool {
                    $school = app(SchoolContext::class)->requireCurrent();

                    return $school->supportWhatsapp() && app(PartnerPlatform::class)->usesSupport($school)
                        && $this->getRecord()->enrollments()->where('school_id', $school->id)->where('status', 'active')->exists();
                })
                ->requiresConfirmation()->modalHeading('Confirmou a identidade do aluno?')
                ->modalDescription(fn (): string => 'Confira a matrícula e a identidade de '.$this->getRecord()->name.'. Compartilhe o código apenas com o WhatsApp cadastrado +'.$this->getRecord()->whatsapp_normalized.'. Ele permite criar ou trocar a senha.')
                ->modalSubmitActionLabel('Confirmar e gerar código')
                ->action(function (StudentRecovery $recovery): void {
                    try {
                        $code = $recovery->forSupport($this->getRecord());
                    } catch (ValidationException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();

                        return;
                    }
                    $this->replaceMountedAction('supportMessage', ['code' => $code]);
                }),
        ];
    }

    public function supportMessageAction(): Action
    {
        return Action::make('supportMessage')->modalHeading('Mensagem para o aluno')
            ->modalDescription(fn (): string => 'Toque no texto para copiar e envie somente ao número +'.$this->getRecord()->whatsapp_normalized.'.')
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->schema(function (array $arguments): array {
                $school = app(SchoolContext::class)->requireCurrent();
                $url = route('student.reset', $school->slug);
                $code = $arguments['code'] ?? '';

                return [Text::make("Seu código de acesso à escola {$school->name} é {$code}. Ele vale por 10 minutos. Abra {$url} e informe o e-mail ou WhatsApp da matrícula e o código para criar sua senha. Não compartilhe este código.")
                    ->copyable()->copyMessage('Mensagem copiada')];
            });
    }
}
