<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\CertificateMedia;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseFiles;
use App\Services\SchoolCertificateTemplateSettings;
use App\Services\SchoolStorage;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ManageCertificateTemplate extends Page
{
    use InteractsWithRecord;
    use ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    protected static ?string $title = 'Modelo padrão de certificado';

    protected string $view = 'filament.resources.schools.pages.manage-certificate-template';

    public ?array $data = [];

    #[Locked]
    public string $revision;

    #[Locked]
    public bool $ready = false;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->loadConfiguration();
    }

    private function loadConfiguration(): void
    {
        Gate::authorize('update', $this->getRecord());
        $this->record = $this->getRecord()->fresh();
        $template = app(CertificateTemplateResolver::class)->school($this->getRecord());
        $this->revision = $template->revision();
        $this->ready = app(CertificateTemplateResolver::class)->ready($template);
        $this->form->fill([
            'template_front_path' => $template->template_front_path,
            'template_back_path' => $template->template_back_path,
            'layout_map' => $template->layout_map,
            'reviewed_template' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(fn (): string => $this->getRecord()->certificate_template_front_path ? 'Trocar imagens do certificado' : 'Escolha a imagem do certificado')
                ->description('Use uma imagem em PNG ou JPG com espaço para os dados do aluno. O verso é opcional.')
                ->collapsed(fn (): bool => filled($this->getRecord()->certificate_template_front_path))
                ->columns(2)
                ->schema([
                    $this->upload('front', 'Frente'),
                    $this->upload('back', 'Verso (opcional)'),
                    Checkbox::make('reviewed_template')->label('Conferi a imagem e o espaço para os dados do aluno.')
                        ->visible(fn (Get $get): bool => $get('template_front_path') instanceof UploadedFile || $get('template_back_path') instanceof UploadedFile)
                        ->columnSpanFull(),
                ]),
            ViewField::make('layout_map')->label('Dados do certificado')->hiddenLabel()->default([])
                ->view('filament.resources.courses.certificate-layout')->columnSpanFull(),
        ]);
    }

    private function upload(string $side, string $label): FileUpload
    {
        $attribute = 'certificate_template_'.$side.'_path';

        return FileUpload::make('template_'.$side.'_path')->label($label)->image()->acceptedFileTypes(CertificateMedia::TEMPLATE_MIMES)
            ->live()
            ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))->saved()
            ->disabled(fn (): bool => ! $this->canCustomize())
            ->getUploadedFileUsing(fn (string $file): ?array => $this->getRecord()->$attribute === $file
                ? ['type' => 'image/png'] + app(CourseFiles::class)->previewFile($file, route('preview.school-certificate.template', [$this->getRecord(), $side])) : null)
            ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => $this->getRecord()->$attribute === $file);
    }

    public function save(): void
    {
        Gate::authorize('update', $this->getRecord());
        try {
            app(SchoolCertificateTemplateSettings::class)->save($this->getRecord(), $this->form->getState(), $this->revision);
            $this->loadConfiguration();
            if ($this->ready) {
                $this->dispatch('certificate-saved');
                Notification::make()->title('Modelo pronto para uso')->success()->send();
            } else {
                Notification::make()->title('Modelo salvo como rascunho')
                    ->body($this->getRecord()->certificate_template_front_path ? 'Agora posicione os dados obrigatórios e salve novamente.' : 'Adicione a imagem da frente para continuar.')
                    ->warning()->send();
            }
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('data.'.($field === 'file' ? 'layout_map' : $field), $messages[0]);
            }
        }
    }

    private function canCustomize(): bool
    {
        return once(fn (): bool => (bool) app(SchoolStorage::class)->brand($this->getRecord()->id));
    }

    /** @return array{canCustomize: bool} */
    protected function getViewData(): array
    {
        return ['canCustomize' => $this->canCustomize()];
    }

    public function deleteTemplateAction(): Action
    {
        return Action::make('deleteTemplate')->label('Excluir modelo')->link()->color('danger')
            ->visible(fn (): bool => filled($this->getRecord()->certificate_template_front_path) || filled($this->getRecord()->certificate_template_back_path))
            ->requiresConfirmation()->modalHeading('Excluir o modelo da escola?')
            ->modalDescription('A exclusão remove as imagens e as posições dos dados em todos os cursos. Os certificados já emitidos permanecem iguais.')
            ->action(function (): void {
                app(SchoolCertificateTemplateSettings::class)->save($this->getRecord(), [
                    'template_front_path' => null, 'template_back_path' => null, 'layout_map' => [],
                ], $this->revision);
                $this->loadConfiguration();
                Notification::make()->title('Modelo excluído')->success()->send();
            });
    }
}
