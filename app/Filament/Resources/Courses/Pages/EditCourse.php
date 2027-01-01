<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\LicenseBalance;
use App\Services\LicensingContext;
use App\Services\LicensingSettings;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

class EditCourse extends EditRecord
{
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    #[Locked]
    public bool $applySalesTextsOnSave = false;

    protected ?string $subheading = 'Gerencie os dados, conteúdos e planos deste curso.';

    public function getSubheading(): ?string
    {
        if (app(PartnerPlatform::class)->missingSupport($this->record->school)) {
            return CoursePublishing::SUPPORT_WARNING;
        }
        if (! $this->record->school->partner_since && ! app(CertificateTemplateResolver::class)->configured($this->record->school)) {
            return CoursePublishing::TEMPLATE_WARNING;
        }
        if (app(SchoolCapabilities::class)->exclusive()) {
            if ($this->record->isLicensed()) {
                $origins = $this->record->courseLicenses()->with('schoolLicense.offer')->get()->map(fn ($link): string => $link->schoolLicense->offer->headline)->join(' + ');
                $capacity = app(LicenseBalance::class)->capacity($this->record);

                return 'Licenciado · '.$origins.' · '.($capacity > 0 ? $capacity.' matrículas disponíveis' : 'Sem créditos para novas matrículas. Os alunos mantêm seus acessos.');
            }
            if (app(SchoolCapabilities::class)->isOfficial($this->record->school)) {
                $offer = LicensingOffer::where('source_course_id', $this->record->id)->first();
                $sales = match ($this->record->status) {
                    'published' => 'Publicado', 'archived' => 'Arquivado', default => 'Rascunho'
                };

                $inCatalog = $offer?->catalog_status === 'available' && $this->record->status !== 'archived'
                    && app(LicensingSettings::class)->producerEnabled($this->record->school)
                    && app(PartnerCatalog::class)->items()->where('i.offer_id', $offer->id)->exists();

                return 'Alunos · '.$sales.' | Escolas · '.($inCatalog ? 'Na vitrine' : 'Fora da vitrine');
            }
        }

        return $this->subheading;
    }

    protected function getAllRelationManagers(): array
    {
        return Arr::only(parent::getAllRelationManagers(), $this->activeRelationManager ?? '');
    }

    protected function hasUnsavedDataChangesAlert(): bool
    {
        return blank($this->activeRelationManager);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getCachedRelationManagers() === []
                ? $this->getFormContentComponent()
                : $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach ($data['presentation_testimonials'] ?? [] as $index => $testimonial) {
            $data['presentation_testimonials'][$index] = Arr::only($testimonial, ['name', 'text', 'authorized']) + ['original_index' => $index];
        }

        return $data;
    }

    protected function beforeValidate(): void
    {
        $this->validate([
            'data.presentation_testimonials.*.photo' => 'prohibited',
            'data.presentation_testimonials.*.rating' => 'prohibited',
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if ($this->applySalesTextsOnSave) {
            $data += Course::RECOMMENDED_SALES_TEXTS;
        }

        return app(CourseRecordWriter::class)->updateCourse($record, $data, resetPlanTexts: $this->applySalesTextsOnSave);
    }

    protected function afterSave(): void
    {
        $this->applySalesTextsOnSave = false;
        $previousTitle = $this->record->title;
        $this->record->refresh();
        $this->refreshFormData(['cover_design', 'cover_path', 'presentation_testimonials']);

        if ($this->record->title !== $previousTitle) {
            $this->dispatch('refresh-sidebar');
        }
    }

    protected function getHeaderActions(): array
    {
        $mode = app(SchoolContext::class)->adminMode();
        $publicPageAvailable = fn (): bool => $mode !== 'platform' && $this->record->status === 'published' && ! app(PartnerPlatform::class)->missingSupport($this->record->school);

        return [
            Action::make('supportSettings')->label('Cadastrar WhatsApp')->color('warning')
                ->visible(fn (): bool => app(PartnerPlatform::class)->missingSupport($this->record->school) && auth()->user()->can('update', $this->record->school))
                ->url(fn (): string => SchoolResource::getUrl('edit', ['record' => $this->record->school])),
            Action::make('certificateTemplate')->label('Configurar modelo da escola')->color('warning')
                ->visible(fn (): bool => ! app(CertificateTemplateResolver::class)->configured($this->record->school) && auth()->user()->can('update', $this->record->school))
                ->url(fn (): string => SchoolResource::getUrl('certificate-template', ['record' => $this->record->school])),
            LeadResource::enrollAction($this->record)->visible(fn (): bool => $this->record->isLicensed() && $this->record->status === 'published' && app(LicensingSettings::class)->enabled()),
            Action::make('createManualPlan')->label('Criar plano')->visible(fn (): bool => $this->record->isLicensed() && ! $this->record->plans()->exists())
                ->fillForm(fn (): array => ['name' => 'Plano completo', 'delivery_info' => 'Matrícula pela escola'])
                ->schema([
                    TextInput::make('name')->label('Nome do plano')->required()->maxLength(255),
                    TextInput::make('price')->label('Preço em reais')->prefix('R$')->required()->rules(['regex:/^[0-9]+(?:[.,][0-9]{1,2})?$/']),
                    TextInput::make('certificate_hours')->label('Carga horária do certificado')->integer()->minValue(1)->maxValue(100000)->nullable()
                        ->suffix('horas')->helperText('Deixe em branco para não oferecer certificado.'),
                    TextInput::make('delivery_info')->label('Condições de entrega')->required()->maxLength(10000),
                ])->action(function (array $data): void {
                    abort_unless($this->record->isLicensed(), 403);
                    $parts = explode('.', str_replace(',', '.', $data['price']));
                    $price = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
                    DB::transaction(function () use ($data, $price): void {
                        $writer = app(CourseRecordWriter::class);
                        $plan = $writer->save($this->record, Plan::class, ['name' => $data['name'], 'price_cents' => $price, 'certificate_hours' => $data['certificate_hours'] ?? null, 'checkout_mode' => 'manual', 'delivery_info' => $data['delivery_info'], 'status' => 'inactive']);
                        $paid = $this->record->contents()->where('access_level', 'paid')->pluck('id')->all();
                        if ($paid !== []) {
                            $writer->updateContentPlans($this->record, $paid, [$plan->id]);
                        }
                        $writer->save($this->record, Plan::class, ['status' => 'active'], $plan);
                    });
                    Notification::make()->title('Plano manual criado')->success()->send();
                }),
            Action::make('licensing')->label($mode === 'platform' ? 'Licenciamento' : 'Vitrine e créditos')->visible(fn (): bool => $mode !== 'school' && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $this->record->school) && app(LicensingSettings::class)->producerEnabled($this->record->school) && ! $this->record->isLicensed() && app(LicensingContext::class)->allows(auth()->user(), $this->record->school_id))->url(fn (): string => CourseResource::getUrl('licensing', ['record' => $this->record])),
            Action::make('preview')->label('Prévia')->color('gray')->outlined()->url(fn (): string => route('preview.course', $this->record))->openUrlInNewTab(),
            Action::make('copyPublicLink')->label('Copiar link público')
                ->color('gray')->outlined()
                ->visible($publicPageAvailable)
                ->fillForm(fn (): array => ['url' => route('public.course', [$this->record->school->slug, $this->record->slug])])
                ->schema([TextInput::make('url')->label('Link público')->readOnly()->copyable()])
                ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
            Action::make('public')->label('Abrir página')->color('gray')->outlined()->url(fn (): string => route('public.course', ['school' => $this->record->school->slug, 'course' => $this->record->slug, 'tab' => 'estudar']))->openUrlInNewTab()->visible($publicPageAvailable),
            Action::make('publish')->label('Publicar para alunos')->color('primary')->requiresConfirmation()
                ->modalDescription(fn (): HtmlString => new HtmlString(view('filament.resources.courses.publish-confirmation')->render()))
                ->modalSubmitActionLabel('Publicar curso')
                ->visible(fn (): bool => $mode !== 'platform' && $this->record->status !== 'published')->action(function (): void {
                    app(CoursePublishing::class)->publish($this->record);
                    $this->record->refresh();
                    $this->refreshFormData(['status']);
                    Notification::make()->title('Curso publicado')->success()->send();
                    if (! $this->record->plans()->where('status', 'active')->exists()) {
                        Notification::make()->title('O curso não possui planos ativos')->warning()->send();
                    }
                }),
            Action::make('unpublish')->label('Despublicar')->color('gray')->outlined()->requiresConfirmation()->visible(fn (): bool => $mode !== 'platform' && $this->record->status === 'published')->action(function (): void {
                app(CoursePublishing::class)->changeStatus($this->record, 'draft');
                $this->refreshFormData(['status']);
            }),
            Action::make('duplicate')->label('Duplicar')->color('gray')->outlined()->visible(fn (): bool => ! $this->record->school->partner_since && app(SchoolCapabilities::class)->duplicateCourse(auth()->user(), $this->record))->requiresConfirmation()->action(function (): void {
                $copy = app(CourseDuplication::class)->duplicate($this->record);
                $this->redirect(CourseResource::getUrl('edit', ['record' => $copy]));
            }),
            Action::make('review')->label('Confirmar revisão comercial')->visible(fn (): bool => $this->record->requires_commercial_review)->schema([Toggle::make('reviewed')->label('Conferi os links de checkout e as condições de entrega da cópia.')->accepted()->required()])->action(function (): void {
                Gate::authorize('update', $this->record);
                $this->record->update(['requires_commercial_review' => false, 'meta_pixel_id' => null, 'meta_access_token' => null]);
                Notification::make()->title('Revisão comercial confirmada')->success()->send();
            }),
            Action::make('archive')->label('Arquivar')->color('danger')->outlined()->requiresConfirmation()->visible(fn (): bool => $this->record->status !== 'archived')->action(function (): void {
                app(CoursePublishing::class)->changeStatus($this->record, 'archived');
                $this->refreshFormData(['status']);
            }),
        ];
    }
}
