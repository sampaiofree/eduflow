<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\School;
use App\Services\CourseFiles;
use App\Services\FaqImport;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class EditSchool extends EditRecord
{
    use ReportsDomainErrors;

    protected static string $resource = SchoolResource::class;

    private ?bool $applyLayoutsToExisting = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['plan_purchase_notice'] ??= $this->getRecord()->defaultPlanPurchaseNotice();

        return $data;
    }

    protected function afterSave(): void
    {
        $this->refreshFormData(['plan_purchase_notice', 'logo_path', 'terms_text', 'privacy_text']);
    }

    #[Exposed]
    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->authorizeAccess();

        if ($this->applyLayoutsToExisting === null) {
            $layouts = Arr::only($this->data ?? [], array_keys(School::DEFAULT_LAYOUTS));
            if ($layouts !== $this->getRecord()->only(array_keys($layouts))) {
                $this->form->validate();
                $this->mountAction('applyLayouts');

                return;
            }
        }

        parent::save($shouldRedirect, $shouldSendSavedNotification);
    }

    public function applyLayoutsAction(): Action
    {
        return Action::make('applyLayouts')
            ->modalHeading('Aplicar os novos padrões de apresentação')
            ->modalSubmitActionLabel('Salvar')
            ->schema([
                Radio::make('scope')->label('Em quais cursos aplicar?')->options([
                    'all' => 'Todos os cursos',
                    'new' => 'Somente novos cursos',
                ])->descriptions([
                    'all' => 'Substitui as escolhas individuais dos layouts alterados.',
                    'new' => 'Preserva os layouts que os cursos existentes usam hoje.',
                ])->required()->in(['all', 'new']),
            ])
            ->action(function (array $data): void {
                $this->applyLayoutsToExisting = $data['scope'] === 'all';

                try {
                    $this->save();
                } finally {
                    $this->applyLayoutsToExisting = null;
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('certificateTemplate')->label('Modelo padrão de certificado')->url(fn (): string => SchoolResource::getUrl('certificate-template', ['record' => $this->getRecord()])),
            Action::make('faqInstructions')->label('Baixar instruções do FAQ')->action(function () {
                return response()->streamDownload(function (): void {
                    echo "# Instruções para organizar o FAQ\n\nUse ## seguido da pergunta em uma linha. Escreva a resposta nas linhas seguintes. Preserve perguntas, respostas e ordem fornecidas. Não invente conteúdo.\n\n## Como acesso o curso?\nAcesse pelo link recebido.\n";
                }, 'instrucoes-faq.md', ['Content-Type' => 'text/markdown; charset=UTF-8']);
            }),
            Action::make('importFaq')->label('Importar FAQ')->modalHeading('Importar perguntas frequentes')
                ->schema([
                    Textarea::make('markdown')->label('Perguntas em Markdown')->required()->maxLength(100000)->rows(12)
                        ->helperText('Comece cada pergunta com ##. Escreva a resposta abaixo e repita para a próxima pergunta.'),
                ])->action(function (array $data): void {
                    $this->authorizeAccess();
                    $current = array_values($this->data['faq'] ?? []);
                    $result = app(FaqImport::class)->parse($data['markdown'], $current);
                    if (count($current) + count($result['rows']) > 100) {
                        throw ValidationException::withMessages(['markdown' => 'A escola pode ter até 100 perguntas.']);
                    }
                    $this->data['faq'] = [...$current, ...$result['rows']];
                    Notification::make()->title(count($result['rows']).' perguntas adicionadas para revisão')
                        ->body($result['duplicates'] ? 'Perguntas repetidas ignoradas: '.implode(', ', $result['duplicates']) : 'Revise e salve a escola.')
                        ->success()->send();
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(CourseFiles::class)->withUploads($record, function (callable $store) use ($record, $data): void {
            $school = School::lockForUpdate()->findOrFail($record->getKey());
            if (array_key_exists('plan_purchase_notice', $data)) {
                $data['plan_purchase_notice'] ??= '';
                if ($school->plan_purchase_notice === null && $data['plan_purchase_notice'] === $school->defaultPlanPurchaseNotice()) {
                    unset($data['plan_purchase_notice']);
                }
            }

            if (($data['logo_path'] ?? null) instanceof UploadedFile) {
                $data['logo_path'] = $store($data['logo_path'], 'brand');
            }

            $school->fill($data);
            $changedLayouts = array_intersect_key($school->getDirty(), School::DEFAULT_LAYOUTS);

            if ($changedLayouts !== [] && $this->applyLayoutsToExisting === null) {
                throw ValidationException::withMessages(['data.'.array_key_first($changedLayouts) => 'Confirme em quais cursos deseja aplicar os novos padrões.']);
            }

            foreach (array_keys($changedLayouts) as $field) {
                if ($this->applyLayoutsToExisting) {
                    $school->courses()->whereNotNull($field)->update([$field => null]);
                } else {
                    $school->courses()->whereNull($field)->update([$field => $school->getOriginal($field)]);
                }
            }

            $school->save();
        });

        return $record->refresh();
    }
}
