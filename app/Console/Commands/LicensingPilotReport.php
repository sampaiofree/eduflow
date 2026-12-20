<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\SchoolLicense;
use App\Services\SchoolCapabilities;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LicensingPilotReport extends Command
{
    protected $signature = 'eduflow:licensing-pilot-report';

    protected $description = 'Apresenta indicadores do piloto por escola e licença, sem dados de alunos';

    public function handle(SchoolCapabilities $capabilities): int
    {
        $official = $capabilities->officialSchoolId();
        if ($official === null) {
            $this->warn('A escola oficial ainda não foi configurada.');

            return self::FAILURE;
        }
        $licenses = SchoolLicense::where('producer_school_id', $official);
        $schoolCount = (clone $licenses)->distinct()->count('licensee_school_id');
        $courses = Course::whereHas('courseLicenses.schoolLicense', fn ($query) => $query->where('producer_school_id', $official));
        $this->line('Escolas com licença: '.$schoolCount);
        $this->line('Escolas com primeira publicação registrada: '.(clone $courses)->whereNotNull('first_published_at')->distinct()->count('school_id'));
        $this->line('Escolas com primeira matrícula: '.(clone $courses)->whereNotNull('first_enrolled_at')->distinct()->count('school_id'));

        $activations = DB::table('license_credit_lots')->join('school_licenses', 'school_licenses.id', '=', 'license_credit_lots.license_id')
            ->where('school_licenses.producer_school_id', $official)->groupBy('school_licenses.licensee_school_id')
            ->selectRaw('school_licenses.licensee_school_id, MIN(license_credit_lots.activated_at) AS activated_at')->pluck('activated_at', 'licensee_school_id');
        $publications = (clone $courses)->whereNotNull('first_published_at')->get(['id', 'school_id', 'first_published_at'])
            ->groupBy('school_id')->map(fn ($items) => $items->min('first_published_at'));
        $this->table(['Escola', 'Minutos até primeira publicação'], $activations->map(fn ($date, $id): array => [$id, isset($publications[$id]) ? round(Carbon::parse($date)->diffInMinutes($publications[$id])) : 'Pendente'])->values()->all());

        $lots = DB::table('license_credit_lots')->whereIn('license_id', (clone $licenses)->select('id'))
            ->groupBy('license_id', 'is_free')->selectRaw('license_id, is_free, COUNT(*) AS lots, SUM(initial_quantity) AS credits')->get();
        $uses = DB::table('license_credit_uses')->join('license_credit_units', 'license_credit_units.id', '=', 'license_credit_uses.unit_id')
            ->join('license_credit_lots', 'license_credit_lots.id', '=', 'license_credit_units.lot_id')->whereIn('license_credit_uses.license_id', (clone $licenses)->select('id'))
            ->groupBy('license_credit_uses.license_id', 'license_credit_lots.is_free')->selectRaw('license_credit_uses.license_id, license_credit_lots.is_free, COUNT(*) AS consumed')->get()
            ->keyBy(fn ($row): string => $row->license_id.':'.$row->is_free);
        $this->table(['Licença', 'Origem', 'Lotes', 'Créditos concedidos', 'Usos'], $lots->map(fn ($row): array => [$row->license_id, $row->is_free ? 'Gratuito' : 'Pago', $row->lots, $row->credits, $uses->get($row->license_id.':'.$row->is_free)?->consumed ?? 0])->all());

        $blocked = DB::table('licensing_imports')->whereIn('school_license_id', (clone $licenses)->select('id'))->where('state', 'failed')
            ->groupBy('failure_code')->selectRaw('failure_code, COUNT(*) AS quantity, COUNT(DISTINCT licensee_school_id) AS schools')->get();
        $this->table(['Falhas de cópia pendentes', 'Operações', 'Escolas'], $blocked->map(fn ($row): array => [$row->failure_code, $row->quantity, $row->schools])->all());

        return self::SUCCESS;
    }
}
