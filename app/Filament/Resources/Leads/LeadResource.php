<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Models\Lead;
use App\Services\CourseTracking;
use App\Services\SchoolContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $pluralModelLabel = 'Leads';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('leads.school_id', app(SchoolContext::class)->current()?->id ?? 0)
            ->with(['firstCourse', 'interests']);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('name')->label('Nome')->searchable()->wrap(),
            TextColumn::make('whatsapp_normalized')->label('WhatsApp')->searchable(query: fn (Builder $query, string $search): Builder => $query->where('whatsapp_normalized', 'like', '%'.(preg_replace('/\D/', '', $search) ?: 'sem-numero').'%')),
            TextColumn::make('firstCourse.title')->label('Curso de origem'),
            TextColumn::make('interests.title')->label('Interesses')->listWithLineBreaks()->wrap(),
            TextColumn::make('attribution.utm_source')->label('Origem')->placeholder('—'),
            TextColumn::make('attribution.utm_campaign')->label('Campanha')->placeholder('—'),
            TextColumn::make('created_at')->label('Cadastro')->dateTime('d/m/Y H:i'),
            TextColumn::make('last_seen_at')->label('Último acesso')->dateTime('d/m/Y H:i'),
            IconColumn::make('commercial_contact_allowed')->label('Contato autorizado')->boolean(),
        ])->filters([
            SelectFilter::make('course')->label('Curso de interesse')
                ->options(fn (): array => app(SchoolContext::class)->current()?->courses()->orderBy('title')->pluck('title', 'id')->all() ?? [])
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                    fn (Builder $leads, $id): Builder => $leads->whereHas('interests', fn (Builder $courses) => $courses->whereKey($id)))),
            Filter::make('period')->label('Período do cadastro')->schema([
                DatePicker::make('from')->label('De'), DatePicker::make('until')->label('Até'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $leads, string $date) => $leads->whereDate('leads.created_at', '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $leads, string $date) => $leads->whereDate('leads.created_at', '<=', $date))),
            Filter::make('attribution')->label('Origem e campanha')->schema([
                TextInput::make('source')->label('Origem'), TextInput::make('campaign')->label('Campanha'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['source'] ?? null, fn (Builder $leads, string $source) => $leads->where('attribution->utm_source', $source))
                ->when($data['campaign'] ?? null, fn (Builder $leads, string $campaign) => $leads->where('attribution->utm_campaign', $campaign))),
            TernaryFilter::make('commercial_contact_allowed')->label('Contato autorizado'),
        ])->recordActions([
            Action::make('whatsapp')->label('Abrir WhatsApp')->openUrlInNewTab()
                ->visible(fn (Lead $record): bool => $record->commercial_contact_allowed && Gate::allows('view', $record))
                ->url(fn (Lead $record): ?string => $record->commercial_contact_allowed && Gate::allows('view', $record)
                    ? 'https://wa.me/'.$record->whatsapp_normalized : null),
        ])->headerActions([
            Action::make('csv')->label('Exportar CSV')->visible(fn (): bool => app(SchoolContext::class)->current() !== null)
                ->action(fn (ListLeads $livewire): StreamedResponse => self::export($livewire)),
        ])->emptyStateHeading('Nenhum lead encontrado');
    }

    private static function export(ListLeads $page): StreamedResponse
    {
        $school = app(SchoolContext::class)->requireCurrent();
        Gate::authorize('viewAny', Lead::class);
        $records = $page->getFilteredSortedTableQuery()->where('leads.school_id', $school->id);
        Log::info('Exportação CSV de leads', ['school_id' => $school->id, 'user_id' => auth()->id()]);

        return response()->streamDownload(function () use ($records): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Nome', 'WhatsApp', 'Curso de origem', 'Interesses', 'Cadastro', 'Último acesso', 'Contato autorizado', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'], escape: '');
            foreach ($records->lazy() as $lead) {
                $row = [$lead->name, $lead->whatsapp_normalized, $lead->firstCourse?->title,
                    $lead->interests->pluck('title')->join(', '), $lead->created_at, $lead->last_seen_at, $lead->commercial_contact_allowed ? 'Sim' : 'Não'];
                foreach (CourseTracking::UTM_KEYS as $key) {
                    $row[] = $lead->attribution[$key] ?? null;
                }
                fputcsv($output, array_map(static function (mixed $value): string {
                    $text = (string) $value;

                    return preg_match('/^(?:[\t\r\n]|[\s\x{FEFF}]*[=+@-])/u', $text) ? "'".$text : $text;
                }, $row), escape: '');
            }
            fclose($output);
        }, 'leads.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function getPages(): array
    {
        return ['index' => ListLeads::route('/')];
    }
}
