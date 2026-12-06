<?php

namespace App\Console\Commands;

use App\Jobs\DeleteMediaObjects;
use App\Models\School;
use App\Services\MediaReferences;
use App\Services\MediaUnavailable;
use App\Services\SchoolStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneOrphanedFiles extends Command
{
    protected $signature = 'eduflow:prune-files {--dry-run : Apenas listar arquivos órfãos}';

    protected $description = 'Agenda a remoção e o purge de arquivos R2 sem referência com mais de 24 horas.';

    public function handle(SchoolStorage $storage, MediaReferences $references): int
    {
        if (! $storage->ready()) {
            $this->error(SchoolStorage::SETUP_REQUIRED);

            return self::FAILURE;
        }

        $total = 0;
        $failed = false;
        $version = $storage->version();
        $cutoff = now()->subDay()->timestamp;
        foreach (School::select('id')->lazyById() as $school) {
            try {
                $total += $storage->perform(function () use ($storage, $references, $school, $cutoff, $version): int {
                    $candidates = [];
                    foreach ($storage->disk()->getDriver()->listContents('schools/'.$school->id, true) as $object) {
                        if ($object->isFile() && $object->lastModified() !== null && $object->lastModified() <= $cutoff
                            && $references->manages($storage, $school->id, $object->path())) {
                            $candidates[] = $object->path();
                        }
                    }

                    $count = 0;
                    foreach (array_chunk($candidates, 100) as $batch) {
                        $paths = $references->unreferenced($school->id, $batch);
                        $count += count($paths);
                        if ($this->option('dry-run')) {
                            foreach ($paths as $path) {
                                $this->line($path);
                            }
                        } elseif ($paths !== []) {
                            DeleteMediaObjects::dispatch($school->id, $version, $paths);
                        }
                    }

                    return $count;
                });
            } catch (MediaUnavailable) {
                $failed = true;
                $this->warn('Armazenamento indisponível para a escola '.$school->id.'.');
                Log::warning('Falha na limpeza de arquivos R2', ['school_id' => $school->id]);
            }
        }

        $this->info($total.' arquivos órfãos '.($this->option('dry-run') ? 'encontrados.' : 'agendados para remoção.'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
