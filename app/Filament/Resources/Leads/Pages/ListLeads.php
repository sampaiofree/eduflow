<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Enrollment;
use App\Services\SchoolContext;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    public function accessDeliveryAction(): Action
    {
        return Action::make('accessDelivery')->modal()->modalHeading('Resultado do reenvio')
            ->modalWidth('md')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(fn (array $arguments): View => $this->accessDeliveryContent($arguments));
    }

    /** @param array{enrollment_id?: int|string, events?: array{email?: string, chait?: string}} $arguments */
    private function accessDeliveryContent(array $arguments): View
    {
        $school = app(SchoolContext::class)->requireCurrent();
        $enrollment = Enrollment::where('school_id', $school->id)->with(['lead', 'course', 'plan'])
            ->findOrFail((int) ($arguments['enrollment_id'] ?? 0));
        Gate::authorize('view', $enrollment->lead);

        $statuses = ['pending' => ['Agendado', 'gray'], 'sending' => ['Em envio', 'primary'],
            'accepted' => ['Aceito pelo provedor', 'success'], 'attention' => ['Requer atenção', 'warning'],
            'failed' => ['Falhou', 'danger'], 'skipped' => ['Não enviado', 'gray']];
        $results = [];
        $pending = false;
        foreach (['email' => 'E-mail', 'chait' => 'WhatsApp via Chait'] as $channel => $label) {
            if (! isset($arguments['events'][$channel])) {
                continue;
            }
            $attempt = $enrollment->delivery[$channel] ?? [];
            $status = $attempt['status'] ?? 'skipped';
            [$message, $color] = $statuses[$status] ?? ['Requer atenção', 'warning'];
            if (($attempt['id'] ?? null) !== $arguments['events'][$channel]) {
                $status = 'replaced';
                $message = 'Substituído por outro envio';
                $color = 'gray';
            } elseif ($status === 'pending' && ($attempt['reason'] ?? null) === 'queue_unavailable') {
                $message = 'Falha ao agendar; aguardando nova tentativa';
                $color = 'warning';
            }
            $pending = $pending || in_array($status, ['pending', 'sending'], true);
            $results[] = ['label' => $label, 'message' => $message, 'color' => $color];
        }

        return view('filament.access-delivery', compact('enrollment', 'results', 'pending'));
    }

    public function selectedCourseId(): ?int
    {
        $courseId = $this->getTableFilterState('course')['value'] ?? null;

        return filled($courseId) ? (int) $courseId : null;
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos'),
            'free' => Tab::make('Leads gratuitos')->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereDoesntHave('enrollments', fn (Builder $enrollments): Builder => LeadResource::activeEnrollmentsQuery($enrollments, $this->selectedCourseId()))),
            'students' => Tab::make('Alunos')->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereHas('enrollments', fn (Builder $enrollments): Builder => LeadResource::activeEnrollmentsQuery($enrollments, $this->selectedCourseId()))),
        ];
    }
}
