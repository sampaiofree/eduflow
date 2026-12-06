<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Services\CourseAccess;
use App\Services\CourseRecordWriter;
use App\Services\FaqImport;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function showcaseUrl(Course $course, array $parameters = [], string $route = 'public.course'): string
{
    return route($route, ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
}

test('the showcase renders both styles and registration displays using published content', function (string $style, string $display): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'presentation_style' => $style,
        'registration_display' => $display, 'presentation_show_plans' => true, 'registration_required' => true,
        'presentation_benefits' => ['Organize documentos profissionais'],
    ]);
    $video = Content::factory()->for($course)->freeVideo()->create(['title' => 'Aula publicada']);
    Content::factory()->for($course)->create(['type' => 'video', 'title' => 'Aula rascunho']);
    $plan = Plan::factory()->for($course)->active()->create();

    $response = $this->get(showcaseUrl($course))->assertOk()
        ->assertSee('data-presentation="vitrine"', false)
        ->assertSee('data-inline="'.($display === 'inline' ? 'yes' : 'no').'"', false)
        ->assertDontSee('Continuar sem cadastro')->assertSee('Organize documentos profissionais')
        ->assertSee($video->title)->assertDontSee('Aula rascunho')->assertDontSee('bottom-navigation');
    $checkout = showcaseUrl($course, ['plan' => $plan->id], 'public.presentation.checkout');
    $response->assertSee($checkout);
    $this->get($checkout)->assertRedirect($plan->checkout_url);
    $this->get(showcaseUrl($course, ['tab' => 'estudar']))->assertRedirect();
})->with([['B', 'inline'], ['B', 'button'], ['C', 'inline'], ['C', 'button']]);

test('mandatory study access checks the exact course and keeps the showcase checkout public', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'registration_required' => true,
        'presentation_show_plans' => true, 'capture_enabled' => true,
    ]);
    $lesson = Content::factory()->for($course)->freeVideo()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    $destination = ['tab' => 'aulas', 'content' => $lesson->id];
    $this->get(showcaseUrl($course, $destination))->assertRedirect(showcaseUrl($course, [
        'tab' => 'apresentacao', 'destino' => 'aulas', 'material' => $lesson->id,
    ]));
    $this->get(showcaseUrl($course))->assertOk()->assertDontSee('Continuar sem cadastro');
    $this->get(showcaseUrl($course, ['plan' => $plan->id], 'public.checkout'))->assertNotFound();
    $this->get(showcaseUrl($course, ['plan' => $plan->id], 'public.presentation.checkout'))->assertRedirect($plan->checkout_url);

    $registration = showcaseUrl($course, route: 'public.registration.store');
    $form = ['name' => 'Visitante', 'whatsapp' => '11999999999', 'session' => (string) Str::uuid()];
    $response = $this->postJson($registration, $form)->assertOk();
    $this->postJson($registration, $form + ['commercial_contact_allowed' => true])->assertOk();
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'registration_success', 'presentation_configuration' => 'vitrine.button.required.plans']);
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'registration_reused']);
    expect(Lead::sole()->commercial_contact_allowed)->toBeFalse();

    $cookie = app(CourseAccess::class)->cookieName($course);
    $token = $response->getCookie($cookie);
    expect($token->isHttpOnly())->toBeTrue();
    $this->withCookie($cookie, $token->getValue())->get(showcaseUrl($course, $destination))->assertOk();
    $this->get(showcaseUrl($course))->assertSee('Continuar estudando');

    $other = Course::factory()->for($course->school)->create([
        'status' => 'published', 'presentation_enabled' => true, 'registration_required' => true,
    ]);
    $this->withCookie(app(CourseAccess::class)->cookieName($other), $token->getValue())
        ->get(showcaseUrl($other, ['tab' => 'aulas']))->assertRedirect();
    DB::table('lead_access_tokens')->where('course_id', $course->id)->update(['revoked_at' => now()]);
    $this->get(showcaseUrl($course, $destination))->assertRedirect();
});

test('an optional showcase leaves public videos open and requests registration for conditioned lessons', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true]);
    $public = Content::factory()->for($course)->freeVideo()->create();
    $restricted = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $this->get(showcaseUrl($course, ['tab' => 'aulas', 'content' => $public->id]))
        ->assertOk()->assertSee('youtube-nocookie.com/embed', false);
    $this->get(showcaseUrl($course, ['tab' => 'aulas', 'content' => $restricted->id]))
        ->assertOk()->assertDontSee('youtube-nocookie.com/embed', false)->assertSee('data-return=', false);
});

test('the editor preserves showcase fields and the preview simulates registration without production effects', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Plan::factory()->for($course)->active()->create();
    Repeater::fake();
    $editor = Livewire::test(EditCourse::class, ['record' => $course->id]);
    $editor->fillForm([
        'presentation_enabled' => true, 'presentation_style' => 'C', 'registration_display' => 'inline',
        'registration_required' => true, 'presentation_show_plans' => true,
        'presentation_benefits' => [['benefit' => 'Formação prática']],
        'presentation_video_url' => 'https://youtu.be/dQw4w9WgXcQ',
    ])->call('save')->assertHasNoFormErrors();
    $this->get(route('preview.course', $course))->assertOk()->assertSee('Formação prática')
        ->assertSee('name="whatsapp"', false)->assertSee('disabled', false)->assertDontSee('data-course-tracking', false);
    $editor->fillForm(['presentation_style' => 'B'])->call('save')->assertHasNoFormErrors();
    expect($course->fresh()->presentation_show_plans)->toBeTrue()
        ->and($course->fresh()->presentation_video_url)->toBe('https://youtu.be/dQw4w9WgXcQ');
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('analytics_events', 0);
});

test('mandatory study access protects the reader and page endpoint while retaining the public media implementation', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published', 'presentation_enabled' => true, 'registration_required' => true]);
    $course->school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $booklet = Content::factory()->for($course)->freeVisual()->create();
    $page = $booklet->pages()->sole();
    $reader = showcaseUrl($course, ['tab' => 'apostilas', 'content' => $booklet->id]);
    $pageUrl = visualPageUrl($course, $booklet, $page);

    $this->get($reader)->assertRedirect();
    $this->get($pageUrl)->assertNotFound();
    $this->get(showcaseUrl($course))->assertOk()->assertDontSee($page->image_path, false);
    $registration = $this->postJson(showcaseUrl($course, route: 'public.registration.store'), [
        'name' => 'Visitante', 'whatsapp' => '11999999999',
    ])->assertOk();
    $cookie = app(CourseAccess::class)->cookieName($course);
    $this->withCookie($cookie, $registration->getCookie($cookie)->getValue());
    $readerResponse = $this->get($reader)->assertOk();
    expect($readerResponse->viewData('materialReader')['pages'][0]['url'])->toBe('https://media.example.test/'.$page->image_path);
    $this->get($pageUrl)->assertOk();
});

test('events retain the configuration shown before an administrator changes it', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true, 'presentation_style' => 'B']);
    Content::factory()->for($course)->freeVideo()->create();
    $response = $this->get(showcaseUrl($course))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $configuration = json_decode($document->getElementsByTagName('body')->item(0)->getAttribute('data-course-tracking'), true);

    $course->update(['presentation_style' => 'C']);
    $event = ['event_id' => (string) Str::uuid(), 'event_type' => 'presentation_view', 'session' => (string) Str::uuid(),
        'surface' => 'presentation', 'configuration_token' => $configuration['configurationToken']];
    $endpoint = showcaseUrl($course, route: 'public.tracking.store');
    $this->postJson($endpoint, $event)->assertNoContent();
    $this->postJson($endpoint, $event)->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 1);
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'presentation_view', 'presentation_configuration' => 'vitrine.button.optional.hidden']);
});

test('the showcase only publishes authorized testimonials and their files', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $photo = UploadedFile::fake()->image('foto.png');
    app(CourseRecordWriter::class)->updateCourse($course, [
        'presentation_enabled' => true,
        'presentation_testimonials' => [
            ['name' => 'Ana', 'text' => 'Depoimento autorizado', 'authorized' => true, 'photo' => $photo],
            ['name' => 'João', 'text' => 'Depoimento reservado', 'authorized' => false],
        ],
    ]);
    $course->refresh()->update(['status' => 'published']);
    $this->get(showcaseUrl($course))->assertOk()->assertSee('Depoimento autorizado')->assertDontSee('Depoimento reservado');
    $asset = showcaseUrl($course, ['kind' => 'testimonial', 'id' => 0], 'public.asset');
    $this->get($asset)->assertRedirect();

    $testimonials = $course->presentation_testimonials;
    $testimonials[0]['authorized'] = false;
    $course->update(['presentation_testimonials' => $testimonials]);
    $this->get($asset)->assertNotFound();
});

test('the optional showcase reuses the study links and hides its registration form', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true, 'capture_enabled' => true]);
    $public = Content::factory()->for($course)->freeVideo()->create();
    $reserved = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $response = $this->get(showcaseUrl($course))->assertOk()
        ->assertDontSee('id="course-registration"', false)
        ->assertDontSee('Continuar sem cadastro')
        ->assertSee(showcaseUrl($course, ['tab' => 'aulas', 'content' => $public->id]))
        ->assertSee(showcaseUrl($course, ['tab' => 'aulas', 'content' => $reserved->id]));
    $this->get(showcaseUrl($course, ['tab' => 'aulas', 'content' => $reserved->id]))
        ->assertOk()->assertSee('data-register', false);
});

test('school FAQ is ordered isolated and renders markdown safely', function (): void {
    $school = School::factory()->create(['faq' => [
        ['question' => 'Como funciona?', 'answer' => '**Online** <script>alert(1)</script> [link](javascript:alert(1))'],
        ['question' => 'Quando?', 'answer' => 'Hoje'],
    ]]);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'presentation_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create();
    $this->get(showcaseUrl($course))->assertOk()->assertSeeInOrder(['Como funciona?', 'Quando?'])
        ->assertSee('<strong>Online</strong>', false)->assertDontSee('<script>', false)->assertDontSee('javascript:', false);
    $other = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true]);
    Content::factory()->for($other)->freeVideo()->create();
    $this->get(showcaseUrl($other))->assertDontSee('Como funciona?');
});

test('FAQ markdown import preserves answers and skips duplicates', function (): void {
    $result = app(FaqImport::class)->parse("## Horário?\nPrimeiro parágrafo.\n\n- Item\n\n## Existente?\nResposta",
        [['question' => 'Existente?', 'answer' => 'Anterior']]);
    expect($result['rows'])->toBe([['question' => 'Horário?', 'answer' => "Primeiro parágrafo.\n\n- Item"]])
        ->and($result['duplicates'])->toBe(['Existente?']);
    expect(fn () => app(FaqImport::class)->parse('## Sem resposta'))
        ->toThrow(ValidationException::class);
});

test('school FAQ import adds questions to the editor and saves only on confirmation', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $school = $course->school;
    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->callAction('importFaq', ['markdown' => "## Inscrição?\nGratuita.\n\n## Prazo?\nHoje."])
        ->assertHasNoActionErrors();
    expect($school->fresh()->faq)->toBeNull();
    $editor->call('save')->assertHasNoFormErrors();
    expect($school->fresh()->faq)->toHaveCount(2)
        ->and($school->fresh()->faq[0]['question'])->toBe('Inscrição?');
});

test('a presentation video takes precedence over the cover and learning copy uses saved benefits', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'presentation_style' => 'B',
        'presentation_video_url' => 'https://youtu.be/dQw4w9WgXcQ',
        'learning_title' => 'Objetivos', 'learning_description' => 'Conheça os temas.',
        'presentation_benefits' => ['Organização', 'Comunicação'],
    ]);
    Content::factory()->for($course)->freeVideo()->create();
    $this->get(showcaseUrl($course))->assertOk()
        ->assertSeeInOrder(['youtube-nocookie.com/embed', $course->title, 'Objetivos', 'Conheça os temas.', 'Organização', 'Comunicação'], false)
        ->assertDontSee('class="presentation-hero"', false);
    $course->update(['presentation_video_url' => null, 'presentation_benefits' => []]);
    $this->get(showcaseUrl($course))->assertOk()->assertSee('class="presentation-hero"', false)
        ->assertSee('Objetivos')->assertSee('Conheça os temas.');
    $course->update(['learning_description' => null]);
    $this->get(showcaseUrl($course))->assertOk()
        ->assertDontSee('Objetivos')->assertDontSee('Conheça os temas.');
});
