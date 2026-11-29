<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Services\SchoolContext;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $school = app(SchoolContext::class)->current();
        $query = Course::where('school_id', $school?->id ?? 0);

        return [Stat::make('Escola em operação', $school?->name ?? 'Selecione uma escola'), Stat::make('Cursos publicados', (clone $query)->where('status', 'published')->count()), Stat::make('Rascunhos', (clone $query)->where('status', 'draft')->count())];
    }
}
