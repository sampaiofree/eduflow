<?php

namespace App\Filament\Resources\Schools\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Concerns\VerifiesSupportWhatsapp;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\School;
use App\Services\FaqImport;
use App\Services\LicensingSettings;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditSchool extends EditRecord
{
    use ReportsDomainErrors;
    use VerifiesSupportWhatsapp;

    protected static string $resource = SchoolResource::class;

    protected function supportSchool(): School
    {
        return $this->getRecord();
    }

    protected function afterSupportWhatsappConfirmed(): void
    {
        $this->refreshFormData(['whatsapp']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $school = $this->getRecord();
        $data['plan_purchase_notice'] ??= $school->defaultPlanPurchaseNotice();
        $data['faq'] = $school->faq ?? [];
        $data['school_page'] = ($school->school_page ?? []) + ['show_prices' => false, 'show_whatsapp' => true, 'banner' => 'estudos'];
        if ($featured = $data['school_page']['featured_course_ids'] ?? []) {
            $available = $school->showcaseCourses()->whereKey($featured)->pluck('id')->all();
            $data['school_page']['featured_course_ids'] = array_values(array_intersect($featured, $available));
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->refreshFormData(['plan_purchase_notice', 'terms_text', 'privacy_text']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('licensingProducer')->label('Licenciamento piloto')
                ->visible(fn (): bool => app(SchoolContext::class)->adminMode() !== 'school' && Gate::allows('manageLicensingProducer', $this->getRecord()))
                ->fillForm(fn (): array => ['enabled' => $this->getRecord()->licensing_producer_enabled])
                ->schema([
                    Toggle::make('enabled')->label('Habilitar escola como produtora')
                        ->helperText('Autoriza a escola a configurar ofertas de licenciamento quando as operações forem liberadas.')
                        ->rules(['required', 'boolean']),
                ])
                ->action(function (array $data): void {
                    app(LicensingSettings::class)->setProducerEnabled($this->getRecord(), (bool) $data['enabled']);
                    $this->getRecord()->refresh();
                    Notification::make()->title('Permissão de produtora atualizada')->success()->send();
                }),
            Action::make('certificateTemplate')->label('Modelo padrão de certificado')
                ->url(fn (): string => SchoolResource::getUrl('certificate-template', ['record' => $this->getRecord()])),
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
        DB::transaction(function () use ($record, $data): void {
            $school = School::lockForUpdate()->findOrFail($record->getKey());
            if (array_key_exists('plan_purchase_notice', $data)) {
                $data['plan_purchase_notice'] ??= '';
                if ($school->plan_purchase_notice === null && $data['plan_purchase_notice'] === $school->defaultPlanPurchaseNotice()) {
                    unset($data['plan_purchase_notice']);
                }
            }

            unset($data['logo_path']);
            if ($school->requiresIntegrationAccess()) {
                unset($data['whatsapp']);
            }
            $school->fill($data);
            $school->save();
        });

        return $record->refresh();
    }
}
