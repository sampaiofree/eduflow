<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditCourse extends EditRecord
{
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    protected ?string $subheading = 'Gerencie os dados, conteúdos e planos deste curso.';

    #[Unexposed]
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    #[Unexposed]
    public function getContentTabLabel(): string
    {
        return 'Dados do curso';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(CourseRecordWriter::class)->updateCourse($record, $data);
    }

    protected function afterSave(): void
    {
        $this->record->refresh();
        $this->refreshFormData(['cover_path', 'presentation_testimonials']);
    }

    protected function getHeaderActions(): array
    {
        $publicPageActions = [];
        foreach (Course::HOME_VARIANTS as $variant => $label) {
            $publicPageActions[] = Action::make('public-'.$variant)
                ->label($label)
                ->url(fn (): string => route('public.course', [
                    'school' => $this->record->school->slug,
                    'course' => $this->record->slug,
                    'tab' => $this->record->presentation_enabled ? 'estudar' : null,
                    'inicio' => $variant,
                ]))
                ->openUrlInNewTab();
        }

        return [
            Action::make('preview')->label('Prévia')->color('gray')->outlined()->url(fn (): string => route('preview.course', $this->record))->openUrlInNewTab(),
            Action::make('copyPublicLink')->label('Copiar link público')
                ->color('gray')->outlined()
                ->visible(fn (): bool => $this->record->status === 'published')
                ->fillForm(fn (): array => ['url' => route('public.course', [$this->record->school->slug, $this->record->slug])])
                ->schema([TextInput::make('url')->label('Link público')->readOnly()->copyable()])
                ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
            ActionGroup::make($publicPageActions)
                ->label('Abrir página')
                ->icon(Heroicon::ChevronDown)
                ->iconPosition(IconPosition::After)
                ->button()
                ->color('gray')->outlined()
                ->visible(fn (): bool => $this->record->status === 'published'),
            Action::make('publish')->label('Publicar')->color('primary')->requiresConfirmation()->visible(fn (): bool => $this->record->status !== 'published')->action(function (): void {
                app(CoursePublishing::class)->publish($this->record);
                $this->record->refresh();
                $this->refreshFormData(['status']);
                Notification::make()->title('Curso publicado')->success()->send();
                if (! $this->record->plans()->where('status', 'active')->exists()) {
                    Notification::make()->title('O curso não possui planos ativos')->warning()->send();
                }
            }),
            Action::make('unpublish')->label('Despublicar')->color('gray')->outlined()->requiresConfirmation()->visible(fn (): bool => $this->record->status === 'published')->action(function (): void {
                app(CoursePublishing::class)->changeStatus($this->record, 'draft');
                $this->refreshFormData(['status']);
            }),
            Action::make('duplicate')->label('Duplicar')->color('gray')->outlined()->requiresConfirmation()->action(function (): void {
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
