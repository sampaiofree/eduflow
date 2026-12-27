<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\School;
use App\Services\GlobalCreditPlans;
use App\Services\LicensingOfferWriter;
use App\Services\LicensingSettings;
use App\Services\PartnerCatalog;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\DB;

class Dashboard extends BaseDashboard
{
    public static function shouldRegisterNavigation(): bool
    {
        return ! PartnerDashboard::canAccess() && parent::shouldRegisterNavigation();
    }

    public function getTitle(): string
    {
        return app(SchoolContext::class)->isPlatform() ? 'Visão geral da plataforma' : parent::getTitle();
    }

    public function getSubheading(): ?string
    {
        if (auth()->user()?->is_superadmin && app(SchoolCapabilities::class)->officialSchoolId() === null) {
            return 'A escola oficial ainda não foi definida. Registre a escola oficial para abrir a plataforma de licenciamento.';
        }

        return null;
    }

    public function getView(): string
    {
        return app(SchoolContext::class)->isPlatform() ? 'filament.pages.platform-dashboard' : parent::getView();
    }

    protected function getViewData(): array
    {
        $context = app(SchoolContext::class);
        if (! $context->isPlatform()) {
            return parent::getViewData();
        }

        $school = $context->requireCurrent();
        $catalog = app(PartnerCatalog::class)->catalog();
        $count = $catalog->count();
        $canManagePackages = GlobalCreditSales::canAccess();
        $courses = CourseResource::getEloquentQuery()->latest('updated_at')->limit(5)->get();
        $listed = $catalog->whereIn('source_course_id', $courses->modelKeys())->pluck('source_course_id');

        return [
            'school' => $school,
            'settingsUrl' => SchoolResource::getUrl('edit', ['record' => $school]),
            'coursesUrl' => CourseResource::getUrl(),
            'createUrl' => CourseResource::canCreate() ? CourseResource::getUrl('create') : null,
            'packagesUrl' => $canManagePackages ? GlobalCreditSales::getUrl() : null,
            'partnersUrl' => PartnerSettings::canAccess() ? PartnerSettings::getUrl(['section' => 'schools']) : null,
            'enabled' => app(LicensingSettings::class)->enabled(),
            'pending' => $canManagePackages ? array_keys(array_filter(app(LicensingOfferWriter::class)->globalChecks($school, $count), fn (bool $ready): bool => ! $ready)) : [],
            'catalogCount' => $count,
            'partnerCount' => School::where('operating_mode', 'licensed')->where('status', 'active')->whereKeyNot($school->id)->count(),
            'packageCount' => app(GlobalCreditPlans::class)->packages()->where('global_credits', true)->where('enabled', true)->count(),
            'purchasedCredits' => DB::table('school_credit_lots')->whereNotNull('order_item_id')->whereNull('reversed_at')->sum('quantity'),
            'courses' => $courses,
            'listed' => $listed,
        ];
    }
}
