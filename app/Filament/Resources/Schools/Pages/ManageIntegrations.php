<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Pages\MyLicenses;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\School;
use App\Services\ChaitMessage;
use App\Services\SchoolContext;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolIntegrationSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use SensitiveParameter;

class ManageIntegrations extends Page
{
    use InteractsWithRecord;

    protected static string $resource = SchoolResource::class;

    protected static ?string $title = 'Integrações';

    protected string $view = 'filament.resources.schools.pages.manage-integrations';

    public array $smtpData = [];

    public array $chaitData = [];

    #[Locked]
    public bool $hasSmtpPassword = false;

    #[Locked]
    public bool $hasChaitUrl = false;

    #[Locked]
    public bool $returnToLicenses = false;

    public static function canAccess(array $parameters = []): bool
    {
        $school = $parameters['record'] ?? null;

        return $school instanceof School && Gate::allows('update', $school)
            && app(SchoolContext::class)->current()?->id === $school->id;
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->returnToLicenses = request()->boolean('return_to_licensing');
        $school = $this->authorizedSchool();

        $this->fillSmtp($school);
        $this->fillChait($school);
    }

    public function smtpForm(Schema $schema): Schema
    {
        return $schema->statePath('smtpData')->columns(2)->components([
            Toggle::make('smtp_enabled')->label('Ativar e-mail')->columnSpanFull(),
            TextInput::make('smtp_host')->label('Servidor SMTP')->placeholder('smtp.exemplo.com')->maxLength(253),
            TextInput::make('smtp_port')->label('Porta')->integer()->minValue(1)->maxValue(65535),
            Select::make('smtp_encryption')->label('Segurança da conexão')->options(['starttls' => 'STARTTLS', 'tls' => 'TLS implícito']),
            TextInput::make('smtp_username')->label('Usuário SMTP')->maxLength(255),
            TextInput::make('mail_from_address')->label('E-mail do remetente')->email()->maxLength(255),
            TextInput::make('mail_from_name')->label('Nome do remetente')->maxLength(255),
        ]);
    }

    public function chaitForm(Schema $schema): Schema
    {
        return $schema->statePath('chaitData')->components([
            Toggle::make('chait_enabled')->label('Ativar webhook'),
        ]);
    }

    public function saveSmtp(#[SensitiveParameter] ?string $password = null): void
    {
        $school = $this->authorizedSchool();

        try {
            $saved = app(SchoolIntegrationSettings::class)->saveSmtp($school, $this->smtpForm->getState(), $password);
        } catch (ValidationException $exception) {
            $this->showFormErrors('smtpData', $exception);

            return;
        }

        $this->fillSmtp($saved);
        Notification::make()->title('Configurações de e-mail salvas')->success()->send();
    }

    public function saveChait(#[SensitiveParameter] ?string $url = null): void
    {
        $school = $this->authorizedSchool();

        try {
            $saved = app(SchoolIntegrationSettings::class)->saveChait($school, (bool) $this->chaitForm->getState()['chait_enabled'], $url);
        } catch (ValidationException $exception) {
            $this->showFormErrors('chaitData', $exception);

            return;
        }

        $this->fillChait($saved);
        Notification::make()->title('Configurações do Chait salvas')->success()->send();
        if ($this->returnToLicenses && MyLicenses::canAccess() && $saved->chait_enabled && $saved->chait_verified_at) {
            $this->redirect(MyLicenses::getUrl());
        }
    }

    protected function getViewData(): array
    {
        $school = $this->getRecord();
        $events = ChaitMessage::eventsFor($school);
        foreach ($events as $event => $definition) {
            $events[$event]['saved'] = $school->chait_messages[$event] ?? $definition['default'];
            $events[$event]['variables'] = ChaitMessage::variables(ChaitMessage::sample($school, $event));
        }

        return ['messageEvents' => $events];
    }

    public function saveChaitMessage(string $event, string $template): bool
    {
        $school = $this->authorizedSchool();
        $this->resetErrorBag('chaitMessage');

        try {
            $this->record = app(SchoolIntegrationSettings::class)->saveChaitMessage($school, $event, $template);
        } catch (ValidationException $exception) {
            $this->addError('chaitMessage', $exception->validator->errors()->first());

            return false;
        }

        Notification::make()->title('Mensagem do WhatsApp salva')->success()->send();

        return true;
    }

    public function testSmtpAction(): Action
    {
        return Action::make('testSmtp')
            ->label('Enviar e-mail de teste')
            ->color('gray')
            ->modalDescription('O envio usa as configurações salvas desta escola.')
            ->modalSubmitActionLabel('Enviar teste')
            ->schema([TextInput::make('recipient')->label('E-mail de destino')->email()->required()->maxLength(255)])
            ->action(function (array $data): void {
                $school = $this->authorizedSchool();

                try {
                    app(SchoolIntegrationConnections::class)->testSmtp($school, $data['recipient']);
                } catch (ValidationException $exception) {
                    $this->notifyTestFailure($exception);

                    return;
                }

                Notification::make()->title('E-mail de teste aceito pelo servidor SMTP')->success()->send();
                if ($this->returnToLicenses && MyLicenses::canAccess()) {
                    $this->redirect(MyLicenses::getUrl());
                }
            });
    }

    public function testChaitAction(): Action
    {
        return Action::make('testChait')
            ->label('Testar webhook')
            ->color('gray')
            ->action(function (): void {
                $school = $this->authorizedSchool();

                try {
                    app(SchoolIntegrationConnections::class)->testChait($school);
                } catch (ValidationException $exception) {
                    $this->notifyTestFailure($exception);

                    return;
                }

                Notification::make()->title('Evento de teste recebido pelo Chait')->success()->send();
                if ($this->returnToLicenses && MyLicenses::canAccess()) {
                    $this->redirect(MyLicenses::getUrl());
                }
            });
    }

    public function testWhatsAppAction(): Action
    {
        $options = array_map(fn (array $event): string => $event['label'], ChaitMessage::eventsFor($this->getRecord()));

        return Action::make('testWhatsApp')
            ->label('Enviar WhatsApp de teste')
            ->color('gray')
            ->modalDescription('Use um número autorizado. O Chait pode atualizar o contato. O teste envia o texto salvo para o evento com dados fictícios.')
            ->modalSubmitActionLabel('Enviar teste')
            ->fillForm(fn (array $arguments): array => ['event' => $arguments['event'] ?? 'student.enrollment_added'])
            ->schema([
                TextInput::make('recipient')->label('WhatsApp de destino')->type('tel')
                    ->placeholder('(11) 99999-1234')->required()->string()->maxLength(40)
                    ->helperText('Informe o DDD. Para outros países, inclua + e o código do país.'),
                Select::make('event')->label('Evento de teste')->options($options)
                    ->required()->in(array_keys($options))
                    ->helperText('Escolha um evento vinculado a um fluxo ativo no Chait.'),
            ])
            ->action(function (array $data): void {
                $school = $this->authorizedSchool();

                try {
                    app(SchoolIntegrationConnections::class)->testWhatsApp($school, $data['recipient'], $data['event']);
                } catch (ValidationException $exception) {
                    $this->notifyTestFailure($exception);

                    return;
                }

                Notification::make()->title('Teste recebido pelo Chait')
                    ->body('Confira a entrega no WhatsApp de destino.')->success()->send();
                if ($this->returnToLicenses && MyLicenses::canAccess()) {
                    $this->redirect(MyLicenses::getUrl());
                }
            });
    }

    public function chaitReferenceAction(): Action
    {
        return Action::make('chaitReference')
            ->label('Referência do webhook')
            ->color('gray')
            ->modalHeading('Referência do webhook Chait')
            ->modalWidth('5xl')
            ->modalContent(function (): View {
                $school = $this->authorizedSchool();

                $samples = [];
                foreach (array_keys(ChaitMessage::EVENTS) as $event) {
                    $payload = ChaitMessage::sample($school, $event);
                    $samples[$event] = $payload + ['mensagem' => ChaitMessage::forEvent($payload, $school->chait_messages ?? [])];
                }

                $testPayload = ChaitMessage::TEST_PAYLOAD;

                return view('filament.resources.schools.pages.chait-webhook-reference', [
                    'samples' => $samples,
                    'testPayload' => $testPayload + ['mensagem' => ChaitMessage::forEvent($testPayload, $school->chait_messages ?? [])],
                ]);
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fechar');
    }

    public function rotateEnrollmentTokenAction(): Action
    {
        return Action::make('rotateEnrollmentToken')
            ->label(fn (): string => $this->getRecord()->enrollment_api_token_hash ? 'Rotacionar token' : 'Gerar token')
            ->requiresConfirmation()
            ->modalDescription('Ao gerar outro token, o anterior perde acesso imediatamente.')
            ->action(function (): void {
                $school = $this->authorizedSchool();
                $token = 'ef_'.bin2hex(random_bytes(32));
                $school->forceFill(['enrollment_api_token_hash' => hash('sha256', $token)])->save();
                Log::info('Token da API de matrícula gerado', ['school_id' => $school->id, 'user_id' => auth()->id()]);
                $this->dispatch('enrollment-token-generated', token: $token);
            });
    }

    public function revokeEnrollmentTokenAction(): Action
    {
        return Action::make('revokeEnrollmentToken')->label('Revogar token')->color('danger')
            ->visible(fn (): bool => filled($this->getRecord()->enrollment_api_token_hash))
            ->requiresConfirmation()
            ->action(function (): void {
                $school = $this->authorizedSchool();
                $school->forceFill(['enrollment_api_token_hash' => null])->save();
                Log::info('Token da API de matrícula revogado', ['school_id' => $school->id, 'user_id' => auth()->id()]);
                $this->dispatch('enrollment-token-cleared');
                Notification::make()->title('Token revogado')->success()->send();
            });
    }

    private function authorizedSchool(): School
    {
        $school = $this->getRecord();
        abort_unless(static::canAccess(['record' => $school]), 403);

        return $school->refresh();
    }

    private function fillSmtp(School $school): void
    {
        $this->hasSmtpPassword = $school->getRawOriginal('smtp_password') !== null;
        $this->smtpForm->fill($school->only(SchoolIntegrationSettings::SMTP_FIELDS));
    }

    private function fillChait(School $school): void
    {
        $this->hasChaitUrl = $school->getRawOriginal('chait_webhook_url') !== null;
        $this->chaitForm->fill($school->only(['chait_enabled']));
    }

    private function showFormErrors(string $statePath, ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $key = str_starts_with($field, $statePath.'.') ? $field : $statePath.'.'.$field;
            $this->addError($key, $messages[0]);
        }
    }

    private function notifyTestFailure(ValidationException $exception): void
    {
        Notification::make()->title('Teste não concluído')->body($exception->validator->errors()->first())->danger()->send();
    }
}
