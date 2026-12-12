<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Services\CertificateShowcase;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseData;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\SchoolCertificateTemplateSettings;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

function showcaseCertificate(Course $course, Plan $plan, array $attributes = []): Certificate
{
    return app(CourseRecordWriter::class)->save($course, Certificate::class, array_replace([
        'title' => 'Auxiliar Administrativo', 'hours' => 40, 'status' => 'published',
        'requirements' => 'Concluir a formação.', 'plan_ids' => [$plan->id],
        'model_images' => [['path' => UploadedFile::fake()->image('modelo.png', 1400, 1000)]],
    ], $attributes));
}

test('the showcase excludes plans and certificates from other courses and schools', function (bool $sameSchool): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $plan);
    $otherCourse = Course::factory()->create($sameSchool ? ['school_id' => $course->school_id] : []);
    $otherPlan = Plan::factory()->for($otherCourse)->active()->create();
    $otherCertificate = Certificate::factory()->for($otherCourse)->make(['id' => $certificate->id + 1, 'status' => 'published']);
    $otherPlan->setRelation('certificates', collect([$otherCertificate, $certificate]));
    $plan->setRelation('certificates', collect([$certificate, $otherCertificate]));

    $groups = app(CertificateShowcase::class)->options($course, collect([$certificate, $otherCertificate]), collect([$plan, $otherPlan]));

    expect($groups)->toHaveCount(1);
    expect($groups->pluck('certificate.id')->all())->toBe([$certificate->id]);
})->with(['another course' => true, 'another school' => false]);

test('the single showcase labels certificates with identical hours', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'price_cents' => 4990]);
    $course->update(['recommended_plan_id' => $plan->id]);
    $first = showcaseCertificate($course, $plan, ['title' => 'Rotinas administrativas', 'sort_order' => 2]);
    $second = showcaseCertificate($course, $plan, ['title' => 'Gestão de pessoas', 'sort_order' => 1]);
    showcaseCertificate($course, $plan, ['title' => 'Administração', 'sort_order' => 3]);
    showcaseCertificate($course, $plan, ['title' => 'Administração', 'sort_order' => 4]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Rotinas administrativas — 40 horas', 'Gestão de pessoas — 40 horas', 'R$ 49,90', 'Recomendado'])
        ->assertSee('#plano-'.$plan->id, false)->assertDontSee('data-event="checkout_click"', false)
        ->assertDontSee('aria-label="Oferta do curso"', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group]'))->toHaveCount(1);
    expect($document->querySelectorAll('fieldset'))->toHaveCount(1);
    expect($document->querySelector('[data-certificate-group]')->getAttribute('x-data'))->toContain('['.$second->id.','.$first->id.',');
    expect($document->querySelector('[data-certificate-group] template img[data-full]'))->toBeNull();
    expect($document->querySelectorAll('img[data-full]'))->toHaveCount(1);
});

test('the public showcase and preview exclude drafts and certificates without active plans', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    showcaseCertificate($course, $plan, ['title' => 'Disponível']);
    showcaseCertificate($course, $plan, ['title' => 'Rascunho oculto', 'status' => 'draft']);
    $inactive = Plan::factory()->for($course)->active()->create();
    showcaseCertificate($course, $inactive, ['title' => 'Sem oferta ativa']);
    app(CoursePublishing::class)->publish($course);
    app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $inactive);

    foreach ([route('public.course', [$course->school->slug, $course->slug, 'certificados']), route('preview.course', [$course, 'certificados'])] as $url) {
        $this->get($url)->assertOk()->assertSeeText('Disponível')->assertDontSeeText(['Rascunho oculto', 'Sem oferta ativa']);
    }
});

test('standard curricula use each matching plans real published lessons with bounded queries', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $text = ['page' => 'front', 'x' => 0.08, 'width' => 0.65, 'font_ratio' => 0.025, 'align' => 'center', 'color' => '#172033'];
    $school = app(SchoolCertificateTemplateSettings::class)->save($course->school, [
        'template_front_path' => UploadedFile::fake()->image('arte.png', 1400, 1000),
        'reviewed_template' => true,
        'layout_map' => [
            'student_name' => $text + ['y' => 0.2], 'course_certificate_title' => $text + ['y' => 0.4],
            'hours' => $text + ['y' => 0.6],
            'qr_code' => ['page' => 'front', 'x' => 0.76, 'y' => 0.3, 'size' => 0.23],
        ],
    ], app(CertificateTemplateResolver::class)->school($course->school)->revision());
    $course->setRelation('school', $school);
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Profissional']);
    $complete = Plan::factory()->for($course)->active()->create(['name' => 'Completo']);
    foreach ([20, 40, 120] as $hours) {
        showcaseCertificate($course, $basic, ['hours' => $hours, 'template_mode' => 'school_default', 'plan_ids' => [$basic->id, $complete->id]]);
    }
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Rotinas reais', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$basic->id, $complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Gestão adicional', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'draft', 'title' => 'Aula privada', 'plan_ids' => [$complete->id]]);
    $data = app(CourseData::class)->get($course->fresh());
    DB::enableQueryLog();
    DB::flushQueryLog();
    $groups = app(CertificateShowcase::class)->options($course, $data['certificates'], $data['plans']);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBe(1);
    expect($groups)->toHaveCount(3);
    expect($groups->first()['curricula'])->toBe([['plan' => 'Profissional', 'text' => 'Rotinas reais'], ['plan' => 'Completo', 'text' => "Rotinas reais\nGestão adicional"]]);

    app(CoursePublishing::class)->publish($course);
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertDontSeeText(['Ver conteúdo do certificado', 'Rotinas reais', 'Gestão adicional', 'Ver todos os planos'])
        ->assertDontSee(['Aula privada', 'https://youtu.be/dQw4w9WgXcQ']);
});

test('curriculum is hidden while the real requirements remain visible', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    showcaseCertificate($course, $plan, ['curriculum_text' => '<script>alert("grade")</script>', 'requirements' => 'Aprovação na avaliação.']);
    showcaseCertificate($course, $plan, ['title' => 'Sem conteúdo', 'requirements' => 'Entregar as atividades.']);
    app(CoursePublishing::class)->publish($course);
    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Aprovação na avaliação.', 'Entregar as atividades.'])
        ->assertDontSee(['&lt;script&gt;', '<script>alert("grade")</script>'], false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group] details'))->toHaveCount(0);
    expect($document->querySelectorAll('[data-certificate-group] details[open]'))->toHaveCount(0);
});

test('certificate content events validate eligibility and preserve tracking consent', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $plan, ['curriculum_text' => 'Atendimento ao cliente']);
    $draft = showcaseCertificate($course, $plan, ['status' => 'draft']);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.tracking.store', [$course->school->slug, $course->slug]);
    $payload = ['session' => (string) Str::uuid(), 'event_id' => (string) Str::uuid(), 'event_type' => 'certificate_content_view', 'subject' => $certificate->id];
    $this->postJson($url, $payload)->assertNoContent();
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'certificate_content_view', 'subject_id' => $certificate->id, 'course_id' => $course->id]);
    $this->postJson($url, array_replace($payload, ['subject' => $draft->id, 'event_id' => (string) Str::uuid()]))->assertUnprocessable();
    $course->school->update(['tracking_requires_consent' => true]);
    $this->postJson($url, array_replace($payload, ['event_id' => (string) Str::uuid()]))->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 1);
});

test('the certificate editor saves certificates using only plan links', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $plan);
    setAdminPanel();
    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('edit', $certificate, data: ['title' => 'Título atualizado'])
        ->assertHasNoTableActionErrors();
    expect($certificate->fresh()->title)->toBe('Título atualizado');
    expect($certificate->plans()->sole()->id)->toBe($plan->id);
});

test('duplicating a course preserves independent certificates and plan links', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    showcaseCertificate($course, $plan, ['hours' => 40]);
    showcaseCertificate($course, $plan, ['hours' => 120]);

    $copy = app(CourseDuplication::class)->duplicate($course);
    $copiedPlan = $copy->plans()->sole();
    expect($copiedPlan->id)->not->toBe($plan->id);
    expect($copiedPlan->certificates()->pluck('hours')->all())->toBe([40, 120]);
    expect($copiedPlan->certificates()->pluck('certificates.course_id')->unique()->all())->toBe([$copy->id]);
});

test('shared certificates appear once with all matching plans in administrative order', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $first = Plan::factory()->for($course)->active()->create(['sort_order' => 2]);
    $second = Plan::factory()->for($course)->active()->create(['sort_order' => 1]);
    $empty = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $first, ['plan_ids' => [$first->id, $second->id]]);
    $groups = app(CertificateShowcase::class)->options($course, collect([$certificate]), collect([$first, $empty, $second]));

    expect($groups)->toHaveCount(1);
    expect($groups->sole()['certificate']->id)->toBe($certificate->id);
    expect($groups->sole()['plans']->pluck('id')->all())->toBe([$second->id, $first->id]);
});

test('hour choices share one showcase and keep each certificates matching plans', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Profissional']);
    $complete = Plan::factory()->for($course)->active()->create(['name' => 'Completo']);
    $short = showcaseCertificate($course, $basic, ['hours' => 20, 'sort_order' => 1]);
    $long = showcaseCertificate($course, $complete, ['hours' => 120, 'sort_order' => 2, 'plan_ids' => [$basic->id, $complete->id]]);
    $course->update(['recommended_plan_id' => $complete->id]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Escolha a carga horária', '20 horas', '120 horas']);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group]'))->toHaveCount(1);
    expect($document->querySelectorAll('fieldset button'))->toHaveCount(2);
    expect($document->querySelector('fieldset button')->textContent)->not->toContain($short->title);
    $shortOption = $document->querySelector('[data-certificate-option="'.$short->id.'"]');
    $longOption = $document->querySelector('[data-certificate-option="'.$long->id.'"]');
    expect($shortOption->textContent)->toContain('Profissional')->not->toContain('Completo');
    expect($longOption->textContent)->toContain('Profissional', 'Completo');
    expect($longOption->hasAttribute('x-cloak'))->toBeTrue();
    expect($document->querySelectorAll('[data-certificate-footer]'))->toHaveCount(2);
    expect($document->querySelector('[data-certificate-footer="'.$short->id.'"]')->textContent)->toContain('Profissional')->not->toContain('Completo');
    expect($document->querySelector('[data-certificate-footer="'.$long->id.'"]')->hasAttribute('x-cloak'))->toBeTrue();
    expect($document->querySelector('[data-certificate-footer="'.$long->id.'"]')->textContent)->toContain('Completo')->not->toContain('Profissional');
    expect(trim($shortOption->lastElementChild->textContent))->toContain('Requisitos para obtenção', $short->requirements);
    expect(trim($longOption->lastElementChild->textContent))->toContain('Requisitos para obtenção', $long->requirements);
});
