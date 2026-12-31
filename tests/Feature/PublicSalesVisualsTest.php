<?php

use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

test('the presentation links a published certificate sample to its gallery only while offered', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $plan->update(['certificate_hours' => 80]);
    configureSchoolCertificate($course->school);
    $url = route('public.course', [$course->school->slug, $course->slug]);

    $response = $this->get($url)->assertOk()->assertSeeText('Certificado de 80h')->assertSeeText('Ver modelo e carga horária');
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelector('a[href="'.$url.'/certificados"] img')->getAttribute('loading'))->toBe('lazy');

    $plan->update(['status' => 'inactive']);
    $this->get($url)->assertOk()->assertDontSeeText('Certificado de 80h')->assertDontSeeText('Ver modelo e carga horária');
});

test('the school can review and customize the suggested palette without changing other schools', function (): void {
    $school = School::factory()->create(['primary_color' => '#7C1288', 'cta_color' => '#BB127C']);
    $other = School::factory()->create(['primary_color' => '#003366']);
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();

    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->fillForm(['legal_info' => 'Dados em edição'])
        ->callAction(TestAction::make('applyRecommendedColors')->schemaComponent())
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['primary_color' => '#06498F', 'cta_color' => '#087E30', 'legal_info' => 'Dados em edição']);
    $this->assertDatabaseHas('schools', ['id' => $school->id, 'primary_color' => '#7C1288', 'cta_color' => '#BB127C']);

    $editor->fillForm(['primary_color' => '#002244'])->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('schools', ['id' => $school->id, 'primary_color' => '#002244', 'cta_color' => '#087E30']);
    $this->assertDatabaseHas('schools', ['id' => $other->id, 'primary_color' => '#003366']);
});

test('plan shortcuts and comparison display real prices and benefits and preserve the school order', function (string $layout): void {
    $course = Course::factory()->create(['plans_layout' => $layout, 'status' => 'published']);
    $first = Plan::factory()->for($course)->active()->create(['name' => 'Básico', 'price_cents' => 900, 'sort_order' => 1]);
    $last = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'benefits' => ['Apostila <extra>'], 'price_cents' => 5900, 'sort_order' => 2]);
    Plan::factory()->for($course)->create(['name' => 'Somente rascunho']);
    $course->update(['recommended_plan_id' => $last->id]);
    $url = route('public.course', [$course->school->slug, $course->slug, 'planos']);

    $response = $this->get($url)->assertOk()->assertDontSeeText('Somente rascunho')
        ->assertSeeTextInOrder(['Básico', 'R$ 9,00', 'Completo', 'R$ 59,00', 'Comparar planos', 'Apostila <extra>'])
        ->assertDontSee('Apostila <extra>', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('.sales-plans details a'))->toHaveCount(2)
        ->and($document->querySelector('.sales-plans details a')->getAttribute('href'))->toBe('#plano-'.$first->id)
        ->and($document->querySelector('.recommended-plan')->getAttribute('id'))->toBe('plano-'.$last->id);
    if ($layout === 'carousel') {
        $response->assertSee('data-initial-plan="plano-'.$last->id.'"', false);
    } else {
        $response->assertDontSee('data-initial-plan', false);
    }
})->with(['vertical', 'carousel']);

test('the plan comparison groups common amounts and benefits while preserving each offer and its delivery terms', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $first = Plan::factory()->for($course)->active()->create(['benefits' => ['Material de apoio', 'Introdução']]);
    $second = Plan::factory()->for($course)->active()->create([
        'subtitle' => 'Para <profissionais>', 'benefits' => ['Planilhas', 'Material de apoio'], 'delivery_info' => 'Entrega após confirmação',
    ]);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freeVisual()->create();
    $first->update(['certificate_hours' => 40]);
    $second->update(['certificate_hours' => 40]);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))->assertOk()
        ->assertDontSee('<profissionais>', false);

    $document = HTMLDocument::createFromString($response->getContent());
    $comparison = $document->querySelector('.sales-plans details');
    expect($comparison->textContent)->toContain('Em todos os planos', '1 aula · 1 apostila · Certificado de 40h', 'Material de apoio');
    $basic = $comparison->querySelector('a[href="#plano-'.$first->id.'"]');
    $advanced = $comparison->querySelector('a[href="#plano-'.$second->id.'"]');
    expect($basic->textContent)->toContain('Introdução')->not->toContain('Material de apoio', 'Planilhas', '1 aula', '40h');
    expect($advanced->textContent)->toContain('Para <profissionais>', 'Planilhas')->not->toContain('Material de apoio', 'Introdução', '1 apostila', '40h');
    $card = $document->querySelector('#plano-'.$second->id);
    expect($card->textContent)->toContain('Entrega após confirmação', 'Material de apoio', 'Planilhas');
});

test('the comparison keeps individual totals and different certificate hours when benefits are absent', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $plans = Plan::factory()->for($course)->active()->count(2)->create(['benefits' => []]);
    $pivot = ['school_id' => $course->school_id, 'course_id' => $course->id];
    $plans->first()->update(['certificate_hours' => 40]);
    $plans->last()->update(['certificate_hours' => 80]);
    Content::factory()->for($course)->freeVideo()->create();
    $extra = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $plans->last()->contents()->attach($extra, $pivot);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))->assertOk();

    $comparison = HTMLDocument::createFromString($response->getContent())->querySelector('.sales-plans details');
    expect($comparison->textContent)->not->toContain('Em todos os planos', '0 apostilas');
    expect($comparison->querySelectorAll('ul'))->toHaveCount(0);
    expect($comparison->querySelector('a[href="#plano-'.$plans->first()->id.'"]')->textContent)->toContain('1 aula · Certificado de 40h');
    expect($comparison->querySelector('a[href="#plano-'.$plans->last()->id.'"]')->textContent)->toContain('2 aulas · Certificado de 80h');
});

test('a lesson link takes priority over the default plan and one offer needs no comparison', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'plans_layout' => 'carousel']);
    $lesson = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $featured = Plan::factory()->for($course)->active()->create();
    $course->update(['recommended_plan_id' => $featured->id]);
    $url = route('public.course', [$course->school->slug, $course->slug, 'planos']);
    $this->get($url)->assertOk()->assertDontSeeText('Comparar planos')->assertDontSee('Ir para um plano');

    $other = Plan::factory()->for($course)->active()->create();
    $lesson->plans()->attach($other, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $response = $this->get($url.'?conteudo='.$lesson->id)->assertOk()->assertDontSee('data-initial-plan', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelector('[data-matching-plan]')->getAttribute('id'))->toBe('plano-'.$other->id);
});
