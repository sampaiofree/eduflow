<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseFiles;
use Dom\HTMLDocument;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('guests are directed to the administrative login', function (): void {
    $this->get('/admin/courses')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});
test('an administrator can only see and select authorized schools', function (): void {
    $user = User::factory()->create();
    $school = School::factory()->create();
    $other = School::factory()->create();
    $user->schools()->attach($school);
    $this->actingAs($user);
    $this->get('/admin/schools')->assertOk()->assertSee($school->name)->assertDontSee($other->name);
    $this->post(route('admin.context'), ['school_id' => $other->id])->assertNotFound();
    $this->post(route('admin.context'), ['school_id' => $school->id])->assertRedirect('/admin/courses');
});

test('the storage menu links to the selected school after the schools menu', function (): void {
    [$firstSchool, $secondSchool] = School::factory()->count(2)->create();
    $user = User::factory()->hasAttached([$firstSchool, $secondSchool])->create();
    $schoolsUrl = route('filament.admin.resources.schools.index');
    $firstStorageUrl = route('filament.admin.resources.schools.storage', $firstSchool);
    $secondStorageUrl = route('filament.admin.resources.schools.storage', $secondSchool);

    $response = $this->actingAs($user)->withSession(['school_context_id' => $secondSchool->id])
        ->get($secondStorageUrl)->assertOk()
        ->assertDontSee('href="'.$firstStorageUrl.'"', false);

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $schoolsLink = $document->querySelector('.fi-sidebar-nav a[href="'.$schoolsUrl.'"]');
    $storageLink = $schoolsLink?->parentElement?->nextElementSibling?->querySelector('a');

    expect($storageLink?->getAttribute('href'))->toBe($secondStorageUrl);
    expect(trim($storageLink->textContent))->toBe('Armazenamento');
    expect($storageLink->getAttribute('aria-current'))->toBe('page');
    expect($schoolsLink->hasAttribute('aria-current'))->toBeFalse();
});

test('the storage menu is hidden until a school is selected', function (): void {
    $schools = School::factory()->count(2)->create();
    $user = User::factory()->hasAttached($schools)->create();

    $this->actingAs($user)->get(route('filament.admin.resources.schools.index'))
        ->assertOk()->assertDontSeeText('Armazenamento');
});

test('a school admin cannot open user management or edit another school course', function (): void {
    $user = User::factory()->create();
    $school = School::factory()->create();
    $user->schools()->attach($school);
    $other = Course::factory()->create();
    $this->actingAs($user);
    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/courses/'.$other->id.'/edit')->assertNotFound();
});
test('the dashboard and editor render their operational controls', function (): void {
    [$course] = managedCourse();
    $this->get('/admin')->assertOk()->assertSee('Cursos da escola');
    $this->get('/admin/courses/'.$course->id.'/edit')
        ->assertOk()
        ->assertSee('Publicar')
        ->assertSee('Duplicar')
        ->assertSeeInOrder(['Dados do curso', 'Apostilas', 'Videoaulas', 'Certificados', 'Planos', 'Nome do curso']);
});
test('a course can be created with only a name and slug', function (): void {
    $admin = User::factory()->create(['is_superadmin' => true]);
    $school = School::factory()->create();
    $this->actingAs($admin);
    setAdminPanel();
    Livewire::test(CreateCourse::class)->fillForm(['title' => 'Administração', 'slug' => 'administracao'])->call('create')->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['school_id' => $school->id, 'title' => 'Administração', 'status' => 'draft']);
});
test('a lesson can be created from a course relation manager', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(CreateAction::class, data: ['title' => 'Primeira aula', 'is_free' => false, 'status' => 'draft'])->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('contents', ['course_id' => $course->id, 'school_id' => $course->school_id, 'type' => 'video', 'title' => 'Primeira aula', 'is_free' => false]);
});
test('plan editing converts reais into integer cents and saves external link', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(CreateAction::class, data: ['name' => 'Profissional', 'price_cents' => '49,90', 'status' => 'active', 'checkout_url' => 'https://checkout.example.test/profissional', 'delivery_info' => 'Entrega externa', 'button_text' => 'Escolher plano', 'highlight_text' => 'Recomendado', 'benefits' => [], 'certificate_ids' => []])->assertHasNoTableActionErrors();
    $this->assertDatabaseHas('plans', ['course_id' => $course->id, 'price_cents' => 4990, 'status' => 'active']);
});
test('the certificate table displays certificates and their linked plans', function (): void {
    [$course] = managedCourse();
    $certificate = Certificate::factory()->for($course)->create(['title' => 'Certificado de formação']);
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Plano profissional']);
    $certificate->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    setAdminPanel();

    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertOk()
        ->assertCanSeeTableRecords([$certificate])
        ->assertSee('Plano profissional')
        ->assertSee('Com oferta ativa');
});

test('the certificate form saves multiple uploads in their submitted order', function (): void {
    Repeater::fake();
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(CreateAction::class, data: [
            'title' => 'Certificado de formação',
            'hours' => 40,
            'status' => 'draft',
            'model_images' => [
                ['path' => [UploadedFile::fake()->image('frente.png', 1800, 1200)], 'label' => 'Frente'],
                ['path' => [UploadedFile::fake()->image('verso.png')], 'label' => 'Verso'],
            ],
        ])
        ->assertHasNoTableActionErrors();

    $certificate = $course->certificates()->sole();
    expect(array_column($certificate->modelImages(), 'label'))->toBe(['Frente', 'Verso']);
    $disk = schoolMediaDisk($course);
    [$front, $back] = $certificate->modelImages();
    $disk->assertExists([$front['path'], $front['thumbnail'], $back['path']]);
    expect($disk->allFiles('schools/'.$course->school_id.'/courses/'.$course->id.'/certificates'))->toHaveCount(3);
    expect($back['thumbnail'])->toBe($back['path']);
    foreach ([$front['path'] => 1600, $front['thumbnail'] => 480, $back['path'] => 10] as $path => $width) {
        $info = getimagesizefromstring($disk->get($path));
        expect($info[0])->toBe($width)->and($info['mime'])->toBe('image/webp');
    }
});

test('the certificate form can add to and reorder a legacy certificate image', function (): void {
    Repeater::fake();
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $original = app(CourseFiles::class)->store(UploadedFile::fake()->image('frente.png'), $course, 'certificates');
    $certificate = Certificate::factory()->for($course)->create(['model_image_path' => $original]);

    $form = Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction(EditAction::class, $certificate);
    expect(array_values($form->get('mountedActions.0.data.model_images.0.path')))->toBe([$original]);

    $form
        ->setTableActionData(['model_images' => [
            ['path' => [UploadedFile::fake()->image('verso.png')], 'label' => 'Verso'],
            ['path' => [$original], 'label' => 'Frente'],
        ]])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $updated = $certificate->fresh();
    expect(array_column($updated->modelImages(), 'label'))->toBe(['Verso', 'Frente']);
    expect($updated->modelImages()[1]['path'])->toBe($original);
    expect($updated->model_image_path)->toBe($updated->modelImages()[0]['path']);
});

test('the certificate form refuses an existing file that belongs to a different certificate', function (): void {
    Repeater::fake();
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    Certificate::factory()->for($course)->create(['model_image_path' => $path]);
    $certificate = Certificate::factory()->for($course)->create();

    Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(EditAction::class, $certificate, data: ['model_images' => [['path' => [$path]]]])
        ->assertHasTableActionErrors(['model_images.0.path']);

    expect($certificate->fresh()->modelImages())->toBeEmpty();
});
test('the import screen previews before writing and confirms the batch', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(ImportContents::class, ['record' => $course->id])->set('text', "Introdução\n# Fundamentos\nComunicação")->call('analyse')->assertHasNoErrors()->assertSet('analysed', true)->assertSee('Revise 2 conteúdos')->call('confirm')->assertHasNoErrors();
    expect($course->contents()->count())->toBe(2);
    expect($course->modules()->count())->toBe(1);
});
test('inactive administrative accounts lose access', function (): void {
    $user = User::factory()->create(['status' => 'inactive', 'is_superadmin' => true]);
    $this->actingAs($user);
    $this->get('/admin/courses')->assertForbidden();
});
