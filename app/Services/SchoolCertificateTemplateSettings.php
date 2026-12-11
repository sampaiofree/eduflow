<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SchoolCertificateTemplateSettings
{
    public function __construct(private CourseFiles $files, private CertificateTemplateResolver $resolver, private CertificateRenderer $renderer) {}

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
            $dependent = Certificate::where('school_id', $school->id)->where('template_mode', 'school_default')->exists();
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
            $this->renderer->validateMap($map, (bool) $school->certificate_template_back_path, false, true);
            $school->certificate_layout_map = $map;
            $template = $this->resolver->school($school);
            $ready = $this->resolver->ready($template);
            if ($dependent && ! $ready) {
                throw ValidationException::withMessages(['layout_map' => 'Há certificados usando o modelo padrão. Não é permitido excluir ou invalidar sua configuração.']);
            }
            if ($ready) {
                $this->renderer->validateConfiguration($school, $template);
            }
            $school->save();

            return $school;
        });
    }
}
