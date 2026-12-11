<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\School;
use Dom\HTMLDocument;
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
        ->assertSeeText(['Olá, Maria!', '1 curso disponível', 'Administração', 'Acessar curso'])
        ->assertDontSeeText(['Curso em rascunho', 'Matrícula revogada', 'Outra escola', 'Certificados emitidos']);
    $document = HTMLDocument::createFromString($response->getContent());
    $links = $document->querySelectorAll('main a');
    expect($links)->toHaveCount(1);
    expect($links->item(0)->getAttribute('href'))->toBe(route('student.study.course', ['studentSchool' => $course->school->slug, 'course' => $course->slug]));
});

test('finalized certificates remain visible without active courses and disabled certificates offer details', function (): void {
    $enrollment = Enrollment::factory()->create(['status' => 'revoked']);
    $school = $enrollment->course->school;
    $issued = IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id,
        'status' => 'issued', 'issued_at' => now(),
        'certificate_title_snapshot' => 'Certificado de Administração', 'course_title_snapshot' => 'Administração',
    ]);
    $disabled = IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id,
        'status' => 'disabled', 'issued_at' => now()->subDay(),
        'certificate_title_snapshot' => 'Certificado antigo', 'course_title_snapshot' => 'Curso antigo',
    ]);
    IssuedCertificate::factory()->create([
        'enrollment_id' => $enrollment->id, 'certificate_title_snapshot' => 'Ainda em preparação']);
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

    $response->assertOk()->assertSeeText(['Escola Horizonte', 'Acesse sua área do aluno'])
        ->assertSee('--school-primary: #FFF100', false)->assertSee('name="robots" content="noindex"', false)
        ->assertDontSee(route('student.logout', $school->slug));
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('a[href="https://wa.me/5511999999999"]'))->toHaveCount($help ? 1 : 0);
})->with([true, false]);
