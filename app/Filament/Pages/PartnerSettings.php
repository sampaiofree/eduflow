<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Enrollment;
use App\Models\LicensingOffer;
use App\Models\School;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\PartnerRegistration;
use App\Services\PartnerSchoolDeletion;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use App\Services\SchoolWallet;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class PartnerSettings extends Page
{
    use WithPagination;

    protected static ?string $title = 'Cadastro de escolas';

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::SETTINGS_NAVIGATION_GROUP;

    protected string $view = 'filament.pages.partner-settings';

    #[Locked]
    public string $section = 'settings';

    public array $options = [];

    public array $invite = [];

    public string $search = '';

    public string $reason = '';

    public ?int $quantity = null;

    public ?int $days = null;

    public ?int $offer = null;

    public ?string $restriction = null;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?int $balance = null;

    #[Locked]
    public string $command;

    /** @var array{id: int, name: string, slug: string, administrators: list<int>}|null */
    #[Locked]
    public ?array $deletion = null;

    #[Locked]
    public ?string $deletionCode = null;

    public static function shouldRegisterNavigation(): bool
    {
        return app(SchoolContext::class)->adminMode() === null && parent::shouldRegisterNavigation();
    }

    public static function canAccess(): bool
    {
        $school = app(SchoolContext::class)->current();

        return auth()->user()?->is_superadmin && $school?->status === 'active' && app(SchoolCapabilities::class)->isOfficial($school);
    }

    public function mount(): void
    {
        $section = request()->query('section', 'settings');
        abort_unless(in_array($section, ['settings', 'schools', 'invites', 'history', 'courses'], true), 404);
        $this->section = $section;
        $this->options = app(PartnerPlatform::class)->options();
        if (request()->filled('school') && $this->section !== 'settings') {
            $this->choose(request()->integer('school'));
        }
        abort_if(in_array($section, ['history', 'courses'], true) && ! $this->selected, 404);
    }

    public function getTitle(): string
    {
        return match ($this->section) {
            'schools' => 'Escolas parceiras',
            'invites' => 'Convites',
            'history' => 'Extrato de créditos',
            'courses' => 'Cursos importados',
            default => 'Cadastro e boas-vindas',
        };
    }

    public function configure(): void
    {
        try {
            app(PartnerPlatform::class)->configure($this->options);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => ['options.'.$field => $messages])
                ->all());
        }
        Notification::make()->title('Cadastro atualizado')->success()->send();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function choose(?int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetValidation();
        $this->reset('invite', 'quantity', 'reason', 'days', 'restriction', 'offer');
        if ($this->section === 'settings') {
            $this->section = 'schools';
        }
        $this->selected = $id;
        $this->balance = $id ? app(SchoolWallet::class)->balance($id) : null;
        $this->command = (string) Str::uuid();
    }

    public function enroll(): void
    {
        app(SchoolWallet::class)->enroll(School::findOrFail($this->selected));
        $this->choose($this->selected);
    }

    public function setIntegrationAccess(int $schoolId, bool $enabled): void
    {
        abort_unless(static::canAccess() && $this->section === 'schools', 403);
        $school = DB::transaction(function () use ($schoolId, $enabled): School {
            $school = School::lockForUpdate()->findOrFail($schoolId);
            Gate::authorize('grantIntegrationAccess', $school);
            $school->forceFill(['integrations_access' => $enabled])->save();

            return $school;
        });

        Log::info('Acesso às integrações atualizado', ['school_id' => $school->id, 'user_id' => auth()->id(), 'enabled' => $enabled]);
        Notification::make()->title($enabled ? 'Integrações liberadas' : 'Acesso às integrações revogado')->body($school->name)->success()->send();
    }

    public function deleteSchoolAction(): Action
    {
        return Action::make('deleteSchool')->label('Excluir escola')->color('danger')->icon('heroicon-o-trash')
            ->visible(fn (): bool => $this->section === 'schools' && static::canAccess())
            ->requiresConfirmation()->modalWidth('md')
            ->fillForm(function (array $arguments): array {
                $school = School::findOrFail((int) ($arguments['id'] ?? 0));
                $this->deletion = app(PartnerSchoolDeletion::class)->preview($school);
                $this->deletionCode = (string) random_int(100000, 999999);

                return ['code' => ''];
            })
            ->modalHeading(fn (): string => 'Excluir '.($this->deletion['name'] ?? 'escola').'?')
            ->modalDescription(function (): string {
                $count = count($this->deletion['administrators'] ?? []);
                $accounts = match ($count) {
                    0 => 'Nenhuma conta administrativa será apagada.',
                    1 => 'Também será apagada 1 conta administrativa exclusiva desta escola.',
                    default => "Também serão apagadas $count contas administrativas exclusivas desta escola.",
                };
                $slug = $this->deletion['slug'] ?? '';

                return "Esta ação é irreversível. Você vai apagar a escola /$slug, seus cursos, alunos, matrículas, certificados e créditos. $accounts Superadministradores e contas compartilhadas serão preservados.";
            })
            ->schema([
                TextInput::make('code')->label(fn (): string => "Digite o código {$this->deletionCode} para confirmar")
                    ->autocomplete('off')->inputMode('numeric')->required()->length(6)
                    ->rule(fn (): string => 'in:'.$this->deletionCode)
                    ->validationMessages(['in' => 'O código não confere. Digite o número exibido acima.']),
            ])
            ->modalSubmitActionLabel('Excluir definitivamente')->modalCancelActionLabel('Cancelar')
            ->action(function (array $data, array $arguments, Action $action): void {
                abort_unless(static::canAccess() && $this->section === 'schools' && $this->deletion
                    && $this->deletion['id'] === (int) ($arguments['id'] ?? 0)
                    && $this->deletionCode !== null && $data['code'] === $this->deletionCode, 403);
                try {
                    app(PartnerSchoolDeletion::class)->delete($this->deletion);
                } catch (ValidationException $exception) {
                    Notification::make()->title('Não foi possível excluir')->body($exception->validator->errors()->first())->danger()->send();
                    $action->halt();
                } catch (QueryException $exception) {
                    report($exception);
                    Notification::make()->title('Não foi possível excluir a escola')->body('Confira os vínculos existentes antes de tentar novamente.')->danger()->send();
                    $action->halt();
                }
                $this->reset('deletion', 'deletionCode', 'selected');
                Notification::make()->title('Escola excluída definitivamente')->success()->send();
                $this->redirect(static::getUrl(['section' => 'schools']));
            });
    }

    public function adjust(): void
    {
        app(SchoolWallet::class)->adjust($this->selected, $this->quantity ?? 0, $this->days, $this->command, $this->reason, $this->balance);
        $this->choose($this->selected);
        Notification::make()->title('Saldo atualizado')->success()->send();
    }

    public function reverse(int $lot): void
    {
        app(SchoolWallet::class)->reverse($this->selected, $lot, $this->reason, $this->balance);
        $this->choose($this->selected);
    }

    public function restrict(): void
    {
        app(PartnerCatalog::class)->restrict($this->selected, $this->offer ?? 0, $this->restriction ?: null, $this->reason);
        Notification::make()->title('Restrição atualizada')->success()->send();
    }

    public function sendInvite(): void
    {
        $this->validate(['invite.name' => 'required|string|max:255', 'invite.email' => 'required|email:rfc|max:255', 'invite.school_name' => ($this->selected ? 'nullable' : 'required').'|string|max:255']);
        app(PartnerRegistration::class)->start(['school_id' => $this->selected] + $this->invite, null, true);
        $this->reset('invite');
        Notification::make()->title('Convite enviado')->success()->send();
    }

    public function revoke(string $id): void
    {
        abort_unless(static::canAccess(), 403);
        DB::table('partner_registrations')->where('invitation', true)->whereNull('used_at')->where('id', $id)->update(['revoked_at' => now()]);
    }

    public function resend(string $id): void
    {
        app(PartnerRegistration::class)->resend($id);
        Notification::make()->title('Convite reenviado')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $official = app(SchoolContext::class)->requireCurrent();
        $schools = School::where('operating_mode', 'licensed')->where('status', 'active')->whereKeyNot($official->id);
        $school = $this->selected ? (clone $schools)->findOrFail($this->selected) : null;

        $data = compact('official', 'school');
        if ($this->section === 'settings') {
            $platform = app(PartnerPlatform::class);

            return $data + [
                'packages' => $platform->packages(),
                'open' => $platform->publicRegistrationAvailable(),
                'autoConfirm' => $platform->autoConfirmRegistration(),
            ];
        }

        if ($this->section === 'invites') {
            return $data + ['invites' => $school ? [] : DB::table('partner_registrations')->where('invitation', true)
                ->whereNull('used_at')->whereNull('revoked_at')->latest()->limit(15)->get(['id', 'email', 'school_name'])];
        }

        if (! $school) {
            abort_unless($this->section === 'schools', 404);

            return $data + ['schools' => $schools->where('name', 'like', '%'.$this->search.'%')->orderBy('name')->paginate(10)];
        }

        if ($this->section === 'history') {
            return $data + ['entries' => DB::table('school_credit_entries')->where('school_id', $school->id)
                ->latest('id')->paginate(20, ['created_at', 'kind', 'delta', 'details->bonus_credits as bonus_credits'])];
        }

        if ($this->section === 'courses') {
            return $data + ['courses' => $school->courses()->where('licensing_import_pending', false)
                ->whereHas('courseLicenses.schoolLicense', fn (Builder $query): Builder => $query->where('producer_school_id', $official->id)->where('licensee_school_id', $school->id))
                ->orderBy('title')->paginate(15, ['id', 'title', 'status'])];
        }

        return $data + [
            'lots' => DB::table('school_credit_lots')->where('school_id', $this->selected)->whereNull('reversed_at')->latest('id')->limit(20)->get(),
            'offers' => LicensingOffer::where('producer_school_id', $official->id)->pluck('headline', 'id'),
            'failures' => Enrollment::where('school_id', $this->selected)->where('delivery->email->status', 'failed')->count(),
            'bytes' => DB::table('partner_media')->where('school_id', $this->selected)->selectRaw('purpose, sum(bytes) as total')->groupBy('purpose')->pluck('total', 'purpose'),
        ];
    }
}
