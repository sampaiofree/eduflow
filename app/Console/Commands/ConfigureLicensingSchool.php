<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\SchoolCapabilities;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ConfigureLicensingSchool extends Command
{
    protected $signature = 'eduflow:configure-licensing-school {school : ID da escola} {--official : Registrar a identidade oficial} {--apply : Confirmar a gravação}';

    protected $description = 'Simula ou aplica a classificação de uma escola para o licenciamento exclusivo';

    public function handle(SchoolCapabilities $capabilities): int
    {
        $school = School::findOrFail($this->argument('school'));
        $apply = (bool) $this->option('apply');
        try {
            if ($this->option('official')) {
                $capabilities->registerOfficial($school, $apply);
            } else {
                $capabilities->classifyLicensed($school, $apply);
            }
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($apply ? 'Configuração registrada.' : 'Simulação aprovada. Use --apply para registrar.');

        return self::SUCCESS;
    }
}
