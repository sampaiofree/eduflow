<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Validation\ValidationException;

class CertificateTemplateResolver
{
    public function configured(School $school): bool
    {
        return $this->ready($this->school($school));
    }

    public function school(School $school): CertificateTemplate
    {
        return new CertificateTemplate($school, $school->certificate_template_front_path, $school->certificate_template_back_path, $school->certificate_layout_map ?? []);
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
        app(CertificateRenderer::class)->validateMap($template->layout_map, (bool) $template->template_back_path, true);
    }
}
