<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use App\Services\SchoolContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCourse extends CreateRecord
{
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $school = app(SchoolContext::class)->requireCurrent();
        abort_unless(auth()->user()->canManageSchool($school->id), 403);
        unset($data['school_id'],$data['status']);

        return Course::create($data + ['school_id' => $school->id, 'status' => 'draft', 'presentation_enabled' => true]);
    }

    protected function getRedirectUrl(): string
    {
        return CourseResource::getUrl('edit', ['record' => $this->record]);
    }
}
