<?php

namespace App\Console\Commands;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Services\MediaUnavailable;
use App\Services\SchoolStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneOrphanedFiles extends Command
{
    protected $signature = 'eduflow:prune-files {--dry-run : Apenas listar arquivos órfãos}';

    protected $description = 'Remove arquivos R2 sem referência com mais de 24 horas.';

    public function handle(SchoolStorage $storage): int
    {
        $count = 0;
        $failed = false;
        foreach (SchoolStorageSetting::whereNotNull('verified_at')->lazyById() as $settings) {
            try {
                $count += $this->pruneSchool($storage, $settings);
            } catch (MediaUnavailable) {
                $failed = true;
                $this->warn('Armazenamento indisponível para a escola '.$settings->school_id.'.');
                Log::warning('Falha na limpeza de arquivos R2', ['school_id' => $settings->school_id]);
            }
        }

        $this->info($count.' arquivos órfãos '.($this->option('dry-run') ? 'encontrados.' : 'removidos.'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function pruneSchool(SchoolStorage $storage, SchoolStorageSetting $settings): int
    {
        $disk = $storage->disk($settings);
        $prefix = 'schools/'.$settings->school_id;
        $count = 0;
        $cutoff = now()->subDay()->timestamp;
        // Only the application's directories in the dedicated bucket are eligible for cleanup.
        $objects = $disk->getDriver()->listContents($prefix, true);
        $storage->perform(function () use ($storage, $settings, $disk, $prefix, $cutoff, $objects, &$count): void {
            foreach ($objects as $object) {
                if (! $object->isFile() || $object->lastModified() === null || $object->lastModified() > $cutoff) {
                    continue;
                }
                $path = $object->path();
                if (! str_starts_with($path, $prefix.'/brand/') && ! str_starts_with($path, $prefix.'/courses/') && ! str_starts_with($path, $prefix.'/.connection-test/')) {
                    continue;
                }

                $removed = $storage->serialized($settings->school_id, function () use ($settings, $storage, $disk, $path): ?bool {
                    if ($storage->settings($settings->school_id)?->version !== $settings->version) {
                        return null;
                    }
                    if ($this->isReferenced($settings->school_id, $path)) {
                        return false;
                    }
                    if ($this->option('dry-run')) {
                        $this->line($path);

                        return true;
                    }
                    if (! $disk->delete($path)) {
                        throw new MediaUnavailable;
                    }

                    return true;
                });
                if ($removed === null) {
                    break;
                }
                $count += (int) $removed;
            }
        });

        return $count;
    }

    private function isReferenced(int $schoolId, string $path): bool
    {
        $certificateImageColumns = ['model_image_path', ...array_map(
            fn (int $position): string => "model_images->[{$position}]->path",
            range(0, Certificate::MAX_MODEL_IMAGES - 1),
        )];

        return School::whereKey($schoolId)->where('logo_path', $path)->exists()
            || Course::where('school_id', $schoolId)->where('cover_path', $path)->exists()
            || Content::where('school_id', $schoolId)->where('pdf_path', $path)->exists()
            || Certificate::where('school_id', $schoolId)->whereAny($certificateImageColumns, '=', $path)->exists();
    }
}
