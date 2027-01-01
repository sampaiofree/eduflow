<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\PageTextDefaults;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

test('a new school starts with editable page copy, shared questions and unpublished testimonials', function (): void {
    $school = School::factory()->create()->refresh();
    $course = Course::factory()->for($school)->create(['status' => 'published', 'presentation_enabled' => true]);

    expect($school->faq)->toBe(PageTextDefaults::FAQ)
        ->and($school->school_page['title'])->toBe(PageTextDefaults::SCHOOL['title'])
        ->and($school->school_page['highlights'])->toBe(PageTextDefaults::HIGHLIGHTS)
        ->and($school->school_page['testimonials'])->toBe(PageTextDefaults::TESTIMONIALS);

    foreach ([route('public.school', $school->slug), route('public.course', [$school->slug, $course->slug])] as $url) {
        $this->get($url)->assertOk()->assertSeeText(PageTextDefaults::FAQ[0]['question'])
            ->assertDontSeeText(PageTextDefaults::TESTIMONIALS[0]['text']);
    }
});

test('deleted school copy stays deleted until the editor fills and saves the suggestions', function (): void {
    [$course] = managedCourse();
    $school = $course->school;
    setAdminPanel();
    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->set('data.school_page.title', 'Meu título')->set('data.school_page.description', '')
        ->set('data.school_page.highlights', [])->set('data.school_page.testimonials', [])->set('data.faq', [])
        ->call('save')->assertHasNoFormErrors();
    $school->refresh()->update(['name' => 'Novo nome']);
    $this->get(route('public.school', $school->slug))->assertOk()->assertDontSee('href="#duvidas"', false)
        ->assertDontSeeText(PageTextDefaults::FAQ[0]['question']);

    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSeeText(['Preencher apresentação', 'Preencher depoimentos', 'Preencher perguntas'])
        ->set('data.faq', [['question' => mb_strtoupper(PageTextDefaults::FAQ[0]['question']), 'answer' => 'Minha resposta.']])
        ->set('data.school_page.highlights', [['title' => 'Meu diferencial', 'description' => 'Meu texto']]);
    foreach (range(1, 2) as $attempt) {
        $editor->callAction(TestAction::make('fillSchoolPage')->schemaComponent('school_page.title'))
            ->callAction(TestAction::make('fillFaq')->schemaComponent('faq'))
            ->callAction(TestAction::make('fillTestimonials')->schemaComponent('school_page.testimonials'))
            ->assertHasNoActionErrors();
    }
    expect($school->refresh()->faq)->toBe([])->and($school->school_page['testimonials'])->toBe([]);
    $editor->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->faq)->toHaveCount(5)
        ->and($school->faq[0]['answer'])->toBe('Minha resposta.')
        ->and($school->school_page['title'])->toBe('Meu título')
        ->and($school->school_page['description'])->toBe(PageTextDefaults::SCHOOL['description'])
        ->and($school->school_page['highlights'])->toHaveCount(3)
        ->and($school->school_page['highlights'][0]['title'])->toBe('Meu diferencial')
        ->and($school->school_page['testimonials'])->toEqual(PageTextDefaults::TESTIMONIALS);
});

test('school testimonials require replacing both example fields and granting permission', function (): void {
    [$course] = managedCourse();
    $course->update(['status' => 'published', 'presentation_testimonials' => [['name' => 'Lu', 'text' => 'Relato do curso', 'authorized' => true]]]);
    setAdminPanel();
    $editor = Livewire::test(EditSchool::class, ['record' => $course->school_id]);
    $key = array_key_first($editor->get('data.school_page.testimonials'));
    $path = "school_page.testimonials.$key";
    $editor->set("data.$path.authorized", true)->set("data.$path.name", 'Bia')
        ->call('save')->assertHasFormErrors(["$path.authorized"])
        ->set("data.$path.text", 'Minha experiência na escola')->call('save')->assertHasNoFormErrors();
    $this->get(route('public.school', $course->school->slug))->assertOk()
        ->assertSeeTextInOrder(['Minha experiência na escola', 'Relato do curso'])
        ->assertDontSeeText(PageTextDefaults::TESTIMONIALS[1]['text']);
});

test('new courses include presentation suggestions and editable private examples', function (): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();
    Livewire::test(CreateCourse::class)
        ->assertFormSet(['description' => PageTextDefaults::SHORT_DESCRIPTION])
        ->fillForm(['title' => 'Culinária', 'slug' => 'culinaria'])->call('create')->assertHasNoFormErrors();
    $course = $school->courses()->sole();
    expect($course->presentation_description)->toBe(PageTextDefaults::PRESENTATION['presentation_description'])
        ->and($course->presentation_benefits)->toBe(PageTextDefaults::BENEFITS)
        ->and($course->presentation_testimonials)->toBe(PageTextDefaults::TESTIMONIALS);
});

test('course suggestions preserve pending customizations and never publish an example', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['presentation_description' => 'Descrição personalizada', 'presentation_benefits' => [['benefit' => 'Meu benefício']]])
        ->callAction(TestAction::make('fillShortDescription')->schemaComponent('description'));
    foreach (range(1, 2) as $attempt) {
        $editor->callAction(TestAction::make('fillPresentation')->schemaComponent('presentation_description'))
            ->callAction(TestAction::make('fillTestimonials')->schemaComponent('presentation_testimonials'));
    }
    $editor->call('save')->assertHasNoFormErrors();
    expect($course->refresh()->description)->toBe(PageTextDefaults::SHORT_DESCRIPTION)
        ->and($course->presentation_description)->toBe('Descrição personalizada')
        ->and($course->learning_description)->toBe(PageTextDefaults::PRESENTATION['learning_description'])
        ->and($course->presentation_benefits)->toBe(['Meu benefício', ...PageTextDefaults::BENEFITS])
        ->and($course->presentation_testimonials)->toEqual(PageTextDefaults::TESTIMONIALS);

    $key = array_key_first($editor->get('data.presentation_testimonials'));
    $editor->set("data.presentation_testimonials.$key.authorized", true)
        ->call('save')->assertHasFormErrors(["presentation_testimonials.$key.authorized"]);
    $example = PageTextDefaults::TESTIMONIALS[0];
    $example['authorized'] = true;
    $course->update(['status' => 'published', 'presentation_enabled' => true, 'presentation_testimonials' => [$example]]);
    $this->get(route('public.course', [$course->school->slug, $course->slug]))->assertOk()->assertDontSeeText($example['text']);
    $this->get(route('public.school', $course->school->slug))->assertOk()->assertDontSeeText($example['text']);
});

test('the plans page can fill an empty purchase notice without resetting an edited title', function (): void {
    [$course] = managedCourse();
    $course->school->update(['plan_purchase_notice' => 'Instruções da escola.']);
    $course->update(['plan_page_description' => '']);
    setAdminPanel();
    $editor = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('editPageIntroduction')
        ->fillForm(['title' => 'Minhas opções'], 'mountedActionSchema0')
        ->callAction(TestAction::make('fillIntroduction')->schemaComponent('title', 'mountedActionSchema0'))
        ->assertSchemaStateSet(['title' => 'Minhas opções', 'description' => 'Instruções da escola.']);
    expect($course->fresh()->plan_page_description)->toBe('');
    $editor->callMountedAction()->assertHasNoActionErrors();
    expect($course->fresh()->plan_page_description)->toBe('Instruções da escola.');
});

test('partial school settings keep their custom copy and intentional omissions even before publishing a course', function (): void {
    $school = School::factory()->create(['faq' => [], 'school_page' => [
        'title' => 'Escola de artes', 'highlights' => [],
        'testimonials' => [['name' => 'Bia', 'text' => 'Gostei da oficina de pintura.', 'authorized' => true]],
    ]])->refresh();

    expect($school->school_page['description'])->toBe(PageTextDefaults::SCHOOL['description'])
        ->and($school->school_page['highlights'])->toBe([])
        ->and($school->faq)->toBe([]);
    $this->get(route('public.school', $school->slug))->assertOk()
        ->assertSeeText(['Escola de artes', 'Gostei da oficina de pintura.'])->assertDontSeeText('Perguntas frequentes');
});
