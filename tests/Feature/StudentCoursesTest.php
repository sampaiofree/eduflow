<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\Module;
use App\Models\Plan;
use App\Models\School;
use App\Services\CourseRecordWriter;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

function signInToCourseLibrary(Enrollment $enrollment, ?string $name = 'Maria Silva'): void
{
    $enrollment->lead->forceFill([
        'name' => $name,
        'email' => 'biblioteca@example.test',
        'password' => Hash::make('SenhaInicial123'),
    ])->save();
    test()->post(route('student.login', $enrollment->course->school->slug), [
        'identifier' => 'biblioteca@example.test', 'password' => 'SenhaInicial123',
    ])->assertRedirect(route('student.courses', $enrollment->course->school->slug));
}

test('the library counts unique published courses from active enrollments in the current school', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'title' => 'Administração']);
    $enrollment = Enrollment::factory()->for($course)->create();
    Enrollment::factory()->for($course)->create(['lead_id' => $enrollment->lead_id]);
    $unpublished = Course::factory()->for($course->school)->create(['title' => 'Curso em rascunho']);
    Enrollment::factory()->for($unpublished)->create(['lead_id' => $enrollment->lead_id]);
    $revoked = Course::factory()->for($course->school)->create(['status' => 'published', 'title' => 'Matrícula revogada']);
    Enrollment::factory()->for($revoked)->create(['lead_id' => $enrollment->lead_id, 'status' => 'revoked']);
    $outside = Course::factory()->create(['status' => 'published', 'title' => 'Outra escola']);
    Enrollment::factory()->for($outside)->create();
    signInToCourseLibrary($enrollment);

    $response = $this->get(route('student.courses', $course->school->slug));

    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeText(['Olá, Maria!', '1 curso disponível', 'Administração', 'Estudar agora'])
        ->assertDontSeeText(['Curso em rascunho', 'Matrícula revogada', 'Outra escola', 'Certificados emitidos']);
    $document = HTMLDocument::createFromString($response->getContent());
    $links = $document->querySelectorAll('main a');
    expect($links)->toHaveCount(1);
    expect($links->item(0)->getAttribute('href'))->toBe(route('student.study.course', ['studentSchool' => $course->school->slug, 'course' => $course->slug]));
});

test('current and legacy certificates remain visible without active courses and disabled certificates offer details', function (): void {
    $enrollment = Enrollment::factory()->create(['status' => 'revoked']);
    $school = $enrollment->course->school;
    $issued = IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id,
        'status' => 'issued', 'issued_at' => now(),
        'certificate_title_snapshot' => 'Certificado de Administração', 'course_title_snapshot' => 'Administração',
    ]);
    $disabled = IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id,
        'primary_record' => null, 'status' => 'disabled', 'issued_at' => now()->subDay(),
        'certificate_title_snapshot' => 'Certificado antigo', 'course_title_snapshot' => 'Curso antigo',
    ]);
    IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id, 'primary_record' => null, 'certificate_title_snapshot' => 'Ainda em preparação']);
    signInToCourseLibrary($enrollment, '');

    $response = $this->get(route('student.courses', $school->slug));

    $response->assertOk()->assertSeeText(['Bem-vindo à sua área de estudos', '0 cursos disponíveis', 'Você ainda não tem cursos disponíveis nesta escola.'])
        ->assertSeeTextInOrder(['Certificados emitidos', 'Certificado de Administração', 'Ver certificado', 'Certificado antigo', 'Desativado — download indisponível', 'Ver detalhes'])
        ->assertDontSeeText('Ainda em preparação')
        ->assertSee(route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id]))
        ->assertSee(route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $disabled->id]));
});

test('student access pages render school identity and help only when configured', function (bool $help): void {
    $school = School::factory()->create(['name' => 'Escola Horizonte', 'primary_color' => '#FFF100', 'whatsapp' => $help ? '5511999999999' : null]);

    $response = $this->get(route('student.login', $school->slug));

    $response->assertOk()->assertSeeText(['Escola Horizonte', 'Acesse sua conta'])
        ->assertSee('--school-primary: #FFF100', false)->assertSee('name="robots" content="noindex"', false)
        ->assertDontSee(route('student.logout', $school->slug));
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('a[href="https://wa.me/5511999999999"]'))->toHaveCount($help ? 1 : 0);
})->with([true, false]);

test('course cards show each acquired plan once and exclude revoked plans and other students', function (): void {
    $course = Course::factory()->create(['status' => 'published']);
    $enrollment = Enrollment::factory()->for($course)->create();
    $enrollment->plan->update(['name' => 'Plano Profissional']);
    Enrollment::factory()->for($course)->create(['lead_id' => $enrollment->lead_id, 'plan_id' => $enrollment->plan_id]);
    $complete = Plan::factory()->for($course)->create(['name' => 'Plano Completo']);
    Enrollment::factory()->for($course)->create(['lead_id' => $enrollment->lead_id, 'plan_id' => $complete->id]);
    $revoked = Plan::factory()->for($course)->create(['name' => 'Plano Revogado']);
    Enrollment::factory()->for($course)->create(['lead_id' => $enrollment->lead_id, 'plan_id' => $revoked->id, 'status' => 'revoked']);
    $other = Enrollment::factory()->for($course)->create();
    $other->plan->update(['name' => 'Plano de outro aluno']);
    signInToCourseLibrary($enrollment);

    $response = $this->get(route('student.courses', $course->school->slug));

    $response->assertOk()->assertSeeText(['Plano Profissional', 'Plano Completo'])
        ->assertDontSeeText(['Plano Revogado', 'Plano de outro aluno']);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('.student-plan-badge'))->toHaveCount(2)
        ->and($document->querySelectorAll('.student-course-card'))->toHaveCount(1);
});

test('course cards use the configured cover and retain a fallback when no cover exists', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    app(CourseRecordWriter::class)->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('capa.png', 600, 300)]);
    $course->update(['status' => 'published']);
    $enrollment = Enrollment::factory()->for($course)->create();
    $withoutCover = Course::factory()->for($course->school)->create(['status' => 'published']);
    Enrollment::factory()->for($withoutCover, 'course')->create(['lead_id' => $enrollment->lead_id]);
    signInToCourseLibrary($enrollment);

    $response = $this->get(route('student.courses', $course->school->slug));

    $response->assertOk()->assertSeeText([$course->title, $withoutCover->title]);
    $document = HTMLDocument::createFromString($response->getContent());
    $images = $document->querySelectorAll('.student-course-cover img');
    expect($images)->toHaveCount(1)
        ->and($images->item(0)->getAttribute('src'))->toBe(route('public.asset', [
            'school' => $course->school->slug, 'course' => $course->slug, 'kind' => 'cover', 'id' => 0,
        ]))
        ->and($document->querySelectorAll('.student-cover-fallback'))->toHaveCount(1)
        ->and($document->querySelector('.student-course-cover .course-art-title')->textContent)->toBe($withoutCover->title);
});

test('library cover totals exclude draft lessons and modules outside the student plan', function (): void {
    $course = Course::factory()->create(['status' => 'published']);
    $enrollment = Enrollment::factory()->for($course)->create();
    $modules = Module::factory()->for($course)->count(2)->create(['type' => 'video']);
    $included = Content::factory()->for($course)->freeVideo()->create(['module_id' => $modules[0]->id, 'access_level' => 'paid']);
    $enrollment->plan->contents()->attach($included, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    Content::factory()->for($course)->freeVideo()->create(['module_id' => $modules[1]->id, 'access_level' => 'paid']);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freeVideo()->create(['status' => 'draft']);
    signInToCourseLibrary($enrollment);

    $this->get(route('student.courses', $course->school->slug))->assertOk()->assertSee('2 aulas  /  1 módulo');
});
