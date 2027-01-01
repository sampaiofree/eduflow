<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\EnrollmentsRelationManager;
use App\Filament\Resources\Leads\RelationManagers\IssuedCertificatesRelationManager;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Services\CourseTracking;
use App\Services\EnrollmentWriter;
use App\Services\LeadDeletion;
use App\Services\LicenseBalance;
use App\Services\PartnerPlatform;
use App\Services\SchoolContext;
use App\Services\SchoolWallet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $pluralModelLabel = 'Leads e alunos';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('leads.school_id', app(SchoolContext::class)->current()?->id ?? 0)
            ->with(['firstCourse', 'interests']);
    }

    public static function table(Table $table): Table
    {
        $school = app(SchoolContext::class)->current();

        return $table->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Buscar por nome, e-mail ou telefone...')
            ->modifyQueryUsing(fn (Builder $query, ListLeads $livewire): Builder => $query
                ->withExists(['enrollments as has_active_enrollment' => fn (Builder $enrollments): Builder => self::activeEnrollmentsQuery($enrollments, $livewire->selectedCourseId())])
                ->with(['enrollments' => fn (HasMany $enrollments): HasMany => $enrollments
                    ->where('enrollments.school_id', $school?->id ?? 0)
                    ->where('status', 'active')->select(['id', 'school_id', 'lead_id', 'course_id', 'plan_id', 'status'])
                    ->when($livewire->selectedCourseId(), fn (Builder $enrollments, int $courseId): Builder => $enrollments->where('course_id', $courseId))
                    ->with(['course', 'plan'])->orderByDesc('id')]))
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(['name', 'email'])->wrap(),
                TextColumn::make('has_active_enrollment')->label('Tipo')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aluno' : 'Lead gratuito')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('whatsapp_normalized')->label('WhatsApp')->searchable(query: fn (Builder $query, string $search): Builder => $query->where('whatsapp_normalized', 'like', '%'.(preg_replace('/\D/', '', $search) ?: 'sem-numero').'%')),
                TextColumn::make('firstCourse.title')->label('Curso de origem'),
                TextColumn::make('interests.title')->label('Interesses')->listWithLineBreaks()->wrap(),
                TextColumn::make('attribution.utm_source')->label('Origem')->placeholder('—'),
                TextColumn::make('attribution.utm_campaign')->label('Campanha')->placeholder('—'),
                TextColumn::make('created_at')->label('Cadastro')->dateTime('d/m/Y H:i'),
                TextColumn::make('last_seen_at')->label('Último acesso')->dateTime('d/m/Y H:i'),
                IconColumn::make('commercial_contact_allowed')->label('Contato autorizado')->boolean(),
            ])->filters([
                SelectFilter::make('course')->label('Curso')
                    ->options(fn (): array => app(SchoolContext::class)->current()?->courses()->orderBy('title')->pluck('title', 'id')->all() ?? [])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                        fn (Builder $leads, $id): Builder => $leads->where(fn (Builder $leads): Builder => $leads
                            ->whereHas('interests', fn (Builder $courses): Builder => $courses->whereKey($id))
                            ->orWhereHas('enrollments', fn (Builder $enrollments): Builder => $enrollments
                                ->where('school_id', $school?->id ?? 0)->where('course_id', $id))))),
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
                Action::make('enrollments')->label('Matrículas')->icon('heroicon-o-academic-cap')->button()->outlined()->size('sm')->color('gray')
                    ->url(fn (Lead $record): string => self::getUrl('view', ['record' => $record])),
                ActionGroup::make([
                    Action::make('whatsapp')->label('Abrir WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->color('gray')->openUrlInNewTab()
                        ->visible(fn (Lead $record): bool => $record->commercial_contact_allowed && Gate::allows('view', $record))
                        ->url(fn (Lead $record): ?string => $record->commercial_contact_allowed && Gate::allows('view', $record)
                            ? 'https://wa.me/'.$record->whatsapp_normalized : null),
                    self::resendAccessAction($school),
                    ActionGroup::make([
                        Action::make('delete')->label('Excluir cadastro')->icon('heroicon-o-trash')->color('danger')
                            ->authorize('delete')->requiresConfirmation()
                            ->modalHeading('Excluir cadastro definitivamente')
                            ->modalDescription(fn (Lead $record): string => 'Excluir '.$record->name.' (+'.$record->whatsapp_normalized.')? Esta ação remove o cadastro de todos os cursos desta escola, mesmo com filtro aplicado: '.$record->enrollments()->count().' matrícula(s), '.$record->issuedCertificates()->count().' certificado(s), interesses e acessos. O aluno perderá o acesso e seus certificados deixarão de ter validação pública. Não é possível desfazer. Os arquivos serão removidos em segundo plano.')
                            ->modalSubmitActionLabel('Excluir definitivamente')->modalCancelActionLabel('Cancelar')
                            ->schema([TextInput::make('confirmation')->label('Digite EXCLUIR para confirmar')->required()->rules(['in:EXCLUIR'])->validationMessages(['in' => 'Digite exatamente EXCLUIR.'])])
                            ->action(function (Lead $record, Action $action): void {
                                try {
                                    app(LeadDeletion::class)->delete($record);
                                } catch (ValidationException $exception) {
                                    Notification::make()->title('Não foi possível excluir')->body($exception->validator->errors()->first())->danger()->send();
                                    $action->halt();
                                } catch (\Throwable $exception) {
                                    report($exception);
                                    Notification::make()->title('Não foi possível concluir a exclusão')->body('Atualize a listagem e tente novamente.')->danger()->send();
                                    $action->halt();
                                }
                                Notification::make()->title('Cadastro excluído')->success()->send();
                            }),
                    ])->dropdown(false),
                ])->label('Mais ações')->icon('heroicon-m-ellipsis-horizontal')->button()->hiddenLabel()->outlined()->size('sm')->color('gray'),
            ])->headerActions([
                self::enrollAction(),
                Action::make('csv')->label('Exportar CSV')->visible(fn (): bool => app(SchoolContext::class)->current() !== null)
                    ->action(fn (ListLeads $livewire): StreamedResponse => self::export($livewire)),
            ])->emptyStateHeading('Nenhum lead ou aluno encontrado');
    }

    public static function activeEnrollmentsQuery(Builder $query, ?int $courseId = null): Builder
    {
        return $query->where('enrollments.school_id', app(SchoolContext::class)->current()?->id ?? 0)
            ->where('status', 'active')
            ->when($courseId, fn (Builder $query): Builder => $query->where('course_id', $courseId));
    }

    private static function resendAccessAction(?School $school): Action
    {
        return Action::make('resendAccess')->label('Reenviar acesso')->icon('heroicon-o-paper-airplane')->color('gray')
            ->visible(fn (Lead $record): bool => $school?->status === 'active'
                && ! app(PartnerPlatform::class)->usesSupport($school) && (bool) $record->has_active_enrollment)
            ->modalHeading('Reenviar acesso')->modalSubmitActionLabel('Reenviar acesso')->modalCancelActionLabel('Cancelar')
            ->modalDescription(fn (Lead $record): string => 'Enviar novamente os dados de acesso para '.$record->name.'? A senha atual será mantida, a menos que você escolha gerar uma nova.')
            ->fillForm(function (Lead $record) use ($school): array {
                $enrollments = $record->enrollments->where('status', 'active');

                return ['enrollment_id' => $enrollments->count() === 1 ? $enrollments->first()->id : null,
                    'channels' => $school ? EnrollmentWriter::availableChannels($school, $record) : [], 'generate_new_password' => false];
            })
            ->schema([
                Checkbox::make('generate_new_password')->label('Gerar nova senha temporária')->default(false)
                    ->helperText('Ao marcar, a senha atual deixará de funcionar e o aluno precisará criar uma senha pessoal.'),
                Select::make('enrollment_id')->label('Matrícula')->required()
                    ->options(fn (Lead $record): array => $record->enrollments->where('status', 'active')
                        ->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->id => $enrollment->course->title.' — '.$enrollment->plan->name.' (#'.$enrollment->id.')'])->all()),
                CheckboxList::make('channels')->label('Enviar por')->options(['email' => 'E-mail', 'chait' => 'WhatsApp via Chait'])
                    ->required()->minItems(1)
                    ->disableOptionWhen(fn (string $value, Lead $record): bool => ! in_array($value,
                        $school ? EnrollmentWriter::availableChannels($school, $record) : [], true))
                    ->descriptions(fn (Lead $record): array => [
                        'email' => ! $school || ! app(PartnerPlatform::class)->emailReady($school) ? 'E-mail não habilitado nesta escola.'
                            : (blank($record->email) ? 'Aluno sem e-mail cadastrado.' : 'Enviar para '.$record->email),
                        'chait' => ! $school || ! app(PartnerPlatform::class)->chaitReady($school) ? 'Chait não habilitado nesta escola.'
                            : (blank($record->whatsapp_normalized) ? 'Aluno sem WhatsApp cadastrado.' : 'Enviar para +'.$record->whatsapp_normalized),
                    ]),
            ])
            ->action(function (Lead $record, array $data, Action $action, ListLeads $livewire): void {
                Gate::authorize('view', $record);
                $enrollment = self::activeEnrollmentsQuery($record->enrollments()->getQuery(), $livewire->selectedCourseId())
                    ->findOrFail($data['enrollment_id']);
                try {
                    app(EnrollmentWriter::class)->resendAccess(auth()->user(), $enrollment, $data['channels'], (bool) ($data['generate_new_password'] ?? false));
                } catch (ValidationException $exception) {
                    Notification::make()->title('Confira o reenvio')->body($exception->validator->errors()->first())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title('Reenvio agendado')->success()->send();
                $delivery = $enrollment->fresh()->delivery;
                $events = [];
                foreach ($data['channels'] as $channel) {
                    $events[$channel] = $delivery[$channel]['id'];
                }
                $livewire->replaceMountedAction('accessDelivery', ['enrollment_id' => $enrollment->id, 'events' => $events]);
            });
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

    private static function enrollmentCourses(): HasMany
    {
        $school = app(SchoolContext::class)->requireCurrent();

        return $school->courses()->publiclyVisible()
            ->whereHas('plans', fn (Builder $plans): Builder => $plans->where('school_id', $school->id)->where('status', 'active'));
    }

    public static function enrollAction(?Course $defaultCourse = null): Action
    {
        return Action::make('enroll')->label('Matricular aluno')
            ->visible(fn (): bool => app(SchoolContext::class)->current()?->status === 'active')
            ->modalDescription('Confira o pagamento e os dados do aluno. A primeira matrícula gera a senha automaticamente. Quem já tem conta mantém a senha atual.')
            ->modalSubmitActionLabel('Confirmar matrícula')
            ->fillForm(function ($record) use ($defaultCourse): array {
                $data = $record instanceof Lead ? ['name' => $record->name, 'email' => $record->email, 'whatsapp' => '+'.$record->whatsapp_normalized] : [];
                if (! $defaultCourse) {
                    $courses = self::enrollmentCourses()->limit(2)->get(['id', 'school_id']);
                    $defaultCourse = $courses->count() === 1 ? $courses->first() : null;
                }
                if ($defaultCourse) {
                    $plans = $defaultCourse->plans()->where('school_id', $defaultCourse->school_id)->where('status', 'active')->limit(2)->pluck('id');
                    $data['course_id'] = $defaultCourse->id;
                    if ($plans->count() === 1) {
                        $data['plan_id'] = $plans->first();
                    }
                }
                $data['command_id'] = (string) Str::ulid();

                return $data;
            })
            ->schema([
                Hidden::make('command_id')->default(fn (): string => (string) Str::ulid()),
                TextInput::make('name')->label('Nome do aluno')->required()->maxLength(255),
                TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255),
                TextInput::make('whatsapp')->label('WhatsApp')->tel()->required()->maxLength(40),
                Select::make('course_id')->label('Curso')->required()->live()
                    ->afterStateUpdated(function ($state, $set): void {
                        $plans = Plan::where('school_id', app(SchoolContext::class)->current()?->id)->where('course_id', $state)->where('status', 'active')->pluck('id');
                        $set('plan_id', $plans->count() === 1 ? $plans->first() : null);
                    })
                    ->options(fn (): array => self::enrollmentCourses()->orderBy('title')->pluck('title', 'id')->all()),
                Select::make('plan_id')->label('Plano')->required()
                    ->options(fn (Get $get): array => Plan::where('school_id', app(SchoolContext::class)->current()?->id)
                        ->where('course_id', $get('course_id'))->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText(function (Get $get): ?string {
                        $course = Course::where('school_id', app(SchoolContext::class)->current()?->id)->find($get('course_id'));
                        if (! $course || ! $course->isLicensed()) {
                            return null;
                        }
                        $licenses = SchoolLicense::whereIn('id', $course->courseLicenses()->select('school_license_id'))->with('offer')->get();

                        if ($course->school->partner_since) {
                            $cost = $licenses->count();
                            $balance = app(SchoolWallet::class)->balance($course->school_id);

                            return 'Esta matrícula usa '.$cost.($cost === 1 ? ' crédito. ' : ' créditos. ').($balance >= $cost ? 'Você ficará com '.($balance - $cost).'.' : 'Faltam '.($cost - $balance).' crédito(s).');
                        }

                        return 'Vai usar 1 crédito de cada licença: '.$licenses->map(fn ($license) => $license->offer->headline.' (saldo '.app(LicenseBalance::class)->available($license).')')->join(', ').'.';
                    }),
            ])
            ->action(function (array $data, Action $action, $record = null): void {
                try {
                    [$enrollment, $password, $channels] = app(EnrollmentWriter::class)->createWithAccess(auth()->user(), $data, $record instanceof Lead ? $record : null);
                } catch (ValidationException $exception) {
                    Notification::make()->title('Confira os dados da matrícula')->body($exception->validator->errors()->first())->danger()->send();
                    $action->halt();
                }
                if ($channels === []) {
                    $school = $enrollment->course->school;
                    $student = $enrollment->lead;
                    $url = rtrim(config('app.url'), '/').route('student.login', $school->slug, absolute: false);
                    $instructions = $password === null ? 'Entre com sua senha atual.' : "Senha: {$password}\n\nSe quiser, altere a senha na área do aluno.";
                    $message = "Sua matrícula em {$enrollment->course->title} foi confirmada pela escola {$school->name}!\n\nAcesse {$url}\nE-mail: {$student->email}\n{$instructions}\nNão compartilhe sua senha.";
                    $action->getLivewire()->dispatch('student-access-ready', phone: $student->whatsapp_normalized, message: $message, firstAccess: $password !== null);

                    return;
                }
                $destinations = collect($channels)->map(fn (string $channel): string => $channel === 'email' ? 'e-mail' : 'WhatsApp')->join(' e ');
                Notification::make()->title('Matrícula confirmada')->success()
                    ->body("Envio dos dados de acesso solicitado por {$destinations}.")->send();
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name')->label('Nome'),
            TextEntry::make('email')->label('E-mail')->placeholder('—'),
            TextEntry::make('whatsapp_normalized')->label('WhatsApp'),
        ]);
    }

    public static function getRelations(): array
    {
        return [EnrollmentsRelationManager::class, IssuedCertificatesRelationManager::class];
    }

    public static function getNavigationGroup(): ?string
    {
        return SchoolResource::partnerSchoolNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return app(SchoolContext::class)->current()?->partner_since ? -4 : parent::getNavigationSort();
    }

    public static function getNavigationLabel(): string
    {
        return app(SchoolContext::class)->current()?->partner_since ? 'Alunos e matrículas' : parent::getNavigationLabel();
    }

    public static function getPages(): array
    {
        return ['index' => ListLeads::route('/'), 'view' => ViewLead::route('/{record}')];
    }
}
