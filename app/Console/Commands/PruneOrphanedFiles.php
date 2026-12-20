<?php

namespace App\Console\Commands;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\IssuedCertificate;
use App\Models\LicensingOffer;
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
                if (! str_starts_with($path, $prefix.'/brand/') && ! str_starts_with($path, $prefix.'/courses/') && ! str_starts_with($path, $prefix.'/certificate-issuance/') && ! str_starts_with($path, $prefix.'/.connection-test/')) {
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
        $certificateImageColumns = ['model_image_path', 'template_front_path', 'template_back_path'];
        for ($position = 0; $position < Certificate::MAX_MODEL_IMAGES; $position++) {
            $certificateImageColumns[] = "model_images->[{$position}]->path";
            $certificateImageColumns[] = "model_images->[{$position}]->thumbnail";
        }

        $testimonialPhotos = array_map(fn (int $index): string => "presentation_testimonials->[{$index}]->photo", range(0, 19));

        return School::whereKey($schoolId)->whereAny(['logo_path', 'certificate_template_front_path', 'certificate_template_back_path'], $path)->exists()
            || Course::where('school_id', $schoolId)->whereAny(['cover_path', 'cover_variants->files[0]->path', 'cover_variants->files[1]->path', 'cover_variants->files[2]->path', ...$testimonialPhotos], '=', $path)->exists()
            || LicensingOffer::where('producer_school_id', $schoolId)->where('cover_path', $path)->exists()
            || Content::where('school_id', $schoolId)->where('pdf_path', $path)->exists()
            || ContentPage::where('school_id', $schoolId)->whereAny(['image_path', 'thumbnail_path', 'reading_path'], '=', $path)->exists()
            || Certificate::where('school_id', $schoolId)->whereAny($certificateImageColumns, '=', $path)->exists()
            || IssuedCertificate::where('school_id', $schoolId)->finalized()->whereAny(['front_image_path', 'back_image_path'], '=', $path)->exists();
    }
}
