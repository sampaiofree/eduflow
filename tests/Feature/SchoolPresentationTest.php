<?php

use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use Livewire\Livewire;

test('school defaults apply to the selected scope and leave other schools and layouts alone', function (string $scope, ?string $inheritedHome, ?string $inheritedPlans, ?string $customHome, ?string $customPlans): void {
    fakeSchoolStorage();
    $school = School::factory()->create();
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $this->actingAs($admin);
    setAdminPanel();

    $inherited = Course::factory()->for($school)->create();
    $custom = Course::factory()->for($school)->create([
        'default_home_variant' => 'minimalista', 'default_plan_variant' => 'compactos', 'default_certificate_variant' => 'lado-a-lado',
    ]);
    $other = Course::factory()->create(['default_home_variant' => 'comercial', 'default_plan_variant' => 'completos']);
    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->fillForm(['default_home_variant' => 'minimalista', 'default_plan_variant' => 'compactos'])
        ->call('save')->assertActionMounted('applyLayouts');

    expect($school->fresh()->default_plan_variant)->toBe('completos');
    $editor->fillForm(['scope' => $scope], 'mountedActionSchema0')->callMountedAction()->assertHasNoErrors();

    $this->assertDatabaseHas('schools', ['id' => $school->id, 'default_home_variant' => 'minimalista', 'default_plan_variant' => 'compactos', 'default_certificate_variant' => 'grade']);
    $this->assertDatabaseHas('courses', ['id' => $inherited->id, 'default_home_variant' => $inheritedHome, 'default_plan_variant' => $inheritedPlans, 'default_certificate_variant' => null]);
    $this->assertDatabaseHas('courses', ['id' => $custom->id, 'default_home_variant' => $customHome, 'default_plan_variant' => $customPlans, 'default_certificate_variant' => 'lado-a-lado']);
    $this->assertDatabaseHas('courses', ['id' => $other->id, 'default_home_variant' => 'comercial', 'default_plan_variant' => 'completos']);

    $newCourse = Course::factory()->for($school)->create();
    Plan::factory()->for($newCourse)->active()->create();
    app(CoursePublishing::class)->publish($newCourse);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $newCourse->slug, 'tab' => 'planos']))
        ->assertOk()->assertSee('Ver benefícios');
})->with([
    'all courses follow the new school defaults' => ['all', null, null, null, null],
    'only new courses follow the new school defaults' => ['new', 'comercial', 'completos', 'minimalista', 'compactos'],
]);

test('canceling a school layout change leaves all settings unsaved', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->fillForm(['default_certificate_variant' => 'lado-a-lado', 'legal_info' => 'Novo aviso'])
        ->call('save')->assertActionMounted('applyLayouts')->unmountAction();

    $this->assertDatabaseHas('schools', ['id' => $course->school_id, 'default_certificate_variant' => 'grade', 'legal_info' => null]);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'default_certificate_variant' => null]);
});

test('school administrators can add or clear both optional footer texts', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $url = route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']);

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->fillForm(['legal_info' => 'Aviso <legal> da escola.', 'footer_notice' => 'Compra e entrega pela escola.'])
        ->call('save')->assertHasNoFormErrors();

    $this->get($url)->assertOk()
        ->assertSee('Aviso <legal> da escola.')->assertDontSee('<legal>', false)
        ->assertSee('Compra e entrega pela escola.');

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->fillForm(['legal_info' => null, 'footer_notice' => null])->call('save')->assertHasNoFormErrors();

    $this->get($url)->assertOk()->assertSee('Termos')->assertSee('Privacidade')
        ->assertDontSee('Aviso <legal> da escola.')->assertDontSee('Compra e entrega pela escola.')
        ->assertDontSee('Conteúdos gratuitos de livre acesso.');
});

test('an authorized school administrator can save and clear the Meta Pixel ID', function (): void {
    $school = School::factory()->create();
    $otherSchool = School::factory()->create(['meta_pixel_id' => '987654321']);
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $this->actingAs($admin);
    setAdminPanel();

    $form = Livewire::test(EditSchool::class, ['record' => $school->id]);
    $form->fillForm(['meta_pixel_id' => ' 0012345678901234567890123 '])->call('save')->assertHasNoFormErrors();
    expect($school->fresh()->meta_pixel_id)->toBe('0012345678901234567890123');

    $form->fillForm(['meta_pixel_id' => '  '])->call('save')->assertHasNoFormErrors();
    expect($school->fresh()->meta_pixel_id)->toBeNull();
    expect($otherSchool->fresh()->meta_pixel_id)->toBe('987654321');
});

test('the school editor discourages browser autofill and preserves saved Meta settings when the token is blank', function (): void {
    $school = School::factory()->create(['meta_pixel_id' => '123456789', 'meta_access_token' => 'saved-meta-token']);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    setAdminPanel();
    $form = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaStateSet(['meta_pixel_id' => '123456789', 'meta_access_token' => null])
        ->assertDontSee('saved-meta-token');
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$form->html());
    $inputs = new DOMXPath($document);

    expect($inputs->query('//input[@id="form.meta_access_token"]')->item(0)?->getAttribute('autocomplete'))->toBe('new-password');
    expect($inputs->query('//input[@id="form.meta_pixel_id"]')->item(0)?->getAttribute('autocomplete'))->toBe('off');

    $form->fillForm(['legal_info' => 'Dados atualizados'])->call('save')->assertHasNoFormErrors();

    expect($school->fresh()->meta_access_token)->toBe('saved-meta-token');
    $this->assertDatabaseHas('schools', ['id' => $school->id, 'meta_pixel_id' => '123456789', 'legal_info' => 'Dados atualizados']);
});

test('the school form rejects an invalid Meta Pixel ID', function (string $pixelId): void {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $school = School::factory()->create(['meta_pixel_id' => '123456789']);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->fillForm(['meta_pixel_id' => $pixelId])->call('save')->assertHasFormErrors(['meta_pixel_id' => 'regex']);

    expect($school->fresh()->meta_pixel_id)->toBe('123456789');
})->with(['1234', '12345678901234567890123456', '12345abc', '<script>fbq()</script>']);

test('a school administrator can replace and hide the purchase notice in both plans layouts', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create(['name' => 'CR Cursos']);
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $this->actingAs($admin);
    setAdminPanel();

    $fullCourse = Course::factory()->for($school)->create();
    $compactCourse = Course::factory()->for($school)->create(['default_plan_variant' => 'compactos']);
    $fullPlan = Plan::factory()->for($fullCourse)->active()->create();
    $compactPlan = Plan::factory()->for($compactCourse)->active()->create();
    app(CoursePublishing::class)->publish($fullCourse);
    app(CoursePublishing::class)->publish($compactCourse);

    $fullUrl = route('public.course', ['school' => $school->slug, 'course' => $fullCourse->slug, 'tab' => 'planos']);
    $compactUrl = route('public.course', ['school' => $school->slug, 'course' => $compactCourse->slug, 'tab' => 'planos']);
    $previewUrl = route('preview.course', ['course' => $fullCourse, 'tab' => 'planos']);
    $defaultNotice = 'A compra e o acesso ao conteúdo pago acontecem na plataforma externa indicada pela CR Cursos.';
    $notice = 'Compre e acesse pela plataforma <Edu>.';

    $this->get($fullUrl)->assertOk()->assertSee($defaultNotice);
    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaStateSet(['plan_purchase_notice' => $defaultNotice])
        ->fillForm(['plan_purchase_notice' => $notice])
        ->call('save')->assertHasNoFormErrors()->assertActionNotMounted();

    $this->assertDatabaseHas('schools', ['id' => $school->id, 'plan_purchase_notice' => $notice]);
    $this->get($fullUrl)->assertOk()
        ->assertSeeInOrder([e($notice), 'id="plano-'.$fullPlan->id.'"'], false)
        ->assertDontSee($defaultNotice)->assertDontSee('<Edu>', false);
    $this->get($compactUrl)->assertOk()
        ->assertSeeInOrder(['id="plano-'.$compactPlan->id.'"', e($notice)], false);
    $this->get($previewUrl)->assertOk()->assertSee($notice);

    $editor->fillForm(['plan_purchase_notice' => '   '])
        ->call('save')->assertHasNoFormErrors();

    $this->assertDatabaseHas('schools', ['id' => $school->id, 'plan_purchase_notice' => '']);
    foreach ([$fullUrl, $compactUrl, $previewUrl] as $url) {
        $this->get($url)->assertOk()->assertDontSee($notice)->assertDontSee($defaultNotice);
    }
    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSchemaStateSet(['plan_purchase_notice' => null]);
});

test('the default purchase notice follows a school rename and other schools keep their own notice', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create(['name' => 'Nome antigo']);
    $other = School::factory()->create(['plan_purchase_notice' => 'Aviso da outra escola.']);
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $this->actingAs($admin);
    setAdminPanel();

    $course = Course::factory()->for($school)->create();
    $otherCourse = Course::factory()->for($other)->create(['status' => 'published']);
    Plan::factory()->for($course)->active()->create();
    Plan::factory()->for($otherCourse)->active()->create();
    app(CoursePublishing::class)->publish($course);

    $notice = 'A compra e o acesso ao conteúdo pago acontecem na plataforma externa indicada pela Novo nome.';
    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->fillForm(['name' => 'Novo nome'])->call('save')->assertHasNoFormErrors()
        ->assertSchemaStateSet(['plan_purchase_notice' => $notice]);
    $editor->fillForm(['footer_notice' => 'Texto de rodapé.'])->call('save')->assertHasNoFormErrors();

    $this->assertDatabaseHas('schools', ['id' => $school->id, 'name' => 'Novo nome', 'plan_purchase_notice' => null]);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']))
        ->assertOk()->assertSee($notice)->assertDontSee('Aviso da outra escola.');
    $this->get(route('public.course', ['school' => $other->slug, 'course' => $otherCourse->slug, 'tab' => 'planos']))
        ->assertOk()->assertSee('Aviso da outra escola.')->assertDontSee($notice);
    $this->get(route('filament.admin.resources.schools.edit', ['record' => $other]))->assertNotFound();
});

test('the school editor rejects purchase notices longer than ten thousand characters', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->fillForm(['plan_purchase_notice' => str_repeat('a', 10001)])
        ->call('save')->assertHasFormErrors(['plan_purchase_notice' => 'max']);

    $this->assertDatabaseHas('schools', ['id' => $course->school_id, 'plan_purchase_notice' => null]);
});

test('the school editor shows the CDN logo and remains restricted to authorized administrators', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create();
    $admin = User::factory()->create();
    $admin->schools()->attach($school);
    $path = 'schools/'.$school->id.'/brand/logo.png';
    schoolMediaDisk($school)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $school->update(['logo_path' => $path]);
    $this->actingAs($admin);
    setAdminPanel();

    $field = Livewire::test(EditSchool::class, ['record' => $school->id])->instance()->getSchemaComponent('form.logo_path');
    $file = array_values($field->getUploadedFiles())[0];
    $url = cdnUrl($path);

    expect($field->isPreviewable())->toBeTrue()
        ->and($file['url'])->toBe($url)
        ->and($file['type'])->toBe('image/png');
    schoolMediaDisk($school)->assertExists($path);
    $otherAdmin = User::factory()->create();
    $otherAdmin->schools()->attach(School::factory()->create());
    $this->actingAs($otherAdmin)->get(SchoolResource::getUrl('edit', ['record' => $school]))->assertNotFound();
    auth()->logout();
    $this->get(SchoolResource::getUrl('edit', ['record' => $school]))->assertRedirect();
});
