<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhookPurchase;
use App\Services\EnrollmentWriter;
use App\Services\LicensingSettings;
use App\Services\SchoolWallet;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class PartnerDashboard extends PartnerPage
{
    use WithPagination;

    protected static ?string $title = 'Visão geral da escola';

    protected static ?string $navigationLabel = 'Início';

    protected static ?int $navigationSort = -7;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'filament.pages.partner-dashboard';

    protected function getHeaderActions(): array
    {
        return [LeadResource::enrollAction()];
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
        $courses = $school->courses()->withCoverCounts()->with('courseLicenses.schoolLicense.offer')->withCount(['certificates as review_count' => fn ($q) => $q->where('partner_review', 'pending')])->where('status', '!=', 'archived')->latest('id')->paginate(12);
        $courses->each(function ($course) use ($wallet, $balance): void {
            $licenses = $course->courseLicenses->pluck('schoolLicense');
            $course->unavailable = match (true) {
                $wallet->blocked($licenses) => 'Bloqueio comercial',
                $balance < $licenses->count() => 'Créditos insuficientes',
                ! app(LicensingSettings::class)->allowsNewLicensedEnrollments() => 'Matrículas pausadas',
                default => null,
            };
        });
        $enrollments = Enrollment::where('school_id', $school->id);
        $month = (clone $enrollments)->where('created_at', '>=', now('America/Sao_Paulo')->startOfMonth()->utc())->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $failed = (clone $enrollments)->where('status', 'active')->where('delivery->email->status', 'failed')->with('lead')->limit(10)->get();
        $pending = EnrollmentWebhookPurchase::where('school_id', $school->id)->whereIn('status', ['pending', 'partial'])->count();
        $expiry = $wallet->available($school->id)->whereNotNull('expires_at')->first()?->expires_at;
        $imports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->whereIn('course_id', $courses->pluck('id'))->pluck('state', 'course_id');

        return compact('school', 'balance', 'courses', 'month', 'failed', 'pending', 'expiry', 'imports');
    }
}
