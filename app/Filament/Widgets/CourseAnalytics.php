<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class CourseAnalytics extends TableWidget
{
    protected static ?string $heading = 'Conversão por curso';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => $this->courseMetrics())
            ->defaultSort('title')->columns([
                TextColumn::make('title')->label('Curso')->wrap(),
                TextColumn::make('visits')->label('Visitas')->default(0),
                TextColumn::make('sessions')->label('Sessões observadas')->default(0),
                TextColumn::make('opens')->label('Materiais abertos')->default(0),
                TextColumn::make('interest_clicks')->label('Cliques em pagos ou certificados')->default(0),
                TextColumn::make('plans_views')->label('Visualizações de Planos')->default(0),
                TextColumn::make('new_leads')->label('Novos leads')->default(0),
                TextColumn::make('new_interests')->label('Novos interesses')->default(0),
                TextColumn::make('capture_rate')->label('Taxa de captação')->state(fn (Course $course): string => $this->rate($course->registrations, $course->eligible_sessions)),
                TextColumn::make('checkout_clicks')->label('Saídas para checkout')->default(0),
                TextColumn::make('checkout_rate')->label('Taxa de saída')->state(fn (Course $course): string => $this->rate($course->checkout_sessions, $course->sessions)),
            ])->filters([
                SelectFilter::make('course')->attribute('courses.id')->label('Curso')->options(fn (): array => app(SchoolContext::class)->current()?->courses()->orderBy('title')->pluck('title', 'id')->all() ?? []),
                Filter::make('period')->label('Período')->schema([
                    DatePicker::make('from')->label('De')->default(fn () => now()->subDays(6)->toDateString()),
                    DatePicker::make('until')->label('Até')->default(fn () => now()->toDateString()),
                ]),
                Filter::make('origin')->label('Origem')->schema([TextInput::make('source')->label('Origem (UTM)')->maxLength(150)]),
            ])->recordActions([
                Action::make('byPlan')->label('Por plano')->modalHeading('Saídas para checkout por plano')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')->schema([
                        TextEntry::make('plans')->hiddenLabel()->listWithLineBreaks()->state(fn (Course $record): array => $this->checkoutByPlan($record)),
                    ]),
            ])->description('O rastreamento pode cobrir apenas parte das visitas. As saídas indicam cliques para o checkout externo.')
            ->emptyStateHeading('Selecione uma escola com cursos para consultar os indicadores');
    }

    private function courseMetrics(): Builder
    {
        $schoolId = app(SchoolContext::class)->current()?->id ?? 0;
        $events = $this->scope(DB::table('analytics_events'), $schoolId, 'source')
            ->select('course_id')
            ->selectRaw("SUM(CASE WHEN event_type = 'page_view' THEN 1 ELSE 0 END) AS visits")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'page_view' THEN session_hash END) AS sessions")
            ->selectRaw("SUM(CASE WHEN event_type IN ('pdf_open', 'video_open') THEN 1 ELSE 0 END) AS opens")
            ->selectRaw("SUM(CASE WHEN event_type IN ('premium_click', 'certificate_click') THEN 1 ELSE 0 END) AS interest_clicks")
            ->selectRaw("SUM(CASE WHEN event_type = 'plans_view' THEN 1 ELSE 0 END) AS plans_views")
            ->selectRaw("SUM(CASE WHEN event_type = 'checkout_click' THEN 1 ELSE 0 END) AS checkout_clicks")
            ->groupBy('course_id');
        $sessions = $this->scope(DB::table('analytics_events'), $schoolId, 'source')
            ->select('course_id', 'session_hash')
            ->selectRaw("MAX(CASE WHEN event_type = 'page_view' THEN 1 ELSE 0 END) AS visited")
            ->selectRaw("MAX(CASE WHEN event_type = 'page_view' AND capture_eligible = 1 THEN 1 ELSE 0 END) AS eligible")
            ->selectRaw("MAX(CASE WHEN event_type = 'registration_success' THEN 1 ELSE 0 END) AS registered")
            ->selectRaw("MAX(CASE WHEN event_type = 'checkout_click' THEN 1 ELSE 0 END) AS checked_out")
            ->groupBy('course_id', 'session_hash');
        $rates = DB::query()->fromSub($sessions, 'observed_sessions')->select('course_id')
            ->selectRaw('SUM(eligible) AS eligible_sessions')
            ->selectRaw('SUM(eligible * registered) AS registrations')
            ->selectRaw('SUM(visited * checked_out) AS checkout_sessions')
            ->groupBy('course_id');
        $leads = $this->scope(DB::table('leads'), $schoolId, 'attribution->utm_source')
            ->select('first_course_id')->selectRaw('COUNT(*) AS new_leads')->groupBy('first_course_id');
        $interests = $this->scope(DB::table('lead_course_interests'), $schoolId, 'attribution->utm_source')
            ->select('course_id')->selectRaw('COUNT(*) AS new_interests')->groupBy('course_id');

        return Course::where('courses.school_id', $schoolId)
            ->leftJoinSub($events, 'events', 'events.course_id', '=', 'courses.id')
            ->leftJoinSub($rates, 'rates', 'rates.course_id', '=', 'courses.id')
            ->leftJoinSub($leads, 'registrations', 'registrations.first_course_id', '=', 'courses.id')
            ->leftJoinSub($interests, 'interests', 'interests.course_id', '=', 'courses.id')
            ->select('courses.*', 'events.visits', 'events.sessions', 'events.opens', 'events.interest_clicks', 'events.plans_views',
                'events.checkout_clicks', 'rates.eligible_sessions', 'rates.registrations', 'rates.checkout_sessions',
                'registrations.new_leads', 'interests.new_interests');
    }

    private function scope(QueryBuilder $query, int $schoolId, string $sourceColumn): QueryBuilder
    {
        $period = $this->getTableFilterState('period');
        $origin = $this->getTableFilterState('origin')['source'] ?? null;

        return $query->where('school_id', $schoolId)
            ->when($period['from'] ?? null, fn (QueryBuilder $records, string $date) => $records->whereDate('created_at', '>=', $date))
            ->when($period['until'] ?? null, fn (QueryBuilder $records, string $date) => $records->whereDate('created_at', '<=', $date))
            ->when($origin, fn (QueryBuilder $records, string $source) => $records->where($sourceColumn, $source));
    }

    private function checkoutByPlan(Course $course): array
    {
        $events = $this->scope(DB::table('analytics_events'), $course->school_id, 'source')
            ->where('course_id', $course->id)->where('event_type', 'checkout_click')
            ->select('subject_id')->selectRaw('COUNT(*) AS clicks')->groupBy('subject_id')->pluck('clicks', 'subject_id');

        return $course->plans()->orderBy('sort_order')->get()->map(fn ($plan): string => $plan->name.' · '.($events[$plan->id] ?? 0))->all();
    }

    private function rate(mixed $numerator, mixed $denominator): string
    {
        return $denominator ? number_format($numerator / $denominator * 100, 1, ',', '.').'%' : '—';
    }
}
