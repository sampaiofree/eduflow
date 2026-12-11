<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\School;
use Illuminate\Validation\ValidationException;

class CertificateTemplateResolver
{
    public function resolve(Certificate $certificate): CertificateTemplate
    {
        if ($certificate->template_mode === 'school_default') {
            $school = $certificate->relationLoaded('school') ? $certificate->school : School::findOrFail($certificate->school_id);

            abort_unless($school->id === $certificate->school_id, 404);

            return $this->school($school);
        }
        if ($certificate->template_mode !== 'custom') {
            throw ValidationException::withMessages(['template_mode' => 'Selecione um modelo de certificado válido.']);
        }

        $course = $certificate->course;
        abort_unless($course->school_id === $certificate->school_id, 404);

        return new CertificateTemplate($course, $certificate->template_front_path, $certificate->template_back_path, $certificate->layout_map ?? [], 'custom');
    }

    public function school(School $school): CertificateTemplate
    {
        return new CertificateTemplate($school, $school->certificate_template_front_path, $school->certificate_template_back_path, $school->certificate_layout_map ?? [], 'school_default');
    }

    public function ready(CertificateTemplate $template): bool
    {
        try {
            $this->validate($template);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function validate(CertificateTemplate $template): void
    {
        if (! $template->template_front_path) {
            throw ValidationException::withMessages(['layout_map' => 'Envie uma arte para a frente do certificado.']);
        }
        app(CertificateRenderer::class)->validateMap($template->layout_map, (bool) $template->template_back_path, true, $template->mode === 'school_default');
    }
}
