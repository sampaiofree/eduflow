<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class CourseOverview extends TableWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Cursos da escola';

    public function table(Table $table): Table
    {
        return $table->query(Course::where('school_id', app(SchoolContext::class)->current()?->id ?? 0)->withCount(['plans' => fn ($q) => $q->where('status', 'active')]))->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('title')->label('Curso')->wrap(), TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => ['draft' => 'Rascunho', 'published' => 'Publicado', 'archived' => 'Arquivado'][$state])->badge(), TextColumn::make('plans_count')->label('Planos ativos')->description(fn (Course $record): ?string => $record->plans_count === 0 ? 'Sem oferta comercial' : null),
        ])->headerActions([Action::make('new')->label('Novo curso')->visible(fn (): bool => CourseResource::canCreate())->url(CourseResource::getUrl('create'))])->recordActions([Action::make('edit')->label('Editar')->url(fn (Course $record): string => CourseResource::getUrl('edit', ['record' => $record]))])->emptyStateHeading('Selecione uma escola ou cadastre um curso');
    }
}
