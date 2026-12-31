<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Concerns\RedeemsWelcomeCredits;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhookPurchase;
use App\Services\EnrollmentWriter;
use App\Services\LicensingSettings;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use App\Services\SchoolWallet;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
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

    protected function getViewData(): array
    {
        $school = $this->school();
        $wallet = app(SchoolWallet::class);
        $balance = $wallet->balance($school->id);
        $courses = $school->courses()->withCoverCounts()->with('courseLicenses.schoolLicense.offer')
            ->withExists([
                'plans as has_checkout' => fn ($query) => $query->where('status', 'active')->where('checkout_mode', 'external')->whereNotNull('checkout_url'),
                'plans as has_pix' => fn ($query) => $query->where('status', 'active')->where('checkout_mode', 'pix')->whereNotNull('pix_code'),
                'plans as has_manual_plan' => fn ($query) => $query->where('status', 'active')->where('checkout_mode', 'manual'),
            ])
            ->where('status', '!=', 'archived')
            ->when($this->publishedCourseId, fn ($query, $id) => $query->orderByRaw('case when courses.id = ? then 0 else 1 end', [$id]))
            ->latest('id')->paginate(12);
        $deliveryReady = app(PartnerPlatform::class)->enrollmentDeliveryReady($school);
        $enrollmentsAllowed = app(LicensingSettings::class)->allowsNewLicensedEnrollments();
        $courses->each(function ($course) use ($school, $wallet, $balance, $deliveryReady, $enrollmentsAllowed): void {
            $licenses = $course->courseLicenses->pluck('schoolLicense');
            $course->has_checkout = $course->has_checkout || ($course->has_pix && filled($school->supportWhatsapp()));
            $course->unavailable = match (true) {
                $licenses->isEmpty() || $wallet->blocked($licenses) => 'Bloqueio comercial',
                ! $enrollmentsAllowed => 'Matrículas pausadas',
                ! $deliveryReady && ! $school->supportWhatsapp() => 'Falta o WhatsApp de suporte',
                $course->has_pix && ! $course->has_checkout => 'Falta o WhatsApp de atendimento para o Pix',
                $balance < $licenses->count() => 'Créditos insuficientes',
                default => null,
            };
        });
        $published = $courses->where('status', 'published');
        $needsCredits = $published->contains('unavailable', 'Créditos insuficientes');
        $welcome = $needsCredits ? $wallet->welcomeOffer($this->schoolId) : null;
        $canManageIntegrations = auth()->user()->can('manageIntegrations', $school);
        $enrollments = Enrollment::where('school_id', $school->id);
        $month = (clone $enrollments)->where('created_at', '>=', now('America/Sao_Paulo')->startOfMonth()->utc())->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $failed = app(PartnerPlatform::class)->emailReady($school) ? (clone $enrollments)->where('status', 'active')->where('delivery->email->status', 'failed')->with('lead')->limit(10)->get() : collect();
        $pending = $canManageIntegrations
            ? EnrollmentWebhookPurchase::where('school_id', $school->id)->whereIn('status', ['pending', 'partial'])->count()
            : 0;
        $expiry = $wallet->available($school->id)->whereNotNull('expires_at')->first()?->expires_at;
        $imports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->whereIn('course_id', $courses->pluck('id'))->pluck('state', 'course_id');

        return compact('school', 'balance', 'courses', 'month', 'failed', 'pending', 'expiry', 'imports',
            'needsCredits', 'welcome', 'canManageIntegrations', 'published', 'deliveryReady');
    }
}
