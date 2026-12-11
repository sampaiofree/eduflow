<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    public function selectedCourseId(): ?int
    {
        $courseId = $this->getTableFilterState('course')['value'] ?? null;

        return filled($courseId) ? (int) $courseId : null;
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos'),
            'free' => Tab::make('Leads gratuitos')->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereDoesntHave('enrollments', fn (Builder $enrollments): Builder => LeadResource::activeEnrollmentsQuery($enrollments, $this->selectedCourseId()))),
            'students' => Tab::make('Alunos')->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereHas('enrollments', fn (Builder $enrollments): Builder => LeadResource::activeEnrollmentsQuery($enrollments, $this->selectedCourseId()))),
        ];
    }
}
