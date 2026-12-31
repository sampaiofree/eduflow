<?php

namespace App\Filament\Concerns;

use App\Models\School;
use App\Services\SupportWhatsappVerification;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

trait VerifiesSupportWhatsapp
{
    abstract protected function supportSchool(): School;

    public function supportWhatsappAction(): Action
    {
        return Action::make('supportWhatsapp')
            ->label(function (): string {
                $school = $this->supportSchool();

                return $school->supportWhatsapp() ? 'Editar WhatsApp' : ($school->whatsapp ? 'Confirmar WhatsApp' : 'Cadastrar WhatsApp');
            })
            ->icon('heroicon-o-chat-bubble-left-right')->color('gray')
            ->modalHeading('WhatsApp de suporte')->modalWidth('md')->modalSubmitActionLabel('Enviar código')
            ->modalDescription('Enviaremos um código para este WhatsApp. O número só ficará público após a confirmação. Seu WhatsApp pessoal permanece separado.')
            ->fillForm(fn (): array => ['whatsapp' => $this->supportSchool()->whatsapp ? '+'.$this->supportSchool()->whatsapp : null])
            ->schema([
                TextInput::make('whatsapp')->label('WhatsApp da escola')->tel()->required()->string()->maxLength(40)
                    ->placeholder('(11) 99999-1234')->helperText('Informe o DDD. Para outros países, inclua + e o código do país.'),
            ])
            ->action(function (array $data, SupportWhatsappVerification $verification): void {
                try {
                    $phone = $verification->send($this->supportSchool(), $data['whatsapp']);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([$this->getMountedActionSchema()->getStatePath().'.whatsapp' => $exception->getMessage()]);
                }
                $this->replaceMountedAction('confirmSupportWhatsapp', ['phone' => $phone]);
            });
    }

    public function confirmSupportWhatsappAction(): Action
    {
        return Action::make('confirmSupportWhatsapp')
            ->modalHeading('Confirmar WhatsApp de suporte')->modalWidth('md')
            ->modalDescription(fn (array $arguments): string => 'Enviamos um código de 6 dígitos para +'.($arguments['phone'] ?? '').'. Ele vale por 10 minutos. Se precisar corrigir o número, cancele e comece de novo.')
            ->modalSubmitActionLabel('Confirmar número')
            ->schema([
                TextInput::make('code')->label('Código de confirmação')->inputMode('numeric')
                    ->autocomplete('one-time-code')->maxLength(6)->placeholder('000000'),
            ])
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('resend', ['resend' => true])->label('Reenviar código')->color('gray'),
            ])
            ->action(function (Action $action, array $arguments, array $data, SupportWhatsappVerification $verification): void {
                $school = $this->supportSchool();
                $phone = (string) ($arguments['phone'] ?? '');
                try {
                    if ($arguments['resend'] ?? false) {
                        $verification->send($school, '+'.$phone);
                        $this->getMountedActionSchema()->fill(['code' => null]);
                        Notification::make()->title('Novo código enviado por WhatsApp')->success()->send();
                        $action->halt();
                    }
                    $code = (string) ($data['code'] ?? '');
                    if (! preg_match('/\A[0-9]{6}\z/', $code)) {
                        throw ValidationException::withMessages(['code' => 'Informe os 6 dígitos do código recebido pelo WhatsApp.']);
                    }
                    $verification->confirm($school, $phone, $code);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([$this->getMountedActionSchema()->getStatePath().'.code' => $exception->getMessage()]);
                }

                $this->afterSupportWhatsappConfirmed();
                Notification::make()->title('WhatsApp de suporte confirmado')->success()->send();
            });
    }

    protected function afterSupportWhatsappConfirmed(): void {}
}
