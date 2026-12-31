<?php

use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\Lead;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\SchoolLegalDocuments;
use Dom\HTMLDocument;
use Filament\Schemas\Components\Section;
use Livewire\Livewire;

test('public legal pages show the school details and default text without login', function (string $document, string $title, string $excerpt): void {
    $school = School::factory()->create([
        'name' => 'Escola Horizonte', 'legal_info' => "Horizonte Educação Ltda.\nCNPJ: 12.345.678/0001-90",
        'whatsapp' => '5511999990000',
    ]);
    School::factory()->create(['legal_info' => 'Dados de outra escola']);

    $this->get(route('public.school.'.$document, ['school' => $school->slug]))
        ->assertOk()->assertSee($title)->assertSee('Escola Horizonte')
        ->assertSee('Dados legais do vendedor')->assertSee($school->legal_info)
        ->assertSee('href="https://wa.me/5511999990000"', false)
        ->assertSee($excerpt)->assertDontSee('Dados de outra escola')
        ->assertCookieMissing('eduflow_session');
})->with([
    'terms' => ['terms', 'Termos de Uso', 'A emissão de certificado depende das condições'],
    'privacy' => ['privacy', 'Política de Privacidade', 'O envio de ofertas pelo WhatsApp depende da autorização opcional'],
]);

test('legal pages use the default text when a document is blank and omit missing contact details', function (?string $text): void {
    $school = School::factory()->create(['terms_text' => $text, 'privacy_text' => $text]);

    $this->get(route('public.school.terms', ['school' => $school->slug]))
        ->assertOk()->assertSee(SchoolLegalDocuments::TERMS_TEXT)
        ->assertDontSee('Dados legais do vendedor')->assertDontSee('https://wa.me/', false);
    $this->get(route('public.school.privacy', ['school' => $school->slug]))
        ->assertOk()->assertSee(SchoolLegalDocuments::PRIVACY_TEXT);
})->with([null, '', '   ']);

test('legal pages escape school details and custom text', function (string $document, string $field): void {
    $school = School::factory()->create([
        'name' => 'Escola <script>nome()</script>',
        'legal_info' => '<script>vendedor()</script>',
        $field => "Primeiro parágrafo.\n\n<script>documento()</script>",
    ]);

    $this->get(route('public.school.'.$document, ['school' => $school->slug]))
        ->assertOk()->assertSee($school->name)->assertSee($school->legal_info)->assertSee($school->$field)
        ->assertDontSee('<script>nome()</script>', false)
        ->assertDontSee('<script>vendedor()</script>', false)
        ->assertDontSee('<script>documento()</script>', false);
})->with([['terms', 'terms_text'], ['privacy', 'privacy_text']]);

test('unavailable schools return 404 for legal pages', function (string $document, bool $exists): void {
    $slug = $exists ? School::factory()->create(['status' => 'inactive'])->slug : 'escola-inexistente';

    $this->get(route('public.school.'.$document, ['school' => $slug]))->assertNotFound();
})->with(['terms', 'privacy'])->with([true, false]);

test('course footer and registration use the appropriate destination for each legal link', function (?string $termsUrl, ?string $privacyUrl): void {
    $course = Course::factory()->create(['capture_enabled' => true, 'status' => 'published']);
    $school = $course->school;
    $school->update(['terms_url' => $termsUrl, 'privacy_url' => $privacyUrl]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $expectedTerms = $termsUrl ?? route('public.school.terms', ['school' => $school->slug]);
    $expectedPrivacy = $privacyUrl ?? route('public.school.privacy', ['school' => $school->slug]);

    $response = $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'aulas']))->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $termsLink = $document->querySelector('footer a:first-child');
    $privacyLink = $document->querySelector('footer a:last-child');
    $registrationLink = $document->querySelector('#course-registration a');
    expect($termsLink?->getAttribute('href'))->toBe($expectedTerms);
    expect($privacyLink?->getAttribute('href'))->toBe($expectedPrivacy);
    expect($registrationLink?->getAttribute('href'))->toBe($expectedPrivacy);
    foreach ([$termsLink, $privacyLink, $registrationLink] as $link) {
        expect($link?->getAttribute('target'))->toBe('_blank');
        expect($link?->getAttribute('rel'))->toContain('noopener');
    }
})->with([
    'internal pages' => [null, null],
    'external pages' => ['https://example.test/termos', 'https://example.test/privacidade'],
    'external terms' => ['https://example.test/termos', null],
    'external privacy' => [null, 'https://example.test/privacidade'],
]);

test('legal routes leave a course named legal accessible', function (): void {
    $course = Course::factory()->create(['slug' => 'legal', 'status' => 'published']);
    Content::factory()->for($course)->freeVideo()->create();

    $this->get(route('public.course', ['school' => $course->school->slug, 'course' => 'legal', 'tab' => 'aulas']))
        ->assertOk()->assertSee($course->title);
});

test('school administrators see the default documents and can customize or clear them', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create();
    $otherSchool = School::factory()->create(['terms_text' => 'Termos de outra escola']);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    setAdminPanel();
    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaComponentExists('external-legal-links', checkComponentUsing: fn (Section $section): bool => $section->isCollapsed())
        ->assertFormSet(['terms_text' => SchoolLegalDocuments::TERMS_TEXT, 'privacy_text' => SchoolLegalDocuments::PRIVACY_TEXT]);

    $editor->fillForm(['terms_text' => 'Termos personalizados.', 'privacy_text' => 'Privacidade personalizada.'])
        ->call('save')->assertHasNoFormErrors();

    $this->assertDatabaseHas('schools', ['id' => $school->id, 'terms_text' => 'Termos personalizados.', 'privacy_text' => 'Privacidade personalizada.']);
    $this->get(route('public.school.privacy', ['school' => $school->slug]))->assertOk()->assertSee('Privacidade personalizada.');
    $this->assertDatabaseHas('schools', ['id' => $otherSchool->id, 'terms_text' => 'Termos de outra escola']);

    $editor->fillForm(['terms_text' => '', 'privacy_text' => '   '])->call('save')->assertHasNoFormErrors();

    $this->get(route('public.school.terms', ['school' => $school->slug]))->assertOk()->assertSee(SchoolLegalDocuments::TERMS_TEXT);
    $this->get(route('public.school.privacy', ['school' => $school->slug]))->assertOk()->assertSee(SchoolLegalDocuments::PRIVACY_TEXT);
});

test('new school forms start with editable default documents', function (): void {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();

    Livewire::test(CreateSchool::class)
        ->assertSchemaComponentExists('external-legal-links', checkComponentUsing: fn (Section $section): bool => $section->isCollapsible() && $section->isCollapsed())
        ->assertFormSet(['terms_text' => SchoolLegalDocuments::TERMS_TEXT, 'privacy_text' => SchoolLegalDocuments::PRIVACY_TEXT])
        ->fillForm(['name' => 'Nova Escola', 'slug' => 'nova-escola', 'terms_text' => 'Termos iniciais editados.'])
        ->call('create')->assertHasNoFormErrors();

    $this->assertDatabaseHas('schools', ['slug' => 'nova-escola', 'terms_text' => 'Termos iniciais editados.', 'privacy_text' => SchoolLegalDocuments::PRIVACY_TEXT]);
});

test('school editors see and preserve existing external legal links', function (string $field): void {
    fakeSchoolStorage();
    $url = 'https://example.test/documento';
    $school = School::factory()->create([$field => $url]);
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaComponentExists('external-legal-links', checkComponentUsing: fn (Section $section): bool => ! $section->isCollapsed())
        ->assertFormSet([$field => $url])
        ->call('save')->assertHasNoFormErrors();

    $this->assertDatabaseHas('schools', ['id' => $school->id, $field => $url]);
})->with(['terms_url', 'privacy_url']);

test('school editors reject documents that exceed the supported length', function (string $field): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])->fillForm([$field => str_repeat('a', 10001)])
        ->call('save')->assertHasFormErrors([$field => 'max']);

    $this->assertDatabaseHas('schools', ['id' => $school->id, $field => null]);
})->with(['terms_text', 'privacy_text']);

test('an administrator cannot edit another school legal documents', function (): void {
    $school = School::factory()->create();
    $otherSchool = School::factory()->create(['privacy_text' => 'Política protegida.']);
    $this->actingAs(User::factory()->hasAttached($school)->create());

    $this->get(route('filament.admin.resources.schools.edit', ['record' => $otherSchool]))->assertNotFound();

    $this->assertDatabaseHas('schools', ['id' => $otherSchool->id, 'privacy_text' => 'Política protegida.']);
});

test('registration accepts internal privacy and preserves the notice version recorded for earlier leads', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['capture_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.registration.store', ['school' => $course->school->slug, 'course' => $course->slug]);

    $this->postJson($url, ['name' => 'Primeiro aluno', 'whatsapp' => '11999990001', 'commercial_contact_allowed' => true])->assertOk();

    $firstLead = Lead::where('name', 'Primeiro aluno')->sole();
    $firstVersion = $firstLead->notice_version;
    expect($firstVersion)->toStartWith('v2:');
    $this->assertDatabaseHas('leads', ['id' => $firstLead->id, 'commercial_contact_allowed' => true]);
    $this->get(route('public.school.privacy', ['school' => $course->school->slug]))->assertOk()->assertSee(SchoolLegalDocuments::PRIVACY_TEXT);

    $course->school->update(['privacy_text' => 'Política de privacidade atualizada.']);
    $this->postJson($url, ['name' => 'Segundo aluno', 'whatsapp' => '11999990002', 'commercial_contact_allowed' => true])->assertOk();

    $secondVersion = Lead::where('name', 'Segundo aluno')->sole()->notice_version;
    expect($secondVersion)->toStartWith('v2:')->not->toBe($firstVersion);
    expect($firstLead->fresh()->notice_version)->toBe($firstVersion);
});

test('clearing an external privacy link on a published capture course uses internal privacy for new registrations', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $school->update(['privacy_url' => 'https://example.test/privacidade']);
    $course->update(['capture_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.registration.store', ['school' => $school->slug, 'course' => $course->slug]);

    $this->postJson($url, ['name' => 'Aluno externo', 'whatsapp' => '11999990003', 'commercial_contact_allowed' => true])->assertOk();

    $externalVersion = 'v1:'.hash('sha256', 'https://example.test/privacidade');
    $this->assertDatabaseHas('leads', ['name' => 'Aluno externo', 'notice_version' => $externalVersion]);

    setAdminPanel();
    Livewire::test(EditSchool::class, ['record' => $school->id])->fillForm(['privacy_url' => null])
        ->call('save')->assertHasNoFormErrors();
    $this->postJson($url, ['name' => 'Aluno interno', 'whatsapp' => '11999990004', 'commercial_contact_allowed' => true])->assertOk();

    expect(Lead::where('name', 'Aluno interno')->sole()->notice_version)->toStartWith('v2:');
    $this->assertDatabaseHas('leads', ['name' => 'Aluno externo', 'notice_version' => $externalVersion]);
});
