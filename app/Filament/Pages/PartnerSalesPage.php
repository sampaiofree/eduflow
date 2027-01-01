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
use Illuminate\Validation\ValidationException;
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
            foreach ($course->plans->whereIn('checkout_mode', PartnerSales::CHECKOUT_MODES) as $plan) {
                $this->rows[$plan->id] = [
                    'certificate_hours' => $plan->certificate_hours,
                    'price' => number_format($plan->price_cents / 100, 2, ',', ''),
                    'checkout_mode' => $plan->checkout_mode,
                    'url' => $plan->checkout_url,
                    'pix_code' => $plan->pix_code,
                ];
            }
        }
    }

    private function course(): Course
    {
        return $this->school()->courses()->where('licensing_import_pending', false)->with('plans')->withCount('courseLicenses')->findOrFail($this->courseId);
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
        foreach ($this->rows as $id => $row) {
            if ($row['checkout_mode'] !== 'external') {
                $this->rows[$id]['url'] = null;
            }
            if ($row['checkout_mode'] !== 'pix') {
                $this->rows[$id]['pix_code'] = null;
            }
        }
        Notification::make()->title('Configuração salva')->success()->send();
        $this->reviewed = true;
        if ($exit) {
            $this->redirect(PartnerDashboard::getUrl());
        }
    }

    public function updatedRows(): void
    {
        $this->reviewed = $this->duplicates = false;
        $this->resetValidation();
    }

    private function canPublishDirectly(Course $course, bool $canManageIntegrations): bool
    {
        return ! $canManageIntegrations && $course->status === 'draft' && ! $course->requires_commercial_review
            && $course->plans->isNotEmpty() && $course->plans->whereNotIn('checkout_mode', PartnerSales::CHECKOUT_MODES)->isEmpty();
    }

    public function publish(): void
    {
        $course = $this->course();
        if (! $this->reviewed && $this->canPublishDirectly($course, auth()->user()->can('manageIntegrations', $this->school()))) {
            $configured = collect($this->rows)->contains(fn (mixed $row): bool => is_array($row)
                && PartnerSales::isConfigured($row['checkout_mode'] ?? null, $row['url'] ?? null, $row['pix_code'] ?? null));
            if (! $configured) {
                throw ValidationException::withMessages(['rows' => 'Configure pelo menos um plano para publicar. Para continuar depois, salve o rascunho.']);
            }
        } else {
            $this->validate(['reviewed' => 'accepted'], ['reviewed.accepted' => 'Confira os preços e as formas de pagamento antes de publicar.']);
        }
        $this->resetValidation();
        $this->revision = app(PartnerSales::class)->save($course, $this->rows, $this->revision, $this->duplicates, true);
        session()->flash("published_course.{$this->schoolId}", $course->id);
        Notification::make()->title('Curso publicado')->success()->send();
        $this->redirect(PartnerDashboard::getUrl());
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        if (! $this->courseId) {
            return ['school' => $school, 'course' => null, 'courses' => $school->courses()->where('licensing_import_pending', false)->with('plans')
                ->orderByRaw('case when status = ? then 0 else 1 end', ['draft'])->latest('id')->paginate(12)];
        }
        $course = $this->course();
        $canManageIntegrations = auth()->user()->can('manageIntegrations', $school);
        $versions = DB::table('partner_revisions as r')->join('contents as c', 'c.id', '=', 'r.content_id')->join('licensed_contents as l', 'l.content_id', '=', 'c.id')->where('c.course_id', $course->id)->whereColumn('r.revision', '!=', 'l.source_revision')->latest('r.id')->limit(50)->get(['r.id', 'c.title', 'r.created_at']);
        $direct = ! $this->reviewed && $this->canPublishDirectly($course, $canManageIntegrations);
        $hasSample = $direct && $course->contents()->where('status', 'published')
            ->whereIn('access_level', $course->acceptsRegistration() ? ['public', 'registered'] : ['public'])->exists();
        $balance = app(SchoolWallet::class)->balance($school->id);
        $data = compact('course', 'school', 'versions', 'canManageIntegrations', 'direct', 'hasSample', 'balance');
        if (! $canManageIntegrations) {
            return $data;
        }

        $external = $course->plans->where('checkout_mode', 'external');
        $external->load('paymentOfferMappings');
        $connections = $school->enrollmentWebhooks()->get();
        $automatic = [];
        foreach ($external as $plan) {
            $automatic[$plan->id] = $connections->contains(fn ($hook) => $hook->enabled && ($hook->provider !== 'kavoo' || app(KavooEnrollment::class)->ready($hook)) && $plan->paymentOfferMappings->contains(fn ($m) => $m->school_id === $school->id && ($hook->provider === 'kavoo' ? $m->connection_id === $hook->id : $m->connection_id === null) && ($hook->identification_strategy === 'product_offer') === ($m->external_product_id !== null)));
        }
        if ($this->reviewed) {
            $data['delivery'] = app(PartnerPlatform::class)->enrollmentDeliveryReady($school);
        }

        return $data + compact('connections', 'automatic');
    }
}
