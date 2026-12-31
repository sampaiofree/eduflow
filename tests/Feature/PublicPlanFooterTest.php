<?php

use App\Models\Content;
use App\Models\Plan;
use App\Services\CoursePublishing;
use Dom\HTMLDocument;

test('plans replace the fixed menu with purchase reassurance and available study links', function (string $variant, bool $preview): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['plans_layout' => $variant]);
    Content::factory()->for($course)->freeVisual()->create();
    Content::factory()->for($course)->freeVideo()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    $plan->update(['certificate_hours' => 40]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $parameters = $preview
        ? ['course' => $course]
        : ['school' => $course->school->slug, 'course' => $course->slug];
    $route = $preview ? 'preview.course' : 'public.course';

    $response = $this->get(route($route, $parameters + ['tab' => 'planos']))->assertOk();

    $response->assertSeeTextInOrder([$plan->name, 'Compra segura', 'Receba seu acesso por e-mail após a confirmação do pagamento.', 'Prefere continuar estudando?', 'Apostilas', 'Aulas', 'Certificado', 'Termos'])
        ->assertDontSee(['id="course-bar"', 'bottom-navigation', 'Os totais de videoaulas e apostilas incluem conteúdos gratuitos'], false);
    $document = HTMLDocument::createFromString($response->getContent());
    $navigation = $document->querySelector('nav[aria-labelledby="continue-studying-title"]');
    expect($navigation->querySelectorAll('a'))->toHaveCount(3);
    foreach (['apostilas', 'aulas', 'certificados'] as $tab) {
        expect($navigation->querySelector('[data-course-tab="'.$tab.'"]')->getAttribute('href'))->toBe(route($route, $parameters + ['tab' => $tab]));
    }
    expect($document->body->getAttribute('style'))->toContain('--footer-height: env(safe-area-inset-bottom, 0px)');

    $this->get(route($route, $parameters + ['tab' => 'aulas']))->assertOk()
        ->assertSee('id="course-bar"', false)->assertSee('bottom-navigation', false)
        ->assertDontSee('Compra segura');
})->with(['vertical', 'carousel'])->with([false, true]);

test('plans without offers keep only available study links and omit purchase reassurance', function (bool $preview): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $url = $preview
        ? route('preview.course', ['course' => $course, 'tab' => 'planos'])
        : route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']);

    $response = $this->get($url)->assertOk();

    $response->assertSee('Prefere continuar estudando?')->assertDontSee('Compra segura')
        ->assertDontSee('id="course-bar"', false);
    $document = HTMLDocument::createFromString($response->getContent());
    $links = $document->querySelectorAll('nav[aria-labelledby="continue-studying-title"] a');
    expect($links)->toHaveCount(1);
    expect($links->item(0)->getAttribute('data-course-tab'))->toBe('aulas');
})->with([false, true]);
