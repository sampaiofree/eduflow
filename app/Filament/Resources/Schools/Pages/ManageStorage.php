<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Pages\MyLicenses;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\SchoolContext;
use App\Services\SchoolStorage;
use App\Services\SchoolStorageSettings;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ManageStorage extends Page
{
    use InteractsWithRecord;

    private const array CREDENTIAL_FIELDS = ['access_key_id', 'secret_access_key'];

    protected static string $resource = SchoolResource::class;

    protected static ?string $title = 'Armazenamento';

    protected string $view = 'filament.resources.schools.pages.manage-storage';

    public ?array $data = [];

    #[Locked]
    public bool $returnToLicenses = false;

    #[Locked]
    public int $configurationVersion = 0;

    #[Locked]
    public ?string $lastVerified = null;

    #[Locked]
    public array $keysToReenter = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->returnToLicenses = request()->boolean('return_to_licensing') && app(SchoolContext::class)->current()?->id === $this->record->id;
        $this->loadConfiguration();
    }

    private function loadConfiguration(): void
    {
        Gate::authorize('manageSchoolAssets', $this->getRecord());
        $settings = app(SchoolStorage::class)->settings($this->getRecord()->getKey());
        $this->configurationVersion = $settings?->version ?? 0;
        $this->lastVerified = $settings?->verified_at?->format('d/m/Y H:i');
        $this->keysToReenter = [];
        $this->form->fill($settings?->only(['account_id', 'bucket', 'public_url']) ?? []);
    }

    public function form(Schema $schema): Schema
    {
        $keep = $this->configurationVersion ? 'Deixe em branco para manter o valor vigente se a conta e o bucket forem os mesmos.' : null;

        return $schema->statePath('data')->components([
            Section::make('Cloudflare R2')
                ->description('Informe o bucket da escola e um token R2 com permissão de leitura e escrita apenas nesse bucket. Use as chaves S3 do token.')
                ->schema([
                    TextInput::make('account_id')->label('Account ID')->required()->maxLength(32),
                    TextInput::make('bucket')->label('Bucket')->required()->maxLength(63),
                    TextInput::make('public_url')->label('Domínio público do R2')->url()->maxLength(255),
                    TextInput::make('access_key_id')->label('Access Key ID')->password()->autocomplete('off')->maxLength(128)
                        ->hint(fn (): string => $this->configurationVersion > 0 ? 'Chave salva' : 'Não preenchida')
                        ->hintIcon(fn (): Heroicon => $this->configurationVersion > 0 ? Heroicon::CheckCircle : Heroicon::OutlinedKey)
                        ->hintColor(fn (): string => $this->configurationVersion > 0 ? 'success' : 'gray')
                        ->helperText(fn (): ?string => $this->credentialHelp('access_key_id', $keep)),
                    TextInput::make('secret_access_key')->label('Secret Access Key')->password()->autocomplete('new-password')->maxLength(128)
                        ->hint(fn (): string => $this->configurationVersion > 0 ? 'Chave salva' : 'Não preenchida')
                        ->hintIcon(fn (): Heroicon => $this->configurationVersion > 0 ? Heroicon::CheckCircle : Heroicon::OutlinedKey)
                        ->hintColor(fn (): string => $this->configurationVersion > 0 ? 'success' : 'gray')
                        ->helperText(fn (): ?string => $this->credentialHelp('secret_access_key', $keep)),
                ]),
            Section::make('Atenção: alteração de armazenamento')
                ->description('Alterar estas configurações poderá tornar indisponíveis as apostilas e imagens já cadastradas. A migração dos arquivos e a manutenção do armazenamento são de responsabilidade da escola.')
                ->schema([Checkbox::make('confirmation')->label('Estou ciente e assumo a responsabilidade pela alteração.')])
                ->visible(fn (): bool => $this->configurationVersion > 0),
        ]);
    }

    public function testConnection(): void
    {
        $this->submit(false);
    }

    public function saveConfiguration(): void
    {
        $this->submit(true);
    }

    public function cancelConfiguration(): void
    {
        $this->resetValidation();
        $this->loadConfiguration();
    }

    private function credentialHelp(string $field, ?string $default): ?string
    {
        return in_array($field, $this->keysToReenter, true) ? 'Informe novamente a chave que você digitou.' : $default;
    }

    private function submit(bool $save): void
    {
        $school = $this->getRecord();
        Gate::authorize('manageSchoolAssets', $school);
        $this->resetValidation();
        $fieldsWithKeys = array_keys(array_filter(Arr::only($this->data ?? [], self::CREDENTIAL_FIELDS), fn (mixed $value): bool => filled($value)));
        $saved = false;

        try {
            $data = $this->form->getState();
            foreach (array_diff($this->keysToReenter, $fieldsWithKeys) as $field) {
                $this->addError('data.'.$field, 'Informe novamente a chave que você digitou.');
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }

            $configuration = Arr::only($data, ['account_id', 'bucket', 'public_url', ...self::CREDENTIAL_FIELDS]);
            $settings = app(SchoolStorageSettings::class);
            if ($save) {
                $settings->save($school, $configuration, $this->configurationVersion, ($data['confirmation'] ?? false) === true);
                $this->loadConfiguration();
                $saved = true;
                if ($this->returnToLicenses && MyLicenses::canAccess()) {
                    $this->redirect(MyLicenses::getUrl());
                }
            } else {
                $settings->test($school, $configuration, $this->configurationVersion);
            }

            Notification::make()->title($save ? 'Configurações salvas' : 'Conexão validada')->success()->send();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(str_starts_with($field, 'data.') ? $field : 'data.'.$field, $messages[0]);
            }
        } finally {
            if (! $saved) {
                $this->keysToReenter = array_values(array_unique([...$this->keysToReenter, ...$fieldsWithKeys]));
            }
            foreach (self::CREDENTIAL_FIELDS as $field) {
                $this->data[$field] = '';
            }
        }
    }
}
