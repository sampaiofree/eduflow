<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Models\Certificate;
use App\Models\CertificateFormation;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use App\Services\CertificateShowcase;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseData;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\SchoolCertificateTemplateSettings;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function showcaseCertificate(Course $course, Plan $plan, array $attributes = []): Certificate
{
    return app(CourseRecordWriter::class)->save($course, Certificate::class, array_replace([
        'title' => 'Auxiliar Administrativo', 'hours' => 40, 'status' => 'published',
        'requirements' => 'Concluir a formação.', 'plan_ids' => [$plan->id],
        'model_images' => [['path' => UploadedFile::fake()->image('modelo.png', 1400, 1000)]],
    ], $attributes));
}

test('formations reuse their normalized name only inside the same school and course', function (): void {
    [$course] = managedCourse();
    $writer = app(CourseRecordWriter::class);
    $formation = $writer->createFormation($course, '  Administração  ');
    $same = $writer->createFormation($course, 'ADMINISTRAÇÃO');
    $anotherCourse = Course::factory()->for($course->school)->create();
    $other = $writer->createFormation($anotherCourse, 'Administração');

    expect($same->id)->toBe($formation->id);
    expect($other->id)->not->toBe($formation->id);
    $this->assertDatabaseHas('certificate_formations', ['id' => $formation->id, 'name' => 'Administração', 'school_id' => $course->school_id, 'course_id' => $course->id]);
    $this->assertDatabaseCount('certificate_formations', 2);
    expect(fn () => $writer->createFormation($course, '  '))->toThrow(ValidationException::class);
    $this->actingAs(User::factory()->create());
    expect(fn () => $writer->createFormation($course, 'Informática'))->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('certificate_formations', 2);
});

test('a certificate cannot use a formation belonging to another course or school', function (bool $sameSchool): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $otherCourse = Course::factory()->create($sameSchool ? ['school_id' => $course->school_id] : []);
    $writer = app(CourseRecordWriter::class);
    $formation = $writer->createFormation($otherCourse, 'Administração');
    $plan = Plan::factory()->for($course)->active()->create();

    expect(fn () => showcaseCertificate($course, $plan, ['formation_id' => $formation->id]))
        ->toThrow(ValidationException::class, 'Selecione uma formação desta escola e curso.');
    $this->assertDatabaseCount('certificates', 0);
})->with(['another course' => true, 'another school' => false]);

test('the showcase groups by formation id and distinguishes options with identical hours', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'price_cents' => 4990]);
    $course->update(['recommended_plan_id' => $plan->id]);
    $formation = app(CourseRecordWriter::class)->createFormation($course, 'Administração');
    $first = showcaseCertificate($course, $plan, ['formation_id' => $formation->id, 'title' => 'Rotinas administrativas', 'sort_order' => 2]);
    $second = showcaseCertificate($course, $plan, ['formation_id' => $formation->id, 'title' => 'Gestão de pessoas', 'sort_order' => 1]);
    showcaseCertificate($course, $plan, ['title' => 'Administração', 'sort_order' => 3]);
    showcaseCertificate($course, $plan, ['title' => 'Administração', 'sort_order' => 4]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['40 horas — Rotinas administrativas', '40 horas — Gestão de pessoas', 'R$ 49,90', 'Recomendado', 'Ver todos os planos'])
        ->assertSee('#plano-'.$plan->id, false)->assertDontSee('data-event="checkout_click"', false)
        ->assertDontSee('aria-label="Oferta do curso"', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group]'))->toHaveCount(3);
    expect($document->querySelectorAll('fieldset'))->toHaveCount(1);
    expect($document->querySelector('[data-certificate-group]')->getAttribute('x-data'))->toContain('['.$second->id.','.$first->id.']');
    expect($document->querySelector('[data-certificate-group] template img[data-full]'))->toBeNull();
    expect($document->querySelectorAll('img[data-full]'))->toHaveCount(3);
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
    $formation = app(CourseRecordWriter::class)->createFormation($course, 'Administração');
    foreach ([20, 40, 120] as $hours) {
        showcaseCertificate($course, $basic, ['formation_id' => $formation->id, 'hours' => $hours, 'template_mode' => 'school_default', 'plan_ids' => [$basic->id, $complete->id]]);
    }
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Rotinas reais', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$basic->id, $complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Gestão adicional', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'draft', 'title' => 'Aula privada', 'plan_ids' => [$complete->id]]);
    $data = app(CourseData::class)->get($course->fresh());
    DB::enableQueryLog();
    DB::flushQueryLog();
    $groups = app(CertificateShowcase::class)->groups($course, $data['certificates'], $data['plans']);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBe(2);
    expect($groups->sole()['options']->first()['curricula'])->toBe([
        ['plan' => 'Profissional', 'text' => 'Rotinas reais'],
        ['plan' => 'Completo', 'text' => "Rotinas reais\nGestão adicional"],
    ]);
    app(CoursePublishing::class)->publish($course);
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Ver conteúdo do certificado', 'Rotinas reais', 'Gestão adicional'])
        ->assertDontSee(['Aula privada', 'https://youtu.be/dQw4w9WgXcQ']);
});

test('manual curriculum is escaped and missing curriculum keeps the real requirements visible', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    showcaseCertificate($course, $plan, ['curriculum_text' => '<script>alert("grade")</script>', 'requirements' => 'Aprovação na avaliação.']);
    showcaseCertificate($course, $plan, ['title' => 'Sem conteúdo', 'requirements' => 'Entregar as atividades.']);
    app(CoursePublishing::class)->publish($course);
    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Aprovação na avaliação.', 'Entregar as atividades.'])
        ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("grade")</script>', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group] details'))->toHaveCount(1);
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

test('the existing certificate editor accepts a formation without a separate management screen', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $plan);
    $formation = app(CourseRecordWriter::class)->createFormation($course, 'Administração');
    setAdminPanel();
    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('edit', $certificate, data: ['formation_id' => $formation->id])
        ->assertHasNoTableActionErrors();
    expect($certificate->fresh()->formation_id)->toBe($formation->id);
});

test('duplicating a course creates independent formations and preserves its certificate groups', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $formation = app(CourseRecordWriter::class)->createFormation($course, 'Administração');
    showcaseCertificate($course, $plan, ['formation_id' => $formation->id, 'hours' => 40]);
    showcaseCertificate($course, $plan, ['formation_id' => $formation->id, 'hours' => 120]);
    showcaseCertificate($course, $plan, ['title' => 'Certificado avulso']);

    $copy = app(CourseDuplication::class)->duplicate($course);
    $grouped = $copy->certificates()->whereNotNull('formation_id')->get();
    expect($grouped)->toHaveCount(2);
    expect($grouped->pluck('formation_id')->unique())->toHaveCount(1);
    expect($grouped->first()->formation_id)->not->toBe($formation->id);
    expect($grouped->first()->formation->only(['name', 'school_id', 'course_id']))
        ->toBe(['name' => 'Administração', 'school_id' => $course->school_id, 'course_id' => $copy->id]);
    expect($copy->certificates()->whereNull('formation_id')->count())->toBe(1);
});

test('a formation can be created inline and is selected before saving the certificate', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $certificate = showcaseCertificate($course, $plan);
    setAdminPanel();
    $editor = Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('edit', $certificate)
        ->callAction(TestAction::make('createOption')->schemaComponent('formation_id', schema: 'mountedActionSchema0'), data: ['name' => 'Nova formação'])
        ->assertHasNoFormErrors();
    $formation = CertificateFormation::where('course_id', $course->id)->sole();
    $editor->assertTableActionDataSet(['formation_id' => $formation->id])->callMountedTableAction()->assertHasNoTableActionErrors();
    expect($certificate->fresh()->formation_id)->toBe($formation->id);
    expect($formation->school_id)->toBe($course->school_id);
});
