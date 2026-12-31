<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Models\Course;
use App\Services\KavooEnrollment;
use App\Services\PartnerPlatform;
use App\Services\PartnerRevisions;
use App\Services\PartnerSales;
use App\Services\SchoolWallet;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class PartnerSalesPage extends PartnerPage
{
    use WithPagination;

    protected static ?string $title = 'Configurar vendas';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.partner-sales';

    #[Locked]
    public ?int $courseId = null;

    #[Locked]
    public string $revision = '';

    public array $rows = [];

    public bool $duplicates = false;

    #[Locked]
    public bool $reviewed = false;

    public function mount(): void
    {
        parent::mount();
        if ($this->courseId = request()->integer('course') ?: null) {
            $course = $this->course();
            $this->revision = app(PartnerSales::class)->revision($course);
            foreach ($course->plans->where('checkout_mode', 'external') as $plan) {
                $this->rows[$plan->id] = ['certificate_hours' => $plan->certificate_hours, 'price' => number_format($plan->price_cents / 100, 2, ',', ''), 'url' => $plan->checkout_url];
            }
        }
    }

    private function course(): Course
    {
        return $this->school()->courses()->where('licensing_import_pending', false)->with(['plans.paymentOfferMappings'])->withCount('courseLicenses')->findOrFail($this->courseId);
    }

    public function restore(int $revision): void
    {
        app(PartnerRevisions::class)->restore($this->course(), $revision);
        Notification::make()->title('Versão restaurada')->success()->send();
    }

    public function save(bool $exit = false): void
    {
        $this->resetValidation();
        $this->revision = app(PartnerSales::class)->save($this->course(), $this->rows, $this->revision, $this->duplicates);
        Notification::make()->title('Configuração salva')->success()->send();
        $this->reviewed = true;
        if ($exit) {
            $this->redirect(PartnerDashboard::getUrl());
        }
    }

    public function updatedRows(): void
    {
        $this->reviewed = $this->duplicates = false;
    }

    public function publish(): void
    {
        $this->validate(['reviewed' => 'accepted'], ['reviewed.accepted' => 'Confira os preços e links antes de publicar.']);
        $this->resetValidation();
        $this->revision = app(PartnerSales::class)->save($this->course(), $this->rows, $this->revision, $this->duplicates, true);
        Notification::make()->title('Curso publicado')->success()->send();
        $this->redirect(PartnerDashboard::getUrl());
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        if (! $this->courseId) {
            return ['course' => null, 'courses' => $school->courses()->where('licensing_import_pending', false)->with('plans')->latest('id')->paginate(12)];
        }
        $course = $this->course();
        $connections = $school->enrollmentWebhooks()->get();
        $automatic = [];
        foreach ($course->plans as $plan) {
            $automatic[$plan->id] = $connections->contains(fn ($hook) => $hook->enabled && ($hook->provider !== 'kavoo' || app(KavooEnrollment::class)->ready($hook)) && $plan->paymentOfferMappings->contains(fn ($m) => $m->school_id === $school->id && ($hook->provider === 'kavoo' ? $m->connection_id === $hook->id : $m->connection_id === null) && ($hook->identification_strategy === 'product_offer') === ($m->external_product_id !== null)));
        }
        $versions = DB::table('partner_revisions as r')->join('contents as c', 'c.id', '=', 'r.content_id')->join('licensed_contents as l', 'l.content_id', '=', 'c.id')->where('c.course_id', $course->id)->whereColumn('r.revision', '!=', 'l.source_revision')->latest('r.id')->limit(50)->get(['r.id', 'c.title', 'r.created_at']);

        return compact('course', 'connections', 'automatic', 'versions') + ['balance' => app(SchoolWallet::class)->balance($school->id), 'delivery' => app(PartnerPlatform::class)->emailReady($school, true) || ($school->chait_enabled && $school->chait_verified_at)];
    }
}
