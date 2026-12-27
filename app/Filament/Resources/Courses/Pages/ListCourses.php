<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Pages\MyLicenses;
use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\SchoolLicense;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    protected ?string $subheading = 'Organize os cursos e conteúdos da escola selecionada.';

    protected function getHeaderActions(): array
    {
        $school = app(SchoolContext::class)->current();
        if ($school && app(SchoolCapabilities::class)->exclusive() && app(SchoolCapabilities::class)->isLicensed($school)) {
            return [Action::make('licensedCourse')->label(SchoolLicense::where('licensee_school_id', $school->id)->exists() ? 'Criar curso licenciado' : 'Ver cursos disponíveis')->url($school->partner_since ? PartnerCatalogPage::getUrl() : MyLicenses::getUrl())];
        }

        return [CreateAction::make()];
    }
}
