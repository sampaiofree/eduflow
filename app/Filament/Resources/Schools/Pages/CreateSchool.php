<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Resources\Pages\CreateRecord;

class CreateSchool extends CreateRecord
{
    use ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    protected function afterCreate(): void
    {
        if (app(SchoolCapabilities::class)->exclusive() && app(SchoolContext::class)->adminMode() === null) {
            session(['school_context_id' => $this->record->id]);
        }
    }
}
