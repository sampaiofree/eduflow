<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\SchoolCapabilities;
use Filament\Resources\Pages\CreateRecord;

class CreateSchool extends CreateRecord
{
    use ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    protected function afterCreate(): void
    {
        if (app(SchoolCapabilities::class)->exclusive()) {
            session(['school_context_id' => $this->record->id]);
        }
    }
}
