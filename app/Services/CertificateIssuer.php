<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\Lead;
use App\Models\School;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class CertificateIssuer
{
    public function __construct(private SchoolStorage $storage, private CertificateMedia $media, private CertificateRenderer $renderer, private CertificateTemplateResolver $templates, private CertificateCurriculum $curriculum) {}

    public function reference(Lead $lead, Course $course, Certificate $certificate): ?Enrollment
    {
        return $lead->enrollments()->where('enrollments.school_id', $course->school_id)->where('enrollments.course_id', $course->id)
            ->where('enrollments.status', 'active')->whereExists(fn (QueryBuilder $query): QueryBuilder => $query
            ->selectRaw('1')->from('certificate_plan')->where('certificate_plan.school_id', $course->school_id)
            ->where('certificate_plan.course_id', $course->id)->where('certificate_plan.certificate_id', $certificate->id)
            ->whereColumn('certificate_plan.plan_id', 'enrollments.plan_id'))
            ->addSelect(['eligible_video_count' => $this->curriculum->enrollmentCount($course)])->orderByDesc('eligible_video_count')
            ->with('plan')->oldest('enrollments.created_at')->orderBy('enrollments.id')->first();
    }

    public function record(Lead $lead, Course $course, Certificate $certificate): ?IssuedCertificate
    {
        return $lead->issuedCertificates()->where('school_id', $course->school_id)
            ->where('course_id', $course->id)->where('certificate_id', $certificate->id)->first();
    }

    /** @return array{certificate: Certificate, enrollment: Enrollment, record: IssuedCertificate, start: string, completion: string, revision: string} */
    public function conference(Lead $lead, Course $course, Certificate $certificate): array
    {
        abort_unless($lead->school_id === $course->school_id && $certificate->school_id === $course->school_id
            && $certificate->course_id === $course->id && $certificate->status === 'published', 404);

        abort_if($this->record($lead, $course, $certificate)?->status === 'disabled', 409);
        $enrollment = $this->reference($lead, $course, $certificate) ?? abort(404);
        if (! $this->configured($certificate) || ! $this->storage->brand($course->school_id)) {
            throw ValidationException::withMessages(['certificate' => 'A emissão deste certificado está temporariamente indisponível.']);
        }

        $template = $this->templates->resolve($certificate);
        $curriculum = array_key_exists('curriculum', $template->layout_map)
            ? ($template->mode === 'school_default' ? $this->curriculum->text($course, $enrollment->plan_id) : trim($certificate->curriculum_text ?? ''))
            : null;
        if ($curriculum === '') {
            throw ValidationException::withMessages(['certificate' => 'O conteúdo programático deste certificado está indisponível. Entre em contato com a escola para ajustar a grade.']);
        }
        $issueDate = $this->today();
        $record = $this->record($lead, $course, $certificate) ?? new IssuedCertificate;
        if (! $record->name_changed_once && $record->status === 'draft') {
            $record->student_name = Str::squish($lead->name);
        }
        $start = $record->start_date?->toDateString() ?? $enrollment->created_at->timezone(config('app.timezone'))->toDateString();
        $completion = $record->completion_date?->toDateString() ?? $this->today();
        $revision = hash_hmac('sha256', json_encode([
            $record->status, $record->student_name, $record->name_changed_once, $record->cpf, $record->show_cpf,
            $start, $completion, $record->start_date?->toDateString(), $record->completion_date?->toDateString(),
            $lead->password, $enrollment->id, $enrollment->plan_id, $template->revision(), $curriculum,
            array_key_exists('issue_date', $template->layout_map) ? $issueDate : null,
            $certificate->title, $certificate->hours, $course->title, $course->effectiveCertificateTitle(), $course->school->name,
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('certificate', 'enrollment', 'record', 'start', 'completion', 'revision', 'template', 'curriculum', 'issueDate', 'course');
    }

    public function configured(Certificate $certificate): bool
    {
        return $certificate->issue_enabled && ($certificate->partner_review === null || $certificate->partner_review === $certificate->reviewRevision()) && $this->templates->ready($this->templates->resolve($certificate));
    }

    public function hasAcquiredRight(Course $course, Certificate $certificate): bool
    {
        return $certificate->plans()->wherePivot('school_id', $course->school_id)->wherePivot('course_id', $course->id)
            ->whereHas('enrollments', fn ($query) => $query->where('status', 'active')
                ->where('school_id', $course->school_id)->where('course_id', $course->id))->exists();
    }

    public function save(Lead $lead, Course $course, Certificate $certificate, #[SensitiveParameter] array $input): void
    {
        $data = $this->validatedDates($input);
        $this->changeDraft($lead, $course, $certificate, function (array $state) use ($data): void {
            $record = $state['record'];
            $record->forceFill([
                'start_date' => $record->start_date === null && $data['start_date'] === $state['start'] ? null : $data['start_date'],
                'completion_date' => $record->completion_date === null && $data['completion_date'] === $state['completion'] ? null : $data['completion_date'],
                'show_cpf' => $data['show_cpf'],
                'cpf' => $data['cpf'],
            ])->save();
        });
    }

    public function changeName(Lead $lead, Course $course, Certificate $certificate, #[SensitiveParameter] array $input): void
    {
        $data = Validator::make([
            'student_name' => is_string($input['student_name'] ?? null) ? Str::squish($input['student_name']) : null,
            'name_acknowledged' => $input['name_acknowledged'] ?? null,
        ], [
            'student_name' => ['required', 'string', 'max:255', 'regex:/\p{L}/u', 'not_regex:/[\p{Cc}\p{Cf}]/u'],
            'name_acknowledged' => 'accepted',
        ], [
            'student_name.*' => 'Informe seu nome completo.',
            'name_acknowledged.accepted' => 'Confirme que está ciente da alteração única de nome.',
        ])->validate();

        $this->changeDraft($lead, $course, $certificate, function (array $state) use ($data): void {
            $record = $state['record'];
            if ($record->student_name === $data['student_name']) {
                return;
            }
            if ($record->name_changed_once) {
                throw ValidationException::withMessages(['student_name' => 'O nome deste certificado já foi alterado.']);
            }
            $record->forceFill(['student_name' => $data['student_name'], 'name_changed_once' => true])->save();
        });
    }

    public function studentPreview(Lead $lead, Course $course, Certificate $certificate, string $side): string
    {
        $state = $this->conference($lead, $course, $certificate);
        abort_unless($state['record']->status === 'draft' && in_array($side, $this->renderer->sides($state['template']), true), 404);
        $this->templates->validate($state['template']);

        return $this->render($state, $side, preview: true);
    }

    public function issue(Lead $lead, Course $course, Certificate $certificate, string $revision): IssuedCertificate
    {
        $lock = Cache::lock('certificate-issuance:'.$certificate->id.':'.$lead->id, 120);

        return $lock->block(35, function () use ($lead, $course, $certificate, $revision): IssuedCertificate {
            $state = $this->locked($lead, $course, $certificate, function (Lead $currentLead, Course $currentCourse, Certificate $currentCertificate) use ($revision): array {
                $existing = $this->record($currentLead, $currentCourse, $currentCertificate);
                if ($existing?->status === 'issued') {
                    return ['record' => $existing];
                }

                $state = $this->conference($currentLead, $currentCourse, $currentCertificate);
                $this->assertRevision($state['revision'], $revision);
                $this->validatedDates([
                    'start_date' => $state['start'], 'completion_date' => $state['completion'],
                    'show_cpf' => $state['record']->show_cpf, 'cpf' => $state['record']->cpf,
                ]);
                $this->templates->validate($state['template']);

                return $state + ['course' => $currentCourse, 'settings' => $this->storage->requireBrand($currentCourse->school_id)];
            });
            if ($state['record']->status === 'issued') {
                return $state['record'];
            }

            $record = $state['record'];
            $record->forceFill([
                'school_id' => $course->school_id, 'course_id' => $course->id, 'certificate_id' => $certificate->id, 'lead_id' => $lead->id,
                'verification_token' => bin2hex(random_bytes(32)),
            ]);
            $this->assertVerificationOrigin();
            $paths = [];
            foreach ($this->renderer->sides($state['template']) as $side) {
                $paths[$side] = $this->media->path($course, 'issued');
                $png = $this->render($state, $side, $record->verificationUrl());
                $this->media->write($state['settings'], $paths[$side], $png);
                unset($png);
            }

            return $this->locked($lead, $course, $certificate, function (Lead $currentLead, Course $currentCourse, Certificate $currentCertificate) use ($revision, $record, $paths, $state): IssuedCertificate {
                $existing = $this->record($currentLead, $currentCourse, $currentCertificate);
                if ($existing?->status === 'issued') {
                    return $existing;
                }
                $current = $this->conference($currentLead, $currentCourse, $currentCertificate);
                $this->assertRevision($current['revision'], $revision);
                if ($this->storage->brand($currentCourse->school_id)?->version !== $state['settings']->version) {
                    throw ValidationException::withMessages(['certificate' => 'O armazenamento foi alterado. Confira os dados e tente novamente.']);
                }

                $final = $current['record']->forceFill([
                    'school_id' => $record->school_id, 'course_id' => $record->course_id, 'certificate_id' => $record->certificate_id,
                    'lead_id' => $record->lead_id, 'verification_token' => $record->verification_token,
                    'enrollment_id' => $current['enrollment']->id, 'plan_id' => $current['enrollment']->plan_id,
                    'status' => 'issued', 'start_date' => $current['start'], 'completion_date' => $current['completion'],
                    'school_name_snapshot' => $currentCourse->school->name, 'course_title_snapshot' => $currentCourse->title,
                    'course_certificate_title_snapshot' => $currentCourse->effectiveCertificateTitle(),
                    'curriculum_snapshot' => $current['curriculum'], 'template_mode_snapshot' => $current['template']->mode,
                    'template_revision_snapshot' => $current['template']->revision(),
                    'certificate_title_snapshot' => $currentCertificate->title, 'hours_snapshot' => $currentCertificate->hours,
                    'front_image_path' => $paths['front'], 'back_image_path' => $paths['back'] ?? null, 'issued_at' => now('UTC'),
                ]);
                $final->save();

                Log::info('Certificado emitido', ['school_id' => $final->school_id, 'issued_certificate_id' => $final->id]);

                return $final;
            });
        });
    }

    /** @param array<string, mixed> $state */
    private function render(#[SensitiveParameter] array $state, string $side, ?string $url = null, bool $preview = false): string
    {
        try {
            return $this->renderer->render($state['course'], $state['template'], $side, $this->text($state), $url, $preview, $state['settings'] ?? null);
        } catch (ValidationException $exception) {
            Log::warning('Configuração de certificado impede renderização', [
                'school_id' => $state['course']->school_id, 'certificate_id' => $state['certificate']->id,
                'template_mode' => $state['template']->mode, 'reason' => $exception->errors()['layout_map'][0] ?? 'Confira a configuração do modelo.',
            ]);

            throw ValidationException::withMessages(['certificate' => 'Não foi possível ajustar os dados ao certificado. Entre em contato com a escola para revisar o modelo.']);
        }
    }

    /** @return array<string, ?string> */
    private function text(#[SensitiveParameter] array $state): array
    {
        $record = $state['record'];
        $cpf = $record->show_cpf ? $record->cpf : null;
        if (blank($record->student_name)) {
            throw ValidationException::withMessages(['student_name' => 'Informe o nome do aluno para renderizar o certificado.']);
        }

        return [
            'course_title' => $state['course']->title,
            'course_certificate_title' => $state['course']->effectiveCertificateTitle(),
            'certificate_title' => $state['certificate']->title,
            'hours' => (string) $state['certificate']->hours,
            'issue_date' => Carbon::parse($state['issueDate'])->format('d/m/Y'),
            'curriculum' => $state['curriculum'],
            'student_name' => $record->student_name,
            'cpf' => $cpf ? 'CPF: '.substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9) : null,
            'start_date' => Carbon::parse($state['start'])->format('d/m/Y'),
            'completion_date' => Carbon::parse($state['completion'])->format('d/m/Y'),
        ];
    }

    private function changeDraft(Lead $lead, Course $course, Certificate $certificate, callable $change): void
    {
        $this->locked($lead, $course, $certificate, function (Lead $currentLead, Course $currentCourse, Certificate $currentCertificate) use ($change): void {
            abort_if(in_array($this->record($currentLead, $currentCourse, $currentCertificate)?->status, ['issued', 'disabled'], true), 409);
            $state = $this->conference($currentLead, $currentCourse, $currentCertificate);
            $state['record']->forceFill([
                'school_id' => $currentCourse->school_id, 'course_id' => $currentCourse->id,
                'certificate_id' => $currentCertificate->id, 'lead_id' => $currentLead->id,
            ]);
            $change($state);
        });
    }

    private function locked(Lead $lead, Course $course, Certificate $certificate, callable $callback): mixed
    {
        return $this->storage->serialized($course->school_id, function () use ($lead, $course, $certificate, $callback): mixed {
            $school = School::where('status', 'active')->findOrFail($course->school_id);
            $currentCourse = $school->courses()->publiclyVisible()->lockForUpdate()->findOrFail($course->id)->setRelation('school', $school);
            $currentLead = Lead::where('school_id', $school->id)->lockForUpdate()->findOrFail($lead->id);
            abort_unless(! $currentLead->must_change_password && $currentLead->password
                && hash_equals($currentLead->password, (string) $lead->password), 403);
            $currentCertificate = $currentCourse->certificates()->where('school_id', $school->id)->lockForUpdate()->findOrFail($certificate->id);

            return $callback($currentLead, $currentCourse, $currentCertificate);
        });
    }

    private function assertRevision(string $current, string $submitted): void
    {
        if (! hash_equals($current, $submitted)) {
            throw ValidationException::withMessages(['certificate' => 'Os dados da conferência foram atualizados. Confira novamente antes de emitir.']);
        }
    }

    private function today(): string
    {
        return now(config('app.timezone'))->toDateString();
    }

    /** @return array{start_date: string, completion_date: string, show_cpf: bool, cpf: ?string} */
    private function validatedDates(#[SensitiveParameter] array $input): array
    {
        $data = Validator::make($input, [
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:completion_date'],
            'completion_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:'.$this->today()],
            'show_cpf' => 'sometimes|boolean',
        ], [
            'start_date.*' => 'Informe uma data de início válida e anterior ou igual à conclusão.',
            'completion_date.*' => 'Informe uma data de conclusão válida, até hoje.',
        ])->validate();

        $data['show_cpf'] = (bool) ($data['show_cpf'] ?? false);
        $data['cpf'] = $data['show_cpf'] ? $this->cpf($input['cpf'] ?? null) : null;

        return $data;
    }

    private function cpf(#[SensitiveParameter] mixed $input): string
    {
        $invalid = fn (): ValidationException => ValidationException::withMessages(['cpf' => 'Informe um CPF válido.']);
        if (! is_string($input) || ! preg_match('/\A(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})\z/', $input)) {
            throw $invalid();
        }

        $digits = preg_replace('/\D/', '', $input);
        if (count(array_unique(str_split($digits))) === 1) {
            throw $invalid();
        }
        for ($length = 9; $length <= 10; $length++) {
            $sum = 0;
            for ($index = 0; $index < $length; $index++) {
                $sum += (int) $digits[$index] * ($length + 1 - $index);
            }
            if ((int) $digits[$length] !== ($sum * 10 % 11) % 10) {
                throw $invalid();
            }
        }

        return $digits;
    }

    private function assertVerificationOrigin(): void
    {
        $origin = parse_url(config('app.url'));
        if (app()->isProduction() && (($origin['scheme'] ?? null) !== 'https' || empty($origin['host']))) {
            throw ValidationException::withMessages(['certificate' => 'Configure o domínio HTTPS de verificação antes de emitir.']);
        }
    }
}
