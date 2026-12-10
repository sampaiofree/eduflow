<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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
                TextColumn::make('presentation_views')->label('Apresentações vistas')->default(0),
                TextColumn::make('registration_opens')->label('Formulários vistos')->default(0),
                TextColumn::make('study_entries')->label('Entradas em estudos')->default(0),
                TextColumn::make('pdf_opens')->label('Apostilas abertas')->default(0)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('video_opens')->label('Aulas abertas')->default(0)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('premium_clicks')->label('Cliques em premium')->default(0)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('certificate_clicks')->label('Cliques em certificados')->default(0)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('plans_views')->label('Visualizações de Planos')->default(0),
                TextColumn::make('new_leads')->label('Novos contatos')->default(0)
                    ->visible(fn (): bool => blank($this->getTableFilterState('presentation')['configuration'] ?? null)),
                TextColumn::make('new_interests')->label('Novos interesses')->default(0)
                    ->visible(fn (): bool => blank($this->getTableFilterState('presentation')['configuration'] ?? null)),
                TextColumn::make('registrations')->label('Sessões com inscrição')->default(0),
                TextColumn::make('presentation_without_progress')->label('Sessões na vitrine sem avanço')->default(0)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('capture_rate')->label('Taxa de captação')->state(fn (Course $course): string => $this->rate($course->registrations, $course->eligible_sessions)),
                TextColumn::make('upsell_views')->label('Ofertas exibidas')->default(0),
                TextColumn::make('upsell_accepts')->label('Ofertas aceitas')->default(0),
                TextColumn::make('upsell_declines')->label('Ofertas recusadas')->default(0),
                TextColumn::make('upsell_dismisses')->label('Ofertas fechadas')->default(0),
                TextColumn::make('upsell_rate')->label('Aceitação do upsell')->state(fn (Course $course): string => $this->rate($course->upsell_accepts, $course->upsell_views)),
                TextColumn::make('checkout_clicks')->label('Saídas para checkout')->default(0),
                TextColumn::make('checkout_rate')->label('Taxa de saída')->state(fn (Course $course): string => $this->rate($course->checkout_sessions, $course->sessions)),
            ])->filters([
                SelectFilter::make('course')->attribute('courses.id')->label('Curso')->options(fn (): array => app(SchoolContext::class)->current()?->courses()->orderBy('title')->pluck('title', 'id')->all() ?? []),
                Filter::make('period')->label('Período')->schema([
                    DatePicker::make('from')->label('De')->default(fn () => now()->subDays(6)->toDateString()),
                    DatePicker::make('until')->label('Até')->default(fn () => now()->toDateString()),
                ]),
                Filter::make('presentation')->label('Apresentação exibida')->schema([
                    Select::make('configuration')->label('Configuração')->options(self::presentationOptions()),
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
        $attempt = DB::connection()->getQueryGrammar()->wrap('metadata->attempt_id');
        $events = $this->events($schoolId)
            ->select('course_id')
            ->selectRaw("SUM(CASE WHEN event_type = 'page_view' THEN 1 ELSE 0 END) AS visits")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'page_view' THEN session_hash END) AS sessions")
            ->selectRaw("SUM(CASE WHEN event_type = 'presentation_view' THEN 1 ELSE 0 END) AS presentation_views")
            ->selectRaw("SUM(CASE WHEN event_type = 'registration_open' THEN 1 ELSE 0 END) AS registration_opens")
            ->selectRaw("SUM(CASE WHEN event_type = 'study_enter' THEN 1 ELSE 0 END) AS study_entries")
            ->selectRaw("SUM(CASE WHEN event_type = 'pdf_open' THEN 1 ELSE 0 END) AS pdf_opens")
            ->selectRaw("SUM(CASE WHEN event_type = 'video_open' THEN 1 ELSE 0 END) AS video_opens")
            ->selectRaw("SUM(CASE WHEN event_type = 'premium_click' THEN 1 ELSE 0 END) AS premium_clicks")
            ->selectRaw("SUM(CASE WHEN event_type = 'certificate_click' THEN 1 ELSE 0 END) AS certificate_clicks")
            ->selectRaw("SUM(CASE WHEN event_type = 'plans_view' THEN 1 ELSE 0 END) AS plans_views")
            ->selectRaw("SUM(CASE WHEN event_type = 'checkout_click' THEN 1 ELSE 0 END) AS checkout_clicks")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'upsell_view' THEN {$attempt} END) AS upsell_views")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'upsell_accept' THEN {$attempt} END) AS upsell_accepts")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'upsell_decline' THEN {$attempt} END) AS upsell_declines")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_type = 'upsell_dismiss' THEN {$attempt} END) AS upsell_dismisses")
            ->groupBy('course_id');
        $sessions = $this->events($schoolId)
            ->select('course_id', 'session_hash')
            ->selectRaw("MAX(CASE WHEN event_type = 'page_view' THEN 1 ELSE 0 END) AS visited")
            ->selectRaw("MAX(CASE WHEN event_type = 'page_view' AND capture_eligible = 1 THEN 1 ELSE 0 END) AS eligible")
            ->selectRaw("MAX(CASE WHEN event_type = 'registration_success' THEN 1 ELSE 0 END) AS registered")
            ->selectRaw("MAX(CASE WHEN event_type = 'checkout_click' THEN 1 ELSE 0 END) AS checked_out")
            ->selectRaw("MAX(CASE WHEN event_type = 'presentation_view' THEN 1 ELSE 0 END) AS presented")
            ->selectRaw("MAX(CASE WHEN event_type = 'study_enter' THEN 1 ELSE 0 END) AS studied")
            ->groupBy('course_id', 'session_hash');
        $rates = DB::query()->fromSub($sessions, 'observed_sessions')->select('course_id')
            ->selectRaw('SUM(eligible) AS eligible_sessions')
            ->selectRaw('SUM(eligible * registered) AS registrations')
            ->selectRaw('SUM(visited * checked_out) AS checkout_sessions')
            ->selectRaw('SUM(presented * (1 - registered) * (1 - studied) * (1 - checked_out)) AS presentation_without_progress')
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
            ->select('courses.*', 'events.visits', 'events.sessions', 'events.presentation_views', 'events.registration_opens', 'events.study_entries',
                'events.pdf_opens', 'events.video_opens', 'events.premium_clicks', 'events.certificate_clicks', 'events.plans_views',
                'events.upsell_views', 'events.upsell_accepts', 'events.upsell_declines', 'events.upsell_dismisses', 'events.checkout_clicks', 'rates.eligible_sessions', 'rates.registrations', 'rates.checkout_sessions', 'rates.presentation_without_progress',
                'registrations.new_leads', 'interests.new_interests');
    }

    private function events(int $schoolId): QueryBuilder
    {
        $configuration = $this->getTableFilterState('presentation')['configuration'] ?? null;

        return $this->scope(DB::table('analytics_events'), $schoolId, 'source')
            ->when($configuration, fn (QueryBuilder $query, string $value) => $query->where('presentation_configuration', $value));
    }

    private static function presentationOptions(): array
    {
        $options = ['off' => 'Desativada', 'vitrine.shared' => 'Vitrine · barras do curso'];
        foreach (['B', 'C', 'vitrine'] as $style) {
            foreach (['inline' => 'aparente', 'button' => 'por botão'] as $display => $displayLabel) {
                foreach (['required' => 'obrigatório', 'optional' => 'opcional'] as $required => $requiredLabel) {
                    $prefix = "$style.$display.$required";
                    $options["$prefix.hidden"] = "$style · $displayLabel · $requiredLabel";
                    if (in_array($style, ['C', 'vitrine'], true)) {
                        $options["$prefix.plans"] = "$style · $displayLabel · $requiredLabel · com Planos";
                    }
                }
            }
        }

        return $options;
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
        $events = $this->events($course->school_id)
            ->where('course_id', $course->id)->where('event_type', 'checkout_click')
            ->select('subject_id')->selectRaw('COUNT(*) AS clicks')->groupBy('subject_id')->pluck('clicks', 'subject_id');

        return $course->plans()->orderBy('sort_order')->get()->map(fn ($plan): string => $plan->name.' · '.($events[$plan->id] ?? 0))->all();
    }

    private function rate(mixed $numerator, mixed $denominator): string
    {
        return $denominator ? number_format($numerator / $denominator * 100, 1, ',', '.').'%' : '—';
    }
}
