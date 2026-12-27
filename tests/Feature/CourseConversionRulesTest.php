<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseAccess;
use App\Services\CourseFiles;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function conversionUrl(Course $course, ?string $tab = null): string
{
    return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $tab]);
}

test('the public registration promise counts only unlocked materials and starts with the first registered lesson', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true, 'commercial_bar_enabled' => false]);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered', 'status' => 'draft']);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered', 'sort_order' => 5]);
    $lesson = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered', 'sort_order' => 2]);
    Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'published', 'material_format' => 'external',
        'external_material_url' => 'https://example.test/apostila', 'access_level' => 'registered']);
    Plan::factory()->for($course)->active()->create();
    $this->get(conversionUrl($course))->assertOk()
        ->assertSeeTextInOrder(['Comece grátis com 2 aulas e 1 apostila', 'Fazer cadastro grátis', 'Ver planos e preços'])
        ->assertSeeText('Acesso grátis a 2 aulas e 1 apostila')->assertSee('data-registration-plans', false)
        ->assertSee('name="commercial_contact_allowed" type="checkbox" required', false);
    $this->get(conversionUrl($course, 'aulas'))->assertOk()->assertSeeText('Ver planos e preços')
        ->assertSee('data-return="'.route('public.course', [$course->school->slug, $course->slug, 'aulas', $lesson->id]).'"', false);
    $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), [
        'name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true,
    ])->assertOk()->assertJsonPath('unlocked.video', 2)->assertJsonPath('unlocked.pdf', 1)
        ->assertJsonPath('start_url', route('public.course', [$course->school->slug, $course->slug, 'aulas', $lesson->id]));
});

test('paid lessons lead to matching plans without promising unlinked or foreign content', function (): void {
    $course = Course::factory()->create(['status' => 'published']);
    $lesson = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $unlinked = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $foreign = Content::factory()->freeVideo()->create(['access_level' => 'paid', 'title' => 'Outra escola privada']);
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Avançado']);
    $lesson->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    Plan::factory()->for($course)->active()->create(['button_text' => 'Quero este acesso']);
    $plans = conversionUrl($course, 'planos').'?conteudo=';
    $this->get(conversionUrl($course, 'aulas'))->assertOk()->assertSee($plans.$lesson->id);
    $this->get($plans.$lesson->id)->assertOk()->assertViewHas('matchingPlanIds', [$plan->id])
        ->assertSeeText('Inclui a aula selecionada')->assertSeeText('Escolher Avançado')->assertSeeText('Quero este acesso');
    $this->get($plans.$unlinked->id)->assertOk()->assertSeeText('não faz parte dos planos disponíveis')
        ->assertDontSee('data-matching-plan', false);
    $this->get($plans.$foreign->id)->assertOk()->assertDontSeeText($foreign->title)->assertDontSee('data-matching-plan', false);
});

test('presentation is permanent and capture alone controls registered lessons', function (bool $capture): void {
    $course = Course::factory()->create(['status' => 'published', 'presentation_enabled' => false, 'capture_enabled' => $capture]);
    $lesson = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $this->get(conversionUrl($course))->assertOk()->assertSee('data-presentation="vitrine"', false);
    $this->get(conversionUrl($course, 'apresentacao'))->assertOk();
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'aulas', $lesson->id]))->assertOk()
        ->assertViewHas('item', fn ($item): bool => $capture ? $item === null : $item?->id === $lesson->id);
    if (! $capture) {
        $this->get(conversionUrl($course))->assertDontSee('data-register', false)->assertDontSee('name="whatsapp"', false);
        $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), [])->assertNotFound();
    }
})->with([true, false]);

test('capture takes footer priority while plans remain public regardless of legacy visibility', function (string $visibility): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true, 'offers_visibility' => $visibility]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();
    $this->get(conversionUrl($course))->assertOk()->assertSee('aria-label="Cadastro para liberar materiais"', false)
        ->assertDontSee('aria-label="Oferta do curso"', false);
    $this->get(conversionUrl($course, 'planos'))->assertOk()->assertSeeText($plan->name)
        ->assertSeeText($plan->formattedPrice())->assertDontSee('id="course-bar"', false);
    $response = $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), ['name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true])->assertOk();
    $cookie = app(CourseAccess::class)->cookieName($course);
    $this->withCookie($cookie, $response->getCookie($cookie)->getValue())->get(conversionUrl($course))
        ->assertSee('aria-label="Oferta do curso"', false)->assertDontSee('aria-label="Cadastro para liberar materiais"', false);
})->with(['after_register', 'immediate']);

test('without eligible capture content the commercial footer remains available', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true]);
    Plan::factory()->for($course)->active()->create();
    $this->get(conversionUrl($course))->assertOk()->assertSee('aria-label="Oferta do curso"', false)
        ->assertDontSee('aria-label="Cadastro para liberar materiais"', false);
    $course->update(['commercial_bar_enabled' => false]);
    $this->get(conversionUrl($course))->assertOk()->assertDontSee('commercial-bar', false)->assertSeeText('Privacidade');
});

test('organized course form saves presentation and capture independently and retains custom texts', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $editor = Livewire::test(EditCourse::class, ['record' => $course->id]);
    $editor->assertFormFieldDoesNotExist('presentation_enabled')->assertFormFieldDoesNotExist('offers_visibility')
        ->fillForm(['capture_enabled' => true, 'presentation_description' => 'Apresentação permanente', 'conversion_texts' => ['bar_headline' => 'Comece agora']])
        ->call('save')->assertHasNoFormErrors();
    $editor->fillForm(['capture_enabled' => false])->call('save')->assertHasNoFormErrors();
    expect($course->fresh()->conversionText('bar_headline'))->toBe('Comece agora');
    expect($course->fresh()->presentation_description)->toBe('Apresentação permanente');
});

test('capture footer does not depend on the commercial toggle and public certificates have no offer bar', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published', 'capture_enabled' => true, 'commercial_bar_enabled' => false]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();
    $image = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $certificate = Certificate::factory()->for($course)->create(['status' => 'published', 'model_image_path' => $image, 'requirements' => 'Concluir o curso.']);
    $plan->certificates()->attach($certificate, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $this->get(conversionUrl($course))->assertOk()->assertSee('aria-label="Cadastro para liberar materiais"', false);
    $course->update(['commercial_bar_enabled' => true]);
    $this->get(conversionUrl($course, 'certificados'))->assertOk()->assertDontSee('aria-label="Oferta do curso"', false);
});

test('presentation footer uses navigation only when no conversion bar is visible', function (bool $capture, bool $commercial, bool $hasPlan, bool $registered, bool $showNavigation): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => $capture, 'commercial_bar_enabled' => $commercial]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'draft']);
    if ($hasPlan) {
        Plan::factory()->for($course)->active()->create();
    }
    if ($registered) {
        $registration = $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), [
            'name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true,
        ])->assertOk();
        $cookie = app(CourseAccess::class)->cookieName($course);
        $this->withCookie($cookie, $registration->getCookie($cookie)->getValue());
    }
    $response = $this->get(conversionUrl($course))->assertOk();
    if ($showNavigation) {
        $response->assertSee('aria-label="Seções do curso"', false)
            ->assertSee('data-course-tab="aulas"', false)
            ->assertSee(conversionUrl($course, 'aulas'))
            ->assertDontSee('data-course-tab="apostilas"', false)
            ->assertDontSee('data-course-tab="certificados"', false)
            ->assertDontSee('aria-current="page"', false)
            ->assertDontSee('commercial-bar', false);
        if ($hasPlan) {
            $response->assertSee('data-course-tab="planos"', false);
        } else {
            $response->assertDontSee('data-course-tab="planos"', false);
        }
    } else {
        $response->assertDontSee('aria-label="Seções do curso"', false);
    }
})->with([
    'both disabled' => [false, false, true, false, true],
    'commercial enabled without plan' => [false, true, false, false, true],
    'capture visible' => [true, false, true, false, false],
    'commercial visible' => [false, true, true, false, false],
    'registered without commercial' => [true, false, true, true, true],
    'registered with commercial' => [true, true, true, true, false],
]);

test('presentation without available sections does not render an empty navigation', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'commercial_bar_enabled' => false]);
    $this->get(conversionUrl($course))->assertOk()->assertDontSee('aria-label="Seções do curso"', false);
});

test('footer plans link follows capture and registration without restricting public plans', function (bool $capture, bool $registered, bool $preview): void {
    fakeSchoolStorage();
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => $capture, 'commercial_bar_enabled' => false]);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $image = app(CourseFiles::class)->store(UploadedFile::fake()->image('certificado.png'), $course, 'certificates');
    $certificate = Certificate::factory()->for($course)->create(['status' => 'published', 'model_image_path' => $image, 'requirements' => 'Concluir.']);
    $plan->certificates()->attach($certificate, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    if ($preview) {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    } elseif ($registered) {
        $response = $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), [
            'name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true,
        ])->assertOk();
        $cookie = app(CourseAccess::class)->cookieName($course);
        $this->withCookie($cookie, $response->getCookie($cookie)->getValue());
    }
    foreach (['apresentacao', 'aulas', 'apostilas', 'certificados'] as $tab) {
        $url = $preview ? route('preview.course', ['course' => $course, 'tab' => $tab, 'acesso' => $registered ? 'registrado' : 'visitante']) : conversionUrl($course, $tab);
        $response = $this->get($url)->assertOk()->assertSee('aria-label="Seções do curso"', false);
        if ($tab === 'certificados') {
            $response->assertSeeText($certificate->requirements);
            if ($capture && ! $registered) {
                $response->assertDontSeeText($plan->name)->assertDontSeeText($plan->formattedPrice())
                    ->assertSeeText('Cadastre-se para ver os planos com este certificado')->assertSee('data-register', false);
            } else {
                $response->assertSeeText($plan->name)->assertSeeText($plan->formattedPrice())
                    ->assertDontSeeText('Cadastre-se para ver os planos com este certificado');
            }
        }
        if ($capture && ! $registered) {
            $response->assertDontSee('data-course-tab="planos"', false)->assertSee('repeat(3, minmax(0,1fr))', false);
        } else {
            $response->assertSee('data-course-tab="planos"', false)->assertSee('repeat(4, minmax(0,1fr))', false);
        }
    }
    $this->get(conversionUrl($course, 'planos'))->assertOk()->assertSeeText($plan->name)->assertSeeText($plan->formattedPrice());
    $this->get(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]))->assertRedirect($plan->checkout_url);
})->with([
    'visitor with capture' => [true, false, false],
    'registered with capture' => [true, true, false],
    'capture disabled' => [false, false, false],
    'preview before registration' => [true, false, true],
    'preview after registration' => [true, true, true],
]);

test('presentation does not render an empty menu when plans is the only hidden section', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true, 'commercial_bar_enabled' => false]);
    Plan::factory()->for($course)->active()->create();
    $this->get(conversionUrl($course))->assertOk()->assertDontSee('aria-label="Seções do curso"', false);
});
