<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Services\CourseAccess;
use App\Services\CourseFiles;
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

test('the showcase ignores legacy registration displays while rendering published course data', function (string $style, string $display): void {
    fakeSchoolStorage();
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'presentation_style' => $style,
        'registration_display' => $display, 'presentation_show_plans' => true, 'registration_required' => true,
        'presentation_benefits' => ['Organize documentos profissionais'],
        'presentation_description' => 'Apresentação específica da formação.',
    ]);
    $video = Content::factory()->for($course)->freeVideo()->create(['title' => 'Aula publicada']);
    Content::factory()->for($course)->create(['type' => 'video', 'title' => 'Aula rascunho']);
    $plan = Plan::factory()->for($course)->active()->create();
    $plan->update(['certificate_hours' => 40]);

    $response = $this->get(showcaseUrl($course))->assertOk()
        ->assertSee('data-presentation="vitrine"', false)
        ->assertSeeText('Apresentação específica da formação.')
        ->assertDontSee('courseDescription(true)', false)
        ->assertDontSee('data-inline="no"', false)
        ->assertDontSee('Continuar sem cadastro')->assertSee('Organize documentos profissionais')
        ->assertDontSee($video->title)->assertDontSee('Requisitos para obtenção')->assertDontSee('Aula rascunho')->assertDontSee('bottom-navigation')
        ->assertSee('aria-label="Oferta do curso"', false)
        ->assertDontSee(['id="conteudo"', 'id="certificacoes"', 'id="planos"', 'data-presentation-nav'], false);
    $checkout = showcaseUrl($course, ['plan' => $plan->id], 'public.presentation.checkout');
    $response->assertDontSee($checkout);
    $this->get($checkout)->assertRedirect($plan->checkout_url);
    $this->get(showcaseUrl($course, ['tab' => 'estudar']))->assertRedirect();
})->with([['B', 'inline'], ['B', 'button'], ['C', 'inline'], ['C', 'button']]);

test('the showcase retains its commercial bar without bottom navigation', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create();
    Plan::factory()->for($course)->active()->create();

    $this->get(showcaseUrl($course))->assertOk()
        ->assertSee('aria-label="Oferta do curso"', false)
        ->assertSee(showcaseUrl($course, ['tab' => 'planos']))
        ->assertDontSee('bottom-navigation', false);
});

test('the lessons navigation excludes home and retains a link to the showcase', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create();

    $this->get(showcaseUrl($course, ['tab' => 'aulas']))->assertOk()
        ->assertSee('data-course-tab="aulas"', false)
        ->assertDontSee('data-course-tab="apresentacao"', false)
        ->assertSee(showcaseUrl($course, ['tab' => 'apresentacao']));
});

test('the showcase without other sections has no bottom navigation', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true]);

    $this->get(showcaseUrl($course))->assertOk()->assertDontSee('bottom-navigation', false);
});

test('the showcase omits a plan link when study offers are unavailable', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'presentation_show_plans' => true,
        'registration_required' => false, 'capture_enabled' => true, 'offers_visibility' => 'after_register',
    ]);
    Content::factory()->for($course)->freeVideo()->create();
    Plan::factory()->for($course)->active()->create();

    $this->get(showcaseUrl($course))->assertOk()
        ->assertDontSee('bottom-navigation', false)
        ->assertDontSee('data-course-tab="planos"', false);
});

test('the showcase uses the same registration and commercial bars as study pages', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'capture_enabled' => true,
        'offers_visibility' => 'after_register', 'registration_required' => true,
        'presentation_show_plans' => false,
    ]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();

    foreach ([showcaseUrl($course), showcaseUrl($course, ['tab' => 'aulas'])] as $url) {
        $this->get($url)->assertOk()->assertSee('aria-label="Cadastro para liberar materiais"', false)
            ->assertDontSee('aria-label="Oferta do curso"', false);
    }
    $checkout = showcaseUrl($course, ['plan' => $plan->id], 'public.presentation.checkout');
    $this->get($checkout)->assertRedirect($plan->checkout_url);
    $registration = $this->postJson(showcaseUrl($course, route: 'public.registration.store'), [
        'name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true,
    ])->assertOk();
    $cookie = app(CourseAccess::class)->cookieName($course);
    $this->withCookie($cookie, $registration->getCookie($cookie)->getValue());

    foreach ([showcaseUrl($course), showcaseUrl($course, ['tab' => 'aulas'])] as $url) {
        $this->get($url)->assertOk()->assertSee('aria-label="Oferta do curso"', false)
            ->assertDontSee('aria-label="Cadastro para liberar materiais"', false);
    }
    $this->get($checkout)->assertRedirect($plan->checkout_url);
});

test('legacy mandatory registration leaves public lessons and checkout accessible', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true, 'registration_required' => true,
        'presentation_show_plans' => true, 'capture_enabled' => true,
    ]);
    $lesson = Content::factory()->for($course)->freeVideo()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    $destination = ['tab' => 'aulas', 'content' => $lesson->id];
    $this->get(showcaseUrl($course, $destination))->assertOk();
    $this->get(showcaseUrl($course))->assertOk()->assertDontSee('Continuar sem cadastro');
    $this->get(showcaseUrl($course, ['plan' => $plan->id], 'public.checkout'))->assertRedirect($plan->checkout_url);
    $this->get(showcaseUrl($course, ['plan' => $plan->id], 'public.presentation.checkout'))->assertRedirect($plan->checkout_url);

    $registration = showcaseUrl($course, route: 'public.registration.store');
    $form = ['name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true, 'session' => (string) Str::uuid()];
    $response = $this->postJson($registration, $form)->assertOk();
    $this->postJson($registration, $form + ['commercial_contact_allowed' => true])->assertOk();
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'registration_success', 'presentation_configuration' => 'vitrine.shared']);
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'registration_reused']);
    expect(Lead::sole()->commercial_contact_allowed)->toBeTrue();

    $cookie = app(CourseAccess::class)->cookieName($course);
    $token = $response->getCookie($cookie);
    expect($token->isHttpOnly())->toBeTrue();
    $this->withCookie($cookie, $token->getValue())->get(showcaseUrl($course, $destination))->assertOk();
    $this->get(showcaseUrl($course))->assertOk();

    $other = Course::factory()->for($course->school)->create([
        'status' => 'published', 'presentation_enabled' => true, 'registration_required' => true, 'capture_enabled' => true,
    ]);
    $otherLesson = Content::factory()->for($other)->freeVideo()->create(['access_level' => 'registered']);
    $this->withCookie(app(CourseAccess::class)->cookieName($other), $token->getValue())
        ->get(showcaseUrl($other, ['tab' => 'aulas', 'content' => $otherLesson->id]))->assertOk()->assertDontSee('youtube-nocookie.com/embed', false);
    DB::table('lead_access_tokens')->where('course_id', $course->id)->update(['revoked_at' => now()]);
    $this->get(showcaseUrl($course, $destination))->assertOk();
});

test('an optional showcase leaves public videos open and requests registration for conditioned lessons', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true, 'capture_enabled' => true]);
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
        'presentation_enabled' => true, 'presentation_style' => 'C',
        'presentation_benefits' => [['benefit' => 'Formação prática']],
        'presentation_video_url' => 'https://youtu.be/dQw4w9WgXcQ',
    ])->call('save')->assertHasNoFormErrors();
    $this->get(route('preview.course', $course))->assertOk()->assertSee('Formação prática')
        ->assertDontSee('name="whatsapp"', false)->assertDontSee('data-course-tracking', false)
        ->assertDontSee(['id="conteudo"', 'id="certificacoes"', 'id="planos"', 'data-presentation-nav'], false)
        ->assertDontSee('bottom-navigation', false)->assertSee('aria-label="Oferta do curso"', false);
    $course->update(['capture_enabled' => true, 'offers_visibility' => 'after_register']);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $this->get(route('preview.course', ['course' => $course, 'acesso' => 'visitante']))->assertOk()
        ->assertSee('aria-label="Cadastro para liberar materiais"', false)->assertDontSee('bottom-navigation', false);
    $this->get(route('preview.course', ['course' => $course, 'acesso' => 'registrado']))->assertOk()
        ->assertSee('aria-label="Oferta do curso"', false)->assertDontSee('bottom-navigation', false);
    $editor->fillForm(['presentation_style' => 'B'])->call('save')->assertHasNoFormErrors();
    expect($course->fresh()->presentation_video_url)->toBe('https://youtu.be/dQw4w9WgXcQ');
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('analytics_events', 0);
});

test('registered materials protect the reader and page endpoint while retaining the public media implementation', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published', 'presentation_enabled' => true, 'capture_enabled' => true, 'registration_required' => true]);
    $course->school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $booklet = Content::factory()->for($course)->freeVisual()->create(['access_level' => 'registered']);
    $page = $booklet->pages()->sole();
    $reader = showcaseUrl($course, ['tab' => 'apostilas', 'content' => $booklet->id]);
    $pageUrl = visualPageUrl($course, $booklet, $page);

    $this->get($reader)->assertOk()->assertSee('data-register', false);
    $this->get($pageUrl)->assertNotFound();
    $this->get(showcaseUrl($course))->assertOk()->assertDontSee($page->image_path, false);
    $registration = $this->postJson(showcaseUrl($course, route: 'public.registration.store'), [
        'name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true,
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
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'presentation_view', 'presentation_configuration' => 'vitrine.shared']);
});

test('the school and the course only publish authorized messages with a standard icon and no photos or ratings', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $photo = app(CourseFiles::class)->store(UploadedFile::fake()->image('foto.png'), $course, 'testimonials');
    $course->update([
        'presentation_enabled' => true,
        'presentation_testimonials' => [
            ['name' => 'Ana', 'text' => 'Depoimento autorizado', 'authorized' => true, 'photo' => $photo, 'rating' => 4],
            ['name' => 'João', 'text' => 'Depoimento reservado', 'authorized' => false],
        ],
    ]);
    $course->refresh()->update(['status' => 'published']);
    $asset = showcaseUrl($course, ['kind' => 'testimonial', 'id' => 0], 'public.asset');
    foreach ([showcaseUrl($course), route('public.school', $course->school->slug)] as $url) {
        $response = $this->get($url)->assertOk()->assertSeeText(['Ana', 'Depoimento autorizado'])
            ->assertDontSeeText(['Depoimento reservado', '4 de 5'])->assertDontSee($asset)->assertDontSee($photo);
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//figure[blockquote]/figcaption//svg'))->toHaveLength(1)
            ->and($xpath->query('//figure[blockquote]//img'))->toHaveLength(0);
    }
    $this->get($asset)->assertNotFound();

    $testimonials = $course->presentation_testimonials;
    $testimonials[0]['authorized'] = false;
    $course->update(['presentation_testimonials' => $testimonials]);
    $this->get($asset)->assertNotFound();
});

test('the course editor rejects testimonial uploads and keeps the text on the next save', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update([
        'presentation_enabled' => true,
        'presentation_testimonials' => [
            ['name' => 'Ana', 'text' => 'Depoimento autorizado', 'authorized' => true],
        ],
    ]);
    setAdminPanel();

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id]);
    $item = array_key_first($editor->get('data.presentation_testimonials'));
    $editor->assertDontSeeText('Nota de 1 a 5')
        ->set("data.presentation_testimonials.{$item}.photo", [UploadedFile::fake()->image('foto.png')])
        ->call('save')->assertHasFormErrors(["presentation_testimonials.{$item}.photo"]);
    $editor->set("data.presentation_testimonials.{$item}.photo", null);
    expect(schoolMediaDisk($course)->allFiles())->toBe([]);

    $editor->fillForm(['description' => 'Descrição atualizada'])->call('save')->assertHasNoFormErrors();

    $updated = $course->fresh();
    expect($updated->description)->toBe('Descrição atualizada');
    expect($updated->presentation_testimonials[0])->toBe(['name' => 'Ana', 'text' => 'Depoimento autorizado', 'authorized' => true]);
});

test('the editor can save multiple text testimonials without storage or ratings', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $messages = [
        ['name' => 'Ana', 'text' => 'Gostei da primeira aula.', 'authorized' => true],
        ['name' => 'João', 'text' => 'Aprendi a organizar os documentos.', 'authorized' => false],
    ];

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['presentation_testimonials' => $messages])
        ->call('save')->assertHasNoFormErrors();

    expect($course->refresh()->presentation_testimonials)->toEqual($messages);
});

test('the course editor keeps saved photos when reopened and testimonials are reordered', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $files = app(CourseFiles::class);
    $course->update([
        'presentation_enabled' => true,
        'presentation_testimonials' => [
            ['name' => 'Ana', 'text' => 'Primeiro depoimento', 'authorized' => true, 'photo' => $files->store(UploadedFile::fake()->image('ana.png'), $course, 'testimonials')],
            ['name' => 'João', 'text' => 'Segundo depoimento', 'authorized' => true, 'photo' => $files->store(UploadedFile::fake()->image('joao.png'), $course, 'testimonials')],
        ],
    ]);
    $photos = array_column($course->presentation_testimonials, 'photo');

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['description' => 'Descrição revisada'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($course->fresh()->description)->toBe('Descrição revisada');
    expect(array_column($course->fresh()->presentation_testimonials, 'photo'))->toBe($photos);

    $editor->set('data.presentation_testimonials', array_reverse($editor->get('data.presentation_testimonials'), preserve_keys: true))
        ->call('save')
        ->assertHasNoFormErrors();

    $testimonials = $course->fresh()->presentation_testimonials;
    expect(array_column($testimonials, 'name'))->toBe(['João', 'Ana']);
    expect(array_column($testimonials, 'photo'))->toBe(array_reverse($photos));
});

test('the course editor rejects an existing image that was never attached to a testimonial', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update([
        'presentation_enabled' => true,
        'presentation_testimonials' => [
            ['name' => 'Ana', 'text' => 'Depoimento autorizado', 'authorized' => true],
        ],
    ]);
    setAdminPanel();
    $unattachedPhoto = app(CourseFiles::class)->store(UploadedFile::fake()->image('outra.png'), $course, 'testimonials');

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id]);
    $item = array_key_first($editor->get('data.presentation_testimonials'));
    $editor->set("data.presentation_testimonials.{$item}.photo", [$unattachedPhoto])
        ->call('save')
        ->assertHasFormErrors(["presentation_testimonials.{$item}.photo"]);

    expect($course->fresh()->presentation_testimonials[0]['photo'] ?? null)->toBeNull();
});

test('the showcase reuses study links and the registration dialog', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => true, 'capture_enabled' => true]);
    $public = Content::factory()->for($course)->freeVideo()->create();
    $reserved = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $response = $this->get(showcaseUrl($course))->assertOk()
        ->assertSee('id="course-registration"', false)
        ->assertDontSee('Continuar sem cadastro')
        ->assertSee(showcaseUrl($course, ['tab' => 'aulas']))
        ->assertDontSee(showcaseUrl($course, ['tab' => 'aulas', 'content' => $public->id]))
        ->assertDontSee(showcaseUrl($course, ['tab' => 'aulas', 'content' => $reserved->id]));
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
    $school->update(['faq' => null]);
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
        ->assertSeeInOrder(['data-youtube-lesson-player', 'youtube-nocookie.com/embed/dQw4w9WgXcQ', 'title="Apresentação de '.e($course->title).'"', 'Objetivos', 'Conheça os temas.', 'Organização', 'Comunicação'], false)
        ->assertDontSee(['class="presentation-hero"', 'class="course-art"'], false);
    $course->update(['presentation_video_url' => null, 'presentation_benefits' => []]);
    $this->get(showcaseUrl($course))->assertOk()->assertSee('class="course-art"', false)
        ->assertDontSee('data-youtube-lesson-player', false)
        ->assertSee('Objetivos')->assertSee('Conheça os temas.');
    $course->update(['learning_description' => null]);
    $this->get(showcaseUrl($course))->assertOk()
        ->assertDontSee('Objetivos')->assertDontSee('Conheça os temas.');
});

test('a Vimeo presentation keeps the native player used for Vimeo lessons', function (): void {
    $course = Course::factory()->create([
        'status' => 'published', 'presentation_enabled' => true,
        'presentation_video_url' => 'https://vimeo.com/123456/abc123',
    ]);
    Content::factory()->for($course)->freeVideo()->create();

    $this->get(showcaseUrl($course))->assertOk()
        ->assertSee('src="https://player.vimeo.com/video/123456?dnt=1&amp;h=abc123"', false)
        ->assertDontSee('data-youtube-lesson-player', false);
});
