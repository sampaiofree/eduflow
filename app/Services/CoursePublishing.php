<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CoursePublishing
{
    public const string TEMPLATE_WARNING = 'Configure o modelo de certificado da escola antes de publicar o curso.';

    public const string SUPPORT_WARNING = 'Cadastre o WhatsApp de suporte da escola e confirme o código para liberar a página pública. Os alunos precisam dele para receber o acesso e recuperar a senha.';

    private const string PARTNER_TEMPLATE_WARNING = 'O modelo de certificado está indisponível. Revise a arte e os campos em Configurações da escola → Modelo de certificado antes de publicar.';

    public function assertPublishable(Course $course, bool $publishing = false): void
    {
        app(LicensedCourseComposition::class)->assertPublishable($course);
        $course->load(['contents', 'plans', 'school']);
        $active = $course->plans->where('status', 'active');
        $published = $course->contents->where('status', 'published');
        $errors = [];
        if ($course->school->status !== 'active') {
            $errors['school'] = 'Ative a escola antes de publicar o curso.';
        }
        if ($publishing && ! $course->licensing_import_pending && app(PartnerPlatform::class)->missingSupport($course->school)) {
            throw ValidationException::withMessages(['whatsapp' => self::SUPPORT_WARNING]);
        }
        foreach ($active as $plan) {
            app(CourseRecordWriter::class)->validateRecord($plan);
        }
        if ($publishing && ! $course->coverDesign()) {
            app(CourseFiles::class)->validatePath($course->cover_path, $course, 'image');
        }
        if ($course->requires_commercial_review) {
            $errors['review'] = 'Revise e confirme os links de checkout e as condições de entrega da cópia antes de publicar.';
        }
        if ($published->isEmpty() && $active->isEmpty()) {
            $errors['status'] = 'Cadastre ao menos um conteúdo publicado ou plano ativo.';
        }
        if ($published->contains('access_level', 'paid') && $active->isEmpty() && ! $course->school->partner_since) {
            $preparingLicensedPlan = app(LicensedCourseComposition::class)->required($course)
                && $published->where('access_level', 'paid')->every(fn ($content): bool => $content->plans()->where('status', 'inactive')->exists());
            if (! $preparingLicensedPlan && ! $course->plans()->whereHas('enrollments', fn ($query) => $query->where('status', 'active'))->exists()) {
                $errors['plans'] = 'Conteúdo premium publicado exige pelo menos um plano ativo.';
            }
        }
        foreach ($published as $content) {
            if ($publishing && $content->type === 'pdf' && ($content->is_free || $content->material_format === 'images')) {
                app(CourseRecordWriter::class)->validateRecord($content, true);
            }
            if ($content->is_free && $content->type === 'video' && ! app(VideoUrl::class)->embed($content->video_url)) {
                $errors['video_url'] = 'Uma aula gratuita está sem URL de vídeo válida.';
            }
        }
        if ($publishing) {
            $resolver = app(CertificateTemplateResolver::class);
            $template = $resolver->school($course->school);
            if (! $resolver->ready($template)) {
                $errors['certificate_template'] = $course->school->partner_since ? self::PARTNER_TEMPLATE_WARNING : self::TEMPLATE_WARNING;
            } else {
                try {
                    app(CertificateRenderer::class)->validateConfiguration($course->school, $template);
                } catch (MediaUnavailable|ValidationException) {
                    $errors['certificate_template'] = $course->school->partner_since ? self::PARTNER_TEMPLATE_WARNING : 'Não foi possível validar o modelo de certificado. Confira as artes e o armazenamento da escola.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * A importação já bloqueou a escola e o curso na transação. A página pública
     * permanece protegida por CourseAccess até a confirmação do suporte.
     */
    public function publishCatalogImport(Course $course, User $actor): void
    {
        abort_unless($course->licensing_import_pending && $course->status === 'draft' && $course->school->partner_since
            && $actor->canManageSchool($course->school_id), 403);

        if (! app(CertificateTemplateResolver::class)->configured($course->school)) {
            return;
        }

        try {
            $this->assertPublishable($course, true);
        } catch (ValidationException $exception) {
            Log::warning('Publicação automática pendente de revisão', ['course_id' => $course->id, 'fields' => array_keys($exception->errors())]);

            return;
        }

        $this->markPublished($course, $actor->id);
    }

    private function markPublished(Course $course, int $actorId): void
    {
        $course->forceFill(['status' => 'published', 'first_published_at' => $course->first_published_at ?? now()])->save();
        Log::info('Curso publicado', ['course_id' => $course->id, 'school_id' => $course->school_id, 'user_id' => $actorId]);
    }

    public function publish(Course $course): void
    {
        Gate::authorize('update', $course);
        app(SchoolStorage::class)->serialized($course->school_id, function () use ($course): void {
            if (! $course->school->partner_since && app(LicensedCourseComposition::class)->required($course) && ! app(SchoolStorage::class)->settings($course->school_id)) {
                Log::info('Publicação licenciada bloqueada por armazenamento', ['school_id' => $course->school_id, 'course_id' => $course->id]);
            }
            if (! $course->school->partner_since) {
                app(SchoolStorage::class)->requireSettings($course->school_id);
            }
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            try {
                app(SchoolCertificateTemplateSettings::class)->inheritForPublication($locked);
            } catch (MediaUnavailable|ValidationException) {
                throw ValidationException::withMessages(['certificate_template' => self::PARTNER_TEMPLATE_WARNING]);
            }
            $this->assertPublishable($locked, true);
            $this->markPublished($locked, auth()->id());
        });
    }

    public function changeStatus(Course $course, string $status): void
    {
        Gate::authorize('update', $course);
        if (! in_array($status, ['draft', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Status inválido.']);
        }
        $course->update(['status' => $status]);
        Log::info('Status do curso alterado', ['course_id' => $course->id, 'status' => $status, 'user_id' => auth()->id()]);
    }
}
