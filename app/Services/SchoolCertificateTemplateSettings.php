<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SchoolCertificateTemplateSettings
{
    public function __construct(private CourseFiles $files, private CertificateTemplateResolver $resolver, private CertificateRenderer $renderer) {}

    /** @param array<int|string, string> $created */
    public function inherit(School $source, School $destination, array &$created): void
    {
        if ($destination->certificate_template_front_path || $destination->certificate_template_back_path || $destination->certificate_layout_map) {
            return;
        }

        $template = $this->resolver->school($source);
        if (! $this->resolver->ready($template)) {
            return;
        }

        $storage = app(SchoolStorage::class);
        $settings = $storage->requireBrand($destination->id);
        $media = app(CertificateMedia::class);
        foreach ($this->renderer->sides($template) as $side) {
            $attribute = 'certificate_template_'.$side.'_path';
            $bytes = $media->read($source, $source->$attribute, 'templates');
            $path = $media->path($destination, 'templates');
            $created[] = $path;
            $media->write($settings, $path, $bytes);
            $destination->$attribute = $path;
        }
        $destination->certificate_layout_map = $template->layout_map;
        $this->renderer->validateConfiguration($destination, $this->resolver->school($destination));
        $destination->save();
    }

    public function inheritForPublication(Course $course): void
    {
        $school = $course->school;
        if (! $school->partner_since || $school->certificate_template_front_path || ! app(LicensedCourseComposition::class)->hasOfficialOrigins($course)) {
            return;
        }

        $source = School::find(app(SchoolCapabilities::class)->officialSchoolId());
        if (! $source || ! $this->resolver->configured($source)) {
            return;
        }

        $storage = app(SchoolStorage::class);
        $settings = $storage->requireBrand($school->id);
        $created = [];
        DB::afterRollBack(static function () use ($storage, $settings, &$created): void {
            if ($created) {
                $storage->deleteUncommitted($settings->school_id, $settings->version, $created);
            }
        });
        $this->inherit($source, $school, $created);
    }

    /** @param array<string, mixed> $data */
    public function save(School $school, array $data, string $revision): School
    {
        Gate::authorize('update', $school);

        return $this->files->withUploads($school, function (callable $store, callable $optimize, callable $storeTemplate) use ($school, $data, $revision): School {
            $school = School::lockForUpdate()->findOrFail($school->id);
            Gate::authorize('update', $school);
            if (! hash_equals($this->resolver->school($school)->revision(), $revision)) {
                throw ValidationException::withMessages(['layout_map' => 'O modelo foi alterado. Reabra a configuração antes de salvar.']);
            }
            $wasReady = $this->resolver->configured($school);
            $map = array_key_exists('layout_map', $data) ? $data['layout_map'] : $school->certificate_layout_map;
            foreach (['front', 'back'] as $side) {
                $key = 'template_'.$side.'_path';
                $attribute = 'certificate_'.$key;
                if (! array_key_exists($key, $data) || $data[$key] === $school->$attribute) {
                    continue;
                }
                if ($data[$key] !== null && ! $data[$key] instanceof UploadedFile) {
                    throw ValidationException::withMessages([$key => 'Envie uma imagem para substituir a arte.']);
                }
                if ($data[$key] instanceof UploadedFile && ! ($data['reviewed_template'] ?? false)) {
                    throw ValidationException::withMessages(['reviewed_template' => 'Confirme a revisão da arte e das posições dos campos.']);
                }
                $school->$attribute = $data[$key] === null ? null : $storeTemplate($school, $data[$key]);
            }
            $this->renderer->validateMap($map, (bool) $school->certificate_template_back_path, false);
            $school->certificate_layout_map = $map;
            $template = $this->resolver->school($school);
            $ready = $this->resolver->ready($template);
            if ($wasReady && ! $ready && ($school->courses()->where('status', 'published')->exists()
                || $school->courses()->whereHas('plans.enrollments', fn ($query) => $query->where('status', 'active')->whereNotNull('enrollments.certificate_hours'))->exists())) {
                throw ValidationException::withMessages(['layout_map' => 'Há cursos ou matrículas usando o modelo padrão. Não é permitido excluir ou invalidar sua configuração.']);
            }
            if ($ready) {
                $this->renderer->validateConfiguration($school, $template);
            }
            $school->save();

            return $school;
        });
    }
}
