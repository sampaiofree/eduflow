<?php

namespace App\Filament\Pages\Auth;

use App\Services\ProfileVerification;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditProfile extends BaseEditProfile
{
    private const array LABELS = [
        'email' => 'Novo e-mail',
        'whatsapp' => 'Novo WhatsApp',
        'currentEmail' => 'E-mail atual',
        'currentWhatsapp' => 'WhatsApp atual',
    ];

    /** @var array<string, string> */
    #[Locked]
    public array $destinations = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->getUser();

        return $user->is_superadmin ? $data : $user->only(['name', 'email', 'whatsapp']);
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        if ($this->getUser()->is_superadmin) {
            return parent::form($schema);
        }

        $codes = [];
        foreach (self::LABELS as $field => $label) {
            $codes[] = TextInput::make($field.'Code')->label(fn (): string => $label.' · '.($this->destinations[$field] ?? ''))
                ->visible(fn (): bool => isset($this->destinations[$field]))
                ->inputMode('numeric')->autocomplete('one-time-code')->placeholder('Código de 6 dígitos')
                ->required()->regex('/^[0-9]{6}$/')->maxLength(6);
        }

        return $schema->components([
            Group::make([
                $this->getNameFormComponent(),
                TextInput::make('email')->label('E-mail de acesso')->email()->required()->maxLength(255)->trim()->unique(ignoreRecord: true),
                TextInput::make('whatsapp')->label('WhatsApp pessoal')->tel()->string()->maxLength(40)
                    ->placeholder('(11) 99999-1234')->helperText('Inclua o DDD. Para outros países, use + e o código do país.'),
                Text::make(fn (): string => 'Ao trocar um contato, você receberá um código no novo endereço ou número. '
                    .($this->getUser()->whatsapp ? 'Para trocar a senha, confirme o e-mail e o WhatsApp atuais.' : 'Para trocar a senha, primeiro cadastre e confirme seu WhatsApp.')),
                TextInput::make('password')->label('Nova senha')->password()->autocomplete('new-password')
                    ->rule(Password::min(12)->letters()->numbers())->maxLength(255)->same('passwordConfirmation')
                    ->helperText('Deixe em branco para manter a senha. Use pelo menos 12 caracteres, com letras e números.'),
                TextInput::make('passwordConfirmation')->label('Repita a nova senha')->password()->autocomplete('new-password')
                    ->requiredWith('password')->dehydrated(false),
                TextInput::make('currentPassword')->label('Senha atual')->password()->autocomplete('current-password')
                    ->required()->currentPassword(guard: Filament::getAuthGuard())->dehydrated(false),
            ])->visible(fn (): bool => ! $this->destinations),
            Group::make([
                Text::make(fn (): string => count($this->destinations) === 1
                    ? 'Digite o código enviado ao contato abaixo em até 10 minutos para salvar as alterações.'
                    : 'Digite o código enviado a cada contato abaixo. Os códigos valem por 10 minutos. Suas alterações só serão salvas após a confirmação.'),
                ...$codes,
            ])->visible(fn (): bool => (bool) $this->destinations),
        ]);
    }

    protected function getFormActions(): array
    {
        if ($this->getUser()->is_superadmin) {
            return parent::getFormActions();
        }

        return [
            $this->getSaveFormAction()->label(fn (): string => $this->destinations ? 'Confirmar e salvar' : 'Solicitar confirmação'),
            Action::make('resendCodes')->label(fn (): string => count($this->destinations) === 1 ? 'Reenviar código' : 'Reenviar códigos')->color('gray')->databaseTransaction(false)
                ->visible(fn (): bool => (bool) $this->destinations)
                ->action(function (): void {
                    try {
                        $this->verification()->resend($this->getUser());
                    } catch (ValidationException $exception) {
                        $this->failure($exception);

                        return;
                    }
                    $this->resetValidation();
                    $this->form->fill([]);
                    Notification::make()->title(count($this->destinations) === 1 ? 'Código reenviado' : 'Códigos reenviados')->success()->send();
                }),
            Action::make('editAgain')->label('Voltar ao perfil')->color('gray')
                ->visible(fn (): bool => (bool) $this->destinations)
                ->action(function (): void {
                    $this->verification()->cancel($this->getUser());
                    $this->resetProfile();
                }),
            $this->getCancelFormAction()->visible(fn (): bool => ! $this->destinations),
        ];
    }

    #[Exposed]
    public function save(): void
    {
        $user = $this->getUser();
        if ($user->is_superadmin) {
            parent::save();

            return;
        }

        $verification = $this->verification();
        if (! $this->destinations) {
            $key = 'profile-password:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                Notification::make()->title('Aguarde um minuto e tente novamente.')->danger()->send();

                return;
            }
            RateLimiter::hit($key);
            $data = $this->form->getState();
            RateLimiter::clear($key);
            try {
                $this->destinations = $verification->request($user, $data);
            } catch (ValidationException $exception) {
                $this->failure($exception);

                return;
            }
            $this->form->fill([]);

            return;
        }

        $data = $this->form->getState();
        $codes = [];
        foreach ($this->destinations as $field => $destination) {
            $codes[$field] = $data[$field.'Code'];
        }
        try {
            $verification->confirm($user, $codes);
        } catch (ValidationException $exception) {
            $this->failure($exception);

            return;
        }

        session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());
        $this->resetProfile();
        $this->getSavedNotification()?->send();
    }

    private function verification(): ProfileVerification
    {
        return app(ProfileVerification::class, ['formId' => $this->getId()]);
    }

    private function resetProfile(): void
    {
        $this->destinations = [];
        $this->resetValidation();
        $this->fillForm();
    }

    private function failure(ValidationException $exception): void
    {
        if (! isset($exception->errors()['verification'])) {
            throw $exception;
        }
        Notification::make()->title($exception->getMessage())->danger()->send();
    }
}
