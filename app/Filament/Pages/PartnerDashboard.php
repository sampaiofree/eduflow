<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Concerns\RedeemsWelcomeCredits;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhookPurchase;
use App\Services\EnrollmentWriter;
use App\Services\LicensingSettings;
use App\Services\PartnerDashboardCourses;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use App\Services\SchoolWallet;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class PartnerDashboard extends PartnerPage
{
    use RedeemsWelcomeCredits;
    use WithPagination;

    protected static ?string $title = 'Visão geral da escola';

    protected static ?string $navigationLabel = 'Início';

    protected static ?int $navigationSort = -7;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'filament.pages.partner-dashboard';

    #[Locked]
    public ?int $publishedCourseId = null;

    public function mount(): void
    {
        parent::mount();
        $this->publishedCourseId = session("published_course.{$this->schoolId}");
    }

    protected function getHeaderActions(): array
    {
        $courses = app(SchoolContext::class)->currentPartner()?->courses()->publiclyVisible()
            ->whereHas('plans', fn ($query) => $query->where('status', 'active'))->limit(2)->get();

        return [LeadResource::enrollAction($courses?->count() === 1 ? $courses->first() : null)];
    }

    public function resend(int $id): void
    {
        $enrollment = Enrollment::where('school_id', $this->school()->id)->where('delivery->email->status', 'failed')->findOrFail($id);
        app(EnrollmentWriter::class)->resendAccess(auth()->user(), $enrollment, ['email']);
        Notification::make()->title('Reenvio solicitado')->success()->send();
    }

    private function prepareCourse(Course $course): void
    {
        $draft = $course->status === 'draft';
        $course->setup_url = PartnerSalesPage::getUrl(['course' => $course->id]);
        if ($course->licensing_import_pending) {
            $course->setup_url = PartnerCatalogPage::getUrl();
            $course->setup_label = $course->import_failed ? 'Tentar novamente' : 'Acompanhar importação';
            $course->guidance = $course->import_failed ? 'A importação falhou. Tente novamente no catálogo.' : 'Estamos preparando as aulas e apostilas.';

            return;
        }

        if (! $course->has_external && ! $course->has_pix && ! $course->has_manual && $course->has_paid_content) {
            $course->setup_url = CourseResource::plansUrl($course);
            $course->setup_label = 'Configurar planos';
            $course->guidance = 'Crie ou ative um plano para vender as aulas pagas.';

            return;
        }

        if (! $course->has_manual && ($course->has_external || $course->has_pix) && ! $course->has_payment) {
            $course->setup_label = 'Configurar pagamento';
            $course->guidance = $course->course_licenses_count
                ? 'Confira o preço e escolha link de pagamento, Pix ou matrícula manual.'
                : 'Confira o preço e adicione um link de pagamento ou um código Pix.';

            return;
        }

        $course->setup_label = $draft ? 'Revisar e publicar' : 'Configurar vendas';
        $course->guidance = match (true) {
            $draft && $course->has_manual => 'Matrícula manual configurada. Confira os planos e publique o curso.',
            $draft && $course->has_payment => 'Pagamento salvo. Confira os dados e publique o curso para aparecer na página da escola.',
            $draft => 'Confira os dados e publique o curso para aparecer na página da escola.',
            $course->has_checkout && $course->active_pix => 'Pix com confirmação da escola',
            $course->has_checkout => 'Link de pagamento configurado',
            $course->has_manual => 'Matrícula manual',
            $course->has_payment => 'Pagamento salvo. Ative um plano para começar a vender.',
            default => 'Amostra gratuita',
        };
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        $wallet = app(SchoolWallet::class);
        $balance = $wallet->balance($school->id);
        $overview = app(PartnerDashboardCourses::class)->overview($school, $balance, $this->publishedCourseId);
        $overview['courses']->each(fn (Course $course) => $this->prepareCourse($course));
        if ($overview['nextCourse'] && ! $overview['courses']->getCollection()->contains($overview['nextCourse'])) {
            $this->prepareCourse($overview['nextCourse']);
        }
        $platform = app(PartnerPlatform::class);
        $deliveryReady = $platform->enrollmentDeliveryReady($school);
        $missingSupport = $platform->missingSupport($school);
        $enrollmentsAllowed = app(LicensingSettings::class)->allowsNewLicensedEnrollments();
        $welcome = $wallet->welcomeOffer($school);
        $pendingContacts = collect($welcome['pending'] ?? [])->map(fn (string $contact): string => match ($contact) {
            'email' => 'seu e-mail',
            'whatsapp' => 'seu WhatsApp pessoal',
            'support' => 'o WhatsApp de suporte',
        })->join(', ', ' e ');
        $canManageIntegrations = auth()->user()->can('manageIntegrations', $school);
        $enrollments = Enrollment::where('school_id', $school->id);
        $month = (clone $enrollments)->where('created_at', '>=', now('America/Sao_Paulo')->startOfMonth()->utc())->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $failed = $platform->emailReady($school) ? (clone $enrollments)->where('status', 'active')->where('delivery->email->status', 'failed')->with('lead')->limit(10)->get() : collect();
        $pending = $canManageIntegrations
            ? EnrollmentWebhookPurchase::where('school_id', $school->id)->whereIn('status', ['pending', 'partial'])->count()
            : 0;
        $expiry = $wallet->available($school->id)->whereNotNull('expires_at')->first()?->expires_at;

        $nextStep = match (true) {
            $pending > 0 => 'payments',
            $failed->isNotEmpty() => 'email',
            $overview['failedImport'] => 'import',
            $missingSupport || $overview['needsPixSupport'] || $overview['needsManualSupport'] => 'support',
            $overview['needsCredits'] && $enrollmentsAllowed => 'credits',
            $overview['nextCourse'] !== null => 'course',
            default => null,
        };

        return $overview + compact('nextStep', 'school', 'balance', 'month', 'failed', 'pending', 'expiry',
            'welcome', 'pendingContacts', 'deliveryReady', 'missingSupport', 'enrollmentsAllowed');
    }
}
