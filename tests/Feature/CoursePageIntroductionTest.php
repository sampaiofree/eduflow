<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Certificate;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('the empty tabs of a new course offer prefilled page introductions', function (): void {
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
    Livewire::test(CertificatesRelationManager::class, $parameters)
        ->assertSee('Editar texto da página')
        ->mountTableAction('editPageIntroduction')
        ->assertSchemaStateSet([
            'title' => 'Escolha o seu certificado',
            'description' => 'Conheça as certificações incluídas nos planos.',
        ]);
});

test('the saved page introduction appears in public and preview layouts and its description can be hidden', function (
    string $tab,
    string $manager,
    string $columnPrefix,
    string $layoutAttribute,
    string $publicLayout,
    string $previewLayout,
    string $defaultTitle,
    string $defaultDescription,
): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['plan_purchase_notice' => 'Aviso de compra da escola.']);
    $course->update([$layoutAttribute => $publicLayout]);
    $plan = Plan::factory()->for($course)->active()->create();
    if ($tab === 'certificados') {
        $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
        app(CourseRecordWriter::class)->save($course, Certificate::class, [
            'title' => 'Formação', 'hours' => 40, 'model_image_path' => $path, 'requirements' => 'Concluir o curso.',
            'status' => 'published', 'plan_ids' => [$plan->id],
        ]);
    }
    app(CoursePublishing::class)->publish($course);
    setAdminPanel();
    $parameters = ['ownerRecord' => $course, 'pageClass' => EditCourse::class];
    $public = route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $tab]);
    $preview = route('preview.course', ['course' => $course, 'tab' => $tab, $tab => $previewLayout]);
    $title = 'Ofertas <da formação>';
    $description = 'Confira as opções <deste curso>.';

    $this->get($public)->assertOk()->assertSeeText([$defaultTitle, $defaultDescription]);

    Livewire::test($manager, $parameters)
        ->callTableAction('editPageIntroduction', data: ['title' => $title, 'description' => $description])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, $columnPrefix.'_title' => $title, $columnPrefix.'_description' => $description]);
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee([$title, $description])
            ->assertDontSee([$title, $description], false)
            ->assertDontSeeText([$defaultTitle, $defaultDescription]);
    }

    Livewire::test($manager, $parameters)
        ->mountTableAction('editPageIntroduction')
        ->assertSchemaStateSet(['title' => $title, 'description' => $description])
        ->setTableActionData(['description' => '   '])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('courses', ['id' => $course->id, $columnPrefix.'_title' => $title, $columnPrefix.'_description' => '']);
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee($title)->assertDontSee([$description, $defaultDescription]);
    }
})->with([
    'full plans and compact preview' => [
        'planos', PlansRelationManager::class, 'plan_page', 'default_plan_variant', 'completos', 'compactos',
        'Escolha o plano para você', 'Aviso de compra da escola.',
    ],
    'side-by-side certificates and grid preview' => [
        'certificados', CertificatesRelationManager::class, 'certificate_page', 'default_certificate_variant', 'lado-a-lado', 'grade',
        'Escolha o seu certificado', 'Conheça as certificações incluídas nos planos.',
    ],
]);

test('changing only the plans title preserves the school notice and the defaults on another course', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $school->update(['plan_purchase_notice' => 'Aviso anterior da escola.']);
    $other = $school->courses()->create(['title' => 'Outra formação', 'slug' => 'outra-formacao']);
    foreach ([$course, $other] as $record) {
        Plan::factory()->for($record)->active()->create();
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
    $editor = Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class]);

    $editor->callTableAction('editPageIntroduction', data: ['title' => '   '])
        ->assertHasTableActionErrors(['title' => 'required']);
    $editor->setTableActionData(['title' => str_repeat('a', 256), 'description' => str_repeat('b', 10001)])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['title' => 'max', 'description' => 'max']);

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'certificate_page_title' => null, 'certificate_page_description' => null]);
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
