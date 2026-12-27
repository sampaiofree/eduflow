<?php

namespace App\Filament\Pages;

use App\Jobs\ProcessLicensingOrder;
use App\Jobs\SendLicensingClaim;
use App\Models\LicensingOffer;
use App\Models\SchoolLicense;
use App\Services\CreditLedger;
use App\Services\LicenseActivation;
use App\Services\LicensingContext;
use App\Services\LicensingPaymentEvents;
use App\Services\LicensingSettings;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class Licensees extends Page
{
    use WithPagination;

    protected static ?string $title = 'Licenciados';

    protected static ?string $navigationLabel = 'Licenciados';

    protected string $view = 'filament.pages.licensees';

    public string $search = '';

    public string $state = '';

    public ?int $offerFilter = null;

    #[Locked]
    public ?int $selectedLicenseId = null;

    public static function shouldRegisterNavigation(): bool
    {
        return app(SchoolContext::class)->adminMode() === null && parent::shouldRegisterNavigation();
    }

    public static function canAccess(): bool
    {
        $school = app(SchoolContext::class)->current();

        return $school && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $school)
            && (app(SchoolCapabilities::class)->exclusive() || app(LicensingSettings::class)->producerEnabled($school));
    }

    #[Locked]
    public ?int $schoolId = null;

    public function mount(): void
    {
        $this->schoolId = app(SchoolContext::class)->requireCurrent()->id;
    }

    public function hydrate(): void
    {
        abort_unless($this->schoolId === app(SchoolContext::class)->current()?->id, 403, 'O contexto mudou. Recarregue a página.');
    }

    private function license(int $id): SchoolLicense
    {
        return app(LicensingContext::class)->sold()->with(['offer', 'licensee'])->findOrFail($id);
    }

    public function updatedSearch(): void
    {
        $this->resetPage('licenseesPage');
    }

    public function updatedState(): void
    {
        $this->resetPage('licenseesPage');
    }

    public function updatedOfferFilter(): void
    {
        $this->resetPage('licenseesPage');
    }

    protected function getViewData(): array
    {
        $school = app(LicensingContext::class)->creditProducer();
        $licenses = app(LicensingContext::class)->sold()->with(['offer', 'licensee'])->when($this->search !== '', fn ($query) => $query->whereHas('licensee', fn ($partner) => $partner->where('name', 'like', '%'.$this->search.'%')))->when($this->offerFilter !== null, fn ($query) => $query->where('offer_id', $this->offerFilter))->when(in_array($this->state, ['active', 'suspended'], true), fn ($query) => $query->where('state', $this->state))->addSelect([
            'unit_balance' => DB::table('license_credit_units')->selectRaw('COUNT(*)')->whereColumn('license_id', 'school_licenses.id')->where('state', 'available')->where(fn ($query) => $query->where('school_licenses.state', 'suspended')->orWhereNull('expires_at')->orWhere('expires_at', '>', now())),
            'debt_count' => DB::table('license_credit_debts')->selectRaw('COUNT(*)')->whereColumn('license_id', 'school_licenses.id')->where('resolution', 'open'),
            'uses_count' => DB::table('license_credit_uses')->selectRaw('COUNT(*)')->whereColumn('license_id', 'school_licenses.id'),
        ])->orderBy('id')->paginate(20, pageName: 'licenseesPage');
        $offers = LicensingOffer::where('producer_school_id', $school->id)->orderBy('headline')->pluck('headline', 'id');
        $detail = $this->selectedLicenseId ? $this->license($this->selectedLicenseId) : null;
        $entries = $detail ? DB::table('license_credit_entries')->where('license_id', $detail->id)->select(['id', 'kind', 'delta', 'occurred_at', 'lot_id'])->orderByDesc('id')->paginate(20, pageName: 'entriesPage') : null;
        $courses = $detail ? DB::table('course_licenses')->join('courses', 'courses.id', '=', 'course_licenses.course_id')->where('school_license_id', $detail->id)->select(['courses.id', 'courses.title'])->selectSub(DB::table('license_credit_uses')->join('enrollments', 'enrollments.id', '=', 'license_credit_uses.enrollment_id')->whereColumn('enrollments.course_id', 'courses.id')->where('license_id', $detail->id)->selectRaw('COUNT(*)'), 'consumption')->get() : collect();
        $audits = $detail ? DB::table('licensing_audits')->where('license_id', $detail->id)->where('scope_school_id', $school->id)->select(['action', 'reason', 'moment'])->orderByDesc('id')->limit(20)->get() : collect();
        $orders = DB::table('licensing_orders')->where('producer_school_id', $school->id)->whereNull('verified_at')->whereExists(fn ($query) => $query->selectRaw('1')->from('licensing_order_items')->whereColumn('order_id', 'licensing_orders.id')->where('state', 'approved'))->whereIn('claim_state', ['pending', 'invite_failed', 'invited'])->orderByDesc('id')->limit(20)->get()->map(function ($order): array {
            $buyer = app(LicenseActivation::class)->buyer($order);

            return ['id' => $order->id, 'name' => $buyer['name'] ?? 'Identificação pendente', 'email' => $buyer['email'] ?? null, 'state' => $order->claim_state];
        });
        $events = DB::table('licensing_events')->where('producer_school_id', $school->id)->where('state', 'pending')->select(['id', 'kind', 'reason', 'received_at'])->orderByDesc('id')->limit(20)->get();

        $lots = $detail ? DB::table('license_credit_lots')->where('license_id', $detail->id)->select(['id', 'initial_quantity', 'is_free', 'activated_at', 'initial_expires_at', 'reversed_at'])->orderByDesc('id')->paginate(10, pageName: 'producerLotsPage') : null;

        return compact('licenses', 'offers', 'detail', 'entries', 'courses', 'audits', 'orders', 'events', 'lots');
    }

    public function viewEntries(int $id): void
    {
        $this->selectedLicenseId = $this->license($id)->id;
        $this->resetPage('entriesPage');
    }

    public function suspendAction(): Action
    {
        return Action::make('suspend')->label('Suspender')->color('danger')->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(500)])->action(function (array $data, array $arguments): void {
            app(CreditLedger::class)->suspend($this->license((int) $arguments['id']), $data['reason']);
            Notification::make()->title('Licença suspensa')->success()->send();
        });
    }

    public function reactivateAction(): Action
    {
        return Action::make('reactivate')->label('Reativar')->requiresConfirmation()->action(function (array $arguments): void {
            $license = $this->license((int) $arguments['id']);
            app(CreditLedger::class)->reactivate($license);
            foreach (DB::table('licensing_order_items')->join('licensing_orders', 'licensing_orders.id', '=', 'licensing_order_items.order_id')->where('licensing_order_items.offer_id', $license->offer_id)->where('licensing_orders.target_school_id', $license->licensee_school_id)->where('licensing_order_items.state', 'approved')->distinct()->pluck('licensing_orders.id') as $id) {
                ProcessLicensingOrder::dispatch($id)->afterCommit();
            }
            Notification::make()->title('Licença reativada')->success()->send();
        });
    }

    public function resend(int $id): void
    {
        $school = app(LicensingContext::class)->creditProducer();
        abort_unless(DB::table('licensing_orders')->where('producer_school_id', $school->id)->whereNull('verified_at')->where('id', $id)->exists(), 404);
        if (RateLimiter::attempt('licensing-producer-resend:'.$id, 3, fn () => true, 900)) {
            SendLicensingClaim::dispatch($id, true);
        }
        Notification::make()->title('Reenvio solicitado')->success()->send();
    }

    public function retryEvent(int $id): void
    {
        app(LicensingPaymentEvents::class)->retry($id, app(LicensingContext::class)->creditProducer());
        Notification::make()->title('Evento reprocessado')->success()->send();
    }
}
