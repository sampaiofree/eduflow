<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\SchoolLicense;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\LicensingSettings;
use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use App\Services\SchoolStorage;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class MyLicenses extends Page
{
    use WithPagination;

    protected static ?string $title = 'Minhas licenças';

    protected static ?string $navigationLabel = 'Minhas licenças';

    protected string $view = 'filament.pages.my-licenses';

    #[Locked]
    public ?int $selectedLicenseId = null;

    public function getSubheading(): ?string
    {
        return app(SchoolCapabilities::class)->exclusive() ? app(SchoolContext::class)->current()?->name : null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! app(SchoolContext::class)->current()?->partner_since && parent::shouldRegisterNavigation();
    }

    public static function canAccess(): bool
    {
        $school = app(SchoolContext::class)->current();

        return $school?->status === 'active' && ! $school->partner_since && (app(SchoolCapabilities::class)->exclusive()
            ? (app(SchoolCapabilities::class)->isLicensed($school) || SchoolLicense::where('licensee_school_id', $school->id)->exists())
            : (app(LicensingSettings::class)->enabled() && SchoolLicense::where('licensee_school_id', $school->id)->exists()));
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
        abort_unless(static::canAccess() && $this->schoolId === app(SchoolContext::class)->current()?->id, 403);

        return SchoolLicense::where('licensee_school_id', $this->schoolId)->with(['offer.sourceCourse', 'producer'])->findOrFail($id);
    }

    protected function getViewData(): array
    {
        $school = app(SchoolContext::class)->requireCurrent();
        abort_unless(static::canAccess(), 403);
        if ($school->partner_since) {
            $licenses = SchoolLicense::where('licensee_school_id', $school->id)->with('offer')->orderBy('id')->paginate(12);

            return compact('school', 'licenses');
        }
        $licenses = SchoolLicense::where('licensee_school_id', $school->id)->with(['offer', 'producer', 'courseLicenses.course'])->addSelect([
            'unit_balance' => DB::table('license_credit_units')->selectRaw('COUNT(*)')->whereColumn('license_id', 'school_licenses.id')->where('state', 'available')->where(fn ($query) => $query->where('school_licenses.state', 'suspended')->orWhereNull('expires_at')->orWhere('expires_at', '>', now())),
            'debt_count' => DB::table('license_credit_debts')->selectRaw('COUNT(*)')->whereColumn('license_id', 'school_licenses.id')->where('resolution', 'open'),
            'next_expiry' => DB::table('license_credit_units')->selectRaw('MIN(expires_at)')->whereColumn('license_id', 'school_licenses.id')->where('state', 'available')->where('expires_at', '>', now()),
        ])->orderBy('id')->paginate(12, pageName: 'licensesPage');
        $counts = DB::table('licensing_offers')->join('contents', 'contents.course_id', '=', 'licensing_offers.source_course_id')
            ->whereIn('licensing_offers.id', $licenses->pluck('offer_id'))->where('contents.status', 'published')
            ->where(fn ($query) => $query->where('licensing_offers.selection_mode', 'all')->orWhereExists(fn ($item) => $item->selectRaw('1')->from('licensing_items')->whereColumn('offer_id', 'licensing_offers.id')->whereColumn('content_id', 'contents.id')->where('included', true)->whereNull('withdrawn_at')))
            ->groupBy('licensing_offers.id', 'contents.type')->selectRaw('licensing_offers.id as offer_id, contents.type, COUNT(*) as quantity')->get()->groupBy('offer_id');
        $imports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->whereIn('school_license_id', $licenses->pluck('id'))->orderByDesc('id')->get()->groupBy('school_license_id');
        $detail = $this->selectedLicenseId ? $this->license($this->selectedLicenseId) : null;
        $entries = $detail ? DB::table('license_credit_entries')->where('license_id', $detail->id)->select(['id', 'kind', 'delta', 'occurred_at', 'lot_id', 'enrollment_id'])->orderByDesc('id')->paginate(20, pageName: 'entriesPage') : null;
        $lots = $detail ? DB::table('license_credit_lots')->where('license_id', $detail->id)->orderByDesc('id')->paginate(10, pageName: 'lotsPage') : null;

        $deadlines = $detail ? DB::table('license_credit_units')->where('license_id', $detail->id)->where('state', 'available')->selectRaw('lot_id, expires_at, frozen_seconds, COUNT(*) AS quantity')->groupBy('lot_id', 'expires_at', 'frozen_seconds')->orderBy('expires_at')->limit(100)->get() : collect();
        $storageReady = app(SchoolStorage::class)->settings($school->id) !== null;
        $deliveryReady = app(PartnerPlatform::class)->enrollmentDeliveryReady($school);

        $catalog = null;
        if (app(SchoolCapabilities::class)->exclusive() && app(SchoolCapabilities::class)->isLicensed($school)) {
            $offers = LicensingOffer::where('producer_school_id', app(SchoolCapabilities::class)->officialSchoolId())
                ->where('enabled', true)->with(['producer', 'sourceCourse'])->orderBy('id')->get()
                ->filter(fn (LicensingOffer $offer): bool => app(LicensingOfferWriter::class)->available($offer))->values();
            $page = $this->getPage('catalogPage');
            $catalog = new LengthAwarePaginator($offers->forPage($page, 12), $offers->count(), 12, $page, ['pageName' => 'catalogPage', 'path' => request()->url()]);
        }

        return compact('school', 'licenses', 'counts', 'imports', 'detail', 'entries', 'lots', 'deadlines', 'storageReady', 'deliveryReady', 'catalog');
    }

    public function createFull(int $licenseId): void
    {
        $license = $this->license($licenseId);
        app(LicenseImport::class)->prepare($license, 'full-'.$license->id);
        Notification::make()->title('Importação registrada')->success()->send();
    }

    public function fullImportAction(): Action
    {
        return Action::make('fullImport')->label('Criar curso completo')->schema([Hidden::make('command_id')->default(fn (): string => (string) Str::ulid())])
            ->requiresConfirmation()->modalDescription('Criar o curso não gasta créditos. Cada matrícula utiliza um crédito desta licença.')
            ->action(function (array $data, array $arguments): void {
                app(LicenseImport::class)->prepare($this->license((int) $arguments['id']), $data['command_id']);
                Notification::make()->title('Importação registrada')->success()->send();
            });
    }

    public function retryImport(int $importId): void
    {
        app(LicenseImport::class)->retry($importId);
        Notification::make()->title('Tentativa agendada')->success()->send();
    }

    public function viewEntries(int $licenseId): void
    {
        $this->selectedLicenseId = $this->license($licenseId)->id;
        $this->resetPage('entriesPage');
        $this->resetPage('lotsPage');
    }

    public function importAction(): Action
    {
        return Action::make('import')->label('Escolher conteúdos / criar outro curso')->color('gray')->schema(fn (array $arguments): array => [
            Hidden::make('command_id')->default(fn (): string => (string) Str::ulid()),
            Select::make('target_id')->label('Destino')->placeholder('Novo curso')->options(function () use ($arguments): array {
                $license = $this->license((int) $arguments['id']);

                return Course::where('school_id', $license->licensee_school_id)->where('licensing_import_pending', false)->whereNotIn('id', LicensingOffer::select('source_course_id'))->when(app(SchoolCapabilities::class)->exclusive(), fn ($query) => $query->whereHas('courseLicenses'))->where(fn ($query) => $query->whereNull('first_enrolled_at')->orWhereHas('courseLicenses', fn ($link) => $link->where('school_license_id', $license->id)))->orderBy('title')->pluck('title', 'id')->all();
            })->live(),
            Toggle::make('update')->label('Atualizar versões já copiadas')->default((bool) ($arguments['updates'] ?? false))->live(),
            Select::make('item_ids')->label('Aulas e apostilas')->multiple()->searchable()->required()->options(function () use ($arguments): array {
                $license = $this->license((int) $arguments['id']);
                $items = app(LicensingOfferWriter::class)->items($license->offer);
                $contents = Content::where('course_id', $license->offer->source_course_id)->whereIn('id', $items->pluck('content_id'))->get()->keyBy('id');

                return $items->mapWithKeys(fn ($item) => [$item->id => ($contents->get($item->content_id)?->type === 'video' ? 'Aula' : 'Apostila').' · '.$contents->get($item->content_id)?->title])->all();
            }),
            Checkbox::make('confirm')->label('Confirmo o vínculo permanente. Cada matrícula usa um crédito por origem do curso.')->accepted()->required()->helperText(function (Get $get) use ($arguments): string {
                $license = $this->license((int) $arguments['id']);
                $ids = DB::table('course_licenses')->where('licensee_school_id', $license->licensee_school_id)->where('course_id', $get('target_id'))->pluck('school_license_id')->push($license->id)->unique();

                if (app(SchoolContext::class)->current()?->partner_since) {
                    return 'Custo por matrícula: '.$ids->count().' crédito(s) do saldo da escola.';
                }

                return 'Custo por matrícula: '.SchoolLicense::where('licensee_school_id', $license->licensee_school_id)->whereIn('id', $ids)->with('offer')->get()->map(fn ($origin) => '1 crédito de '.$origin->offer->headline)->join(' + ').'.';
            }),
        ])->action(function (array $data, array $arguments): void {
            app(LicenseImport::class)->prepare($this->license((int) $arguments['id']), $data['command_id'], filled($data['target_id'] ?? null) ? (int) $data['target_id'] : null, array_map('intval', $data['item_ids']), (bool) $data['confirm'], (bool) $data['update']);
            Notification::make()->title('Importação registrada')->success()->send();
        });
    }

    public function courseUrl(int $courseId): string
    {
        return CourseResource::getUrl('edit', ['record' => $courseId]);
    }

    public function storageUrl(int $schoolId): string
    {
        return SchoolResource::getUrl('storage', ['record' => $schoolId, 'return_to_licensing' => 1]);
    }

    public function integrationsUrl(int $schoolId): string
    {
        return SchoolResource::getUrl('integrations', ['record' => $schoolId, 'return_to_licensing' => 1]);
    }
}
