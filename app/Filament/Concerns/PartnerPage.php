<?php

namespace App\Filament\Concerns;

use App\Models\School;
use App\Services\SchoolContext;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

abstract class PartnerPage extends Page
{
    use VerifiesSupportWhatsapp;

    #[Locked]
    public int $schoolId;

    public static function canAccess(): bool
    {
        return app(SchoolContext::class)->currentPartner() !== null;
    }

    public function mount(): void
    {
        $this->schoolId = app(SchoolContext::class)->requireCurrent()->id;
    }

    public function hydrate(): void
    {
        $this->school();
    }

    protected function supportSchool(): School
    {
        return $this->school();
    }

    protected function school(): School
    {
        $school = app(SchoolContext::class)->requireCurrent();
        abort_unless($this->schoolId === $school->id && static::canAccess(), 403);

        return $school;
    }
}
