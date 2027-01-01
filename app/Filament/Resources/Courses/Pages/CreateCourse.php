<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use App\Services\PageTextDefaults;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class CreateCourse extends CreateRecord
{
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    #[Locked]
    public ?int $originalSchoolId = null;

    public function mount(): void
    {
        parent::mount();
        $this->originalSchoolId = app(SchoolContext::class)->requireCurrent()->id;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $school = app(SchoolContext::class)->requireCurrent();
        abort_unless(auth()->user()->canManageSchool($school->id), 403);
        abort_unless(! app(SchoolCapabilities::class)->exclusive() || ($this->originalSchoolId === $school->id && app(SchoolCapabilities::class)->createOriginal(auth()->user(), $school)), 403, 'O contexto mudou. Recarregue a página.');
        unset($data['school_id'],$data['status']);

        return Course::create($data + PageTextDefaults::course($data['description'] ?? null) + Course::RECOMMENDED_SALES_TEXTS + ['school_id' => $school->id, 'status' => 'draft', 'presentation_enabled' => true]);
    }

    protected function getRedirectUrl(): string
    {
        return CourseResource::getUrl('edit', ['record' => $this->record]);
    }
}
