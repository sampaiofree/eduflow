<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use Livewire\Livewire;

test('a new course uses the default certificate introduction and editable plan introduction', function (): void {
    $school = School::factory()->create(['name' => 'CR Cursos']);
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $this->actingAs($admin);
    setAdminPanel();

    Livewire::test(CreateCourse::class)
        ->fillForm(['title' => 'Formação', 'slug' => 'formacao'])
        ->call('create')
        ->assertHasNoFormErrors();

    $course = $school->courses()->sole();
    $parameters = ['ownerRecord' => $course, 'pageClass' => EditCourse::class];
    Livewire::test(PlansRelationManager::class, $parameters)
        ->assertSee('Editar texto da página')
        ->mountTableAction('editPageIntroduction')
        ->assertSchemaStateSet([
            'title' => 'Escolha o plano para você',
            'description' => 'A compra e o acesso ao conteúdo pago acontecem na plataforma externa indicada pela CR Cursos.',
        ]);
    expect($course->certificatePageIntroduction())->toBe([
        'title' => 'Conheça seu certificado',
        'description' => 'Confira a carga horária e o modelo de conclusão do curso.',
    ]);
});

test('the saved plans introduction appears in public and preview layouts and its description can be hidden', function (string $layout): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['plan_purchase_notice' => 'Aviso de compra da escola.']);
    $course->update(['plans_layout' => $layout]);
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    setAdminPanel();
    $parameters = ['ownerRecord' => $course, 'pageClass' => EditCourse::class];
    $public = route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']);
    $preview = route('preview.course', ['course' => $course, 'tab' => 'planos']);
    $title = 'Ofertas <da formação>';
    $description = 'Confira as opções <deste curso>.';

    $this->get($public)->assertOk()->assertSeeText(['Escolha o plano para você', 'Aviso de compra da escola.']);

    Livewire::test(PlansRelationManager::class, $parameters)
        ->callTableAction('editPageIntroduction', data: ['title' => $title, 'description' => $description])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => $title, 'plan_page_description' => $description]);
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee([$title, $description])
            ->assertDontSee([$title, $description], false)
            ->assertDontSeeText(['Escolha o plano para você', 'Aviso de compra da escola.']);
    }

    Livewire::test(PlansRelationManager::class, $parameters)
        ->mountTableAction('editPageIntroduction')
        ->assertSchemaStateSet(['title' => $title, 'description' => $description])
        ->setTableActionData(['description' => '   '])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => $title, 'plan_page_description' => '']);
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee($title)->assertDontSee([$description, 'Aviso de compra da escola.']);
    }
})->with(['vertical', 'carousel']);

test('saved certificate page texts remain escaped in public and preview pages after the course editor is retired', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    Plan::factory()->for($course)->active()->create(['certificate_hours' => 80]);
    $course->update(['certificate_page_title' => 'Formação <especial>', 'certificate_page_description' => 'Confira as <condições>.']);
    app(CoursePublishing::class)->publish($course);

    foreach ([route('public.course', [$course->school->slug, $course->slug, 'certificados']), route('preview.course', [$course, 'certificados'])] as $url) {
        $this->get($url)->assertOk()->assertSee(['Formação <especial>', 'Confira as <condições>.'])
            ->assertDontSee(['Formação <especial>', 'Confira as <condições>.'], false);
    }
});

test('changing only the plans title preserves the school notice and the defaults on another course', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $school->update(['plan_purchase_notice' => 'Aviso anterior da escola.']);
    $other = $school->courses()->create(['title' => 'Outra formação', 'slug' => 'outra-formacao']);
    foreach ([$course, $other] as $record) {
        Plan::factory()->for($record)->active()->create();
        configureSchoolCertificate($record->school);
        app(CoursePublishing::class)->publish($record);
    }
    setAdminPanel();

    $editor = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('editPageIntroduction')
        ->assertSchemaStateSet(['description' => 'Aviso anterior da escola.']);
    $school->update(['plan_purchase_notice' => 'Novo aviso da escola.']);
    $editor->setTableActionData(['title' => 'Planos desta formação'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => 'Planos desta formação', 'plan_page_description' => null]);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']))
        ->assertOk()->assertSeeText(['Planos desta formação', 'Novo aviso da escola.']);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $other->slug, 'tab' => 'planos']))
        ->assertOk()->assertSeeText(['Escolha o plano para você', 'Novo aviso da escola.']);
});

test('the introduction editor rejects a missing title and values that exceed the limits', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $editor = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class]);

    $editor->callTableAction('editPageIntroduction', data: ['title' => '   '])
        ->assertHasTableActionErrors(['title' => 'required']);
    $editor->setTableActionData(['title' => str_repeat('a', 256), 'description' => str_repeat('b', 10001)])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['title' => 'max', 'description' => 'max']);

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => null, 'plan_page_description' => null]);
});

test('an administrator who loses access to the school cannot submit a mounted introduction edit', function (): void {
    [$course] = managedCourse();
    $admin = User::factory()->create();
    $admin->schools()->attach($course->school);
    $admin->schools()->attach(School::factory()->create());
    $this->actingAs($admin);
    setAdminPanel();
    $editor = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('editPageIntroduction')
        ->setTableActionData(['title' => 'Alteração após perda de acesso']);

    $admin->schools()->detach($course->school);
    $editor->callMountedTableAction();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'plan_page_title' => null]);
});
