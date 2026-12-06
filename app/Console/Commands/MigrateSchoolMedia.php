<?php

namespace App\Console\Commands;

use App\Services\MediaMigration;
use App\Services\MediaUnavailable;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MigrateSchoolMedia extends Command
{
    protected $signature = 'eduflow:migrate-media {--apply= : Hash do inventário revisado para autorizar a cópia e os metadados}';

    protected $description = 'Audita e prepara a mídia em um bucket R2 central ainda privado.';

    public function handle(MediaMigration $migration): int
    {
        try {
            $objects = $migration->inspect();
            $hash = $migration->fingerprint($objects);

            if ($this->option('apply') !== null) {
                if (! hash_equals($hash, (string) $this->option('apply'))) {
                    $this->error('O inventário mudou. Revise um novo inventário antes de aplicar.');

                    return self::FAILURE;
                }
                $migration->apply($objects);
                $this->info(count($objects).' arquivos conferidos no destino.');

                return self::SUCCESS;
            }

            foreach ($objects as $path => $object) {
                $this->line(implode(' ', [$path, $object['mime'], $object['size'], $object['sha256']]));
            }
            $this->info(count($objects).' arquivos. Hash do inventário: '.$hash);
        } catch (MediaUnavailable) {
            $this->error(MediaUnavailable::MESSAGE);

            return self::FAILURE;
        } catch (RuntimeException|ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
