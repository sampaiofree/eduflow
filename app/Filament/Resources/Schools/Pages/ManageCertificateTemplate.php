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
use Filament\Schemas\Schema;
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
            Section::make('Arte e campos compartilhados')
                ->description($this->getRecord()->partner_since
                    ? 'Personalize o modelo da sua escola. As alterações valem para as próximas emissões de todos os seus cursos. Novas importações preservam sua personalização.'
                    : 'Obrigatório para publicar cursos. Este modelo vale para todas as novas emissões da escola. Os certificados já emitidos permanecem inalterados.')
                ->schema([
                    $this->upload('front', 'Arte da frente'),
                    $this->upload('back', 'Arte do verso (opcional)'),
                    Checkbox::make('reviewed_template')->label('Ao substituir a arte, conferi sua proporção e revisei as posições dos campos.'),
                    ViewField::make('layout_map')->label('Mapeamento')->default([])->view('filament.resources.courses.certificate-layout')->columnSpanFull(),
                ]),
        ]);
    }

    private function upload(string $side, string $label): FileUpload
    {
        $attribute = 'certificate_template_'.$side.'_path';

        return FileUpload::make('template_'.$side.'_path')->label($label)->image()->acceptedFileTypes(CertificateMedia::TEMPLATE_MIMES)
            ->helperText('Salve a arte para abrir o editor. Revise o mapa ao substituir a imagem.')
            ->storeFiles(false)->fetchFileInformation(false)->maxSize(config('eduflow.image_max_kb'))->saved()
            ->disabled(fn (): bool => ! app(SchoolStorage::class)->brand($this->getRecord()->id))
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
            Notification::make()->title($this->ready ? 'Modelo pronto para uso' : 'Configuração salva — modelo incompleto')->success()->send();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('data.'.($field === 'file' ? 'layout_map' : $field), $messages[0]);
            }
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('deleteTemplate')->label('Excluir modelo')->color('danger')->requiresConfirmation()
            ->action(function (): void {
                app(SchoolCertificateTemplateSettings::class)->save($this->getRecord(), [
                    'template_front_path' => null, 'template_back_path' => null, 'layout_map' => [],
                ], $this->revision);
                $this->loadConfiguration();
                Notification::make()->title('Modelo excluído')->success()->send();
            })];
    }
}
