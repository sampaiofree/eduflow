<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Content;
use App\Models\Module;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Auth\Pages\EditProfile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('publishing through the editor enforces the domain validation', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(EditCourse::class, ['record' => $course->id])->callAction('publish')->assertNotified('Confira os dados antes de continuar');
    expect($course->fresh()->status)->toBe('draft');
    Plan::factory()->for($course)->active()->create();
    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->assertSee('Configure o modelo de certificado da escola')
        ->callAction('publish')->assertNotified('Confira os dados antes de continuar');
    expect($course->refresh()->status)->toBe('draft');
    configureSchoolCertificate($course->school);
    Livewire::test(EditCourse::class, ['record' => $course->id])->callAction('publish')->assertNotified('Curso publicado');
    expect($course->fresh()->status)->toBe('published');
});

test('the published course editor offers both public models in new tabs', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    $routeParameters = ['school' => $course->school->slug, 'course' => $course->slug];

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->callAction('publish')
        ->assertSee('Abrir página')
        ->assertActionHasLabel('public-comercial', 'Comercial')
        ->assertActionHasUrl('public-comercial', route('public.course', $routeParameters + ['inicio' => 'comercial']))
        ->assertActionShouldOpenUrlInNewTab('public-comercial')
        ->assertActionHasLabel('public-minimalista', 'Minimalista')
        ->assertActionHasUrl('public-minimalista', route('public.course', $routeParameters + ['inicio' => 'minimalista']))
        ->assertActionShouldOpenUrlInNewTab('public-minimalista');
});

test('the course editor hides its public page menu for unpublished courses', function (string $status): void {
    [$course] = managedCourse();
    setAdminPanel();
    $course->update(['status' => $status]);

    Livewire::test(EditCourse::class, ['record' => $course->id])->assertDontSee('Abrir página');
})->with(['draft', 'archived']);

test('editing a free video preserves the URL hidden from public serialization', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $video = Content::factory()->for($course)->freeVideo()->create();
    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(EditAction::class, $video, data: ['title' => 'Título revisado'])->assertHasNoTableActionErrors();
    expect($video->fresh()->video_url)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
});
test('a plan can be edited without losing its benefits or cent precision', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $plan = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'benefits' => ['Aulas básicas', 'Materiais de apoio']]);
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(EditAction::class, $plan, data: ['name' => 'Básico revisado'])->assertHasNoTableActionErrors();
    expect($plan->fresh()->price_cents)->toBe(990);
    expect($plan->fresh()->benefits)->toBe(['Aulas básicas', 'Materiais de apoio']);
});
test('module management can reorder rename and remove while preserving items', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $one = Module::factory()->for($course)->create(['type' => 'video', 'sort_order' => 1]);
    $two = Module::factory()->for($course)->create(['type' => 'video', 'sort_order' => 2]);
    $item = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $one->id]);
    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction('modules', data: ['modules' => [['id' => $two->id, 'title' => 'Revisado']]])->assertHasNoTableActionErrors();
    expect($two->fresh()->title)->toBe('Revisado');
    expect($two->fresh()->sort_order)->toBe(1);
    expect($item->fresh()->module_id)->toBeNull();
});
test('deleting content from the relation manager invokes the protected operation', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create();
    Livewire::test(PdfsRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->callTableAction(DeleteAction::class, $content)->assertHasNoTableActionErrors()->assertNotified();
    $this->assertDatabaseMissing('contents', ['id' => $content->id]);
});
test('a school admin cannot elevate its own role with the user editor', function (): void {
    $user = User::factory()->create();
    $user->schools()->attach(School::factory()->create());
    $this->actingAs($user);
    setAdminPanel();
    Livewire::test(EditUser::class, ['record' => $user->id])->assertForbidden();
    expect($user->fresh()->is_superadmin)->toBeFalse();
});

test('creating a regular administrator rejects multiple school assignments', function (): void {
    setAdminPanel();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $schools = School::factory()->count(2)->create();

    Livewire::test(CreateUser::class)->fillForm([
        'name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaSegura123',
        'is_superadmin' => false, 'schools' => $schools->modelKeys(),
    ])->call('create')->assertHasFormErrors(['schools' => 'max']);

    $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);
});

test('changing an administrator email requires verification of the new address', function (): void {
    setAdminPanel();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $owner = User::factory()->hasAttached(School::factory()->create())->create();

    Livewire::test(EditUser::class, ['record' => $owner->id])
        ->fillForm(['email' => 'changed@example.test'])->call('save')->assertHasNoFormErrors();

    expect($owner->refresh()->email)->toBe('changed@example.test')
        ->and($owner->email_verified_at)->toBeNull();
});

test('reassigning an administrator replaces the previous school and superadmins keep global access', function (): void {
    setAdminPanel();
    $root = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($root);
    [$first, $second] = School::factory()->count(2)->create();
    $admin = User::factory()->hasAttached($first)->create();
    $page = Livewire::test(EditUser::class, ['record' => $admin->id]);
    $page->fillForm(['schools' => [$first->id, $second->id]])->call('save')->assertHasFormErrors(['schools' => 'max']);
    expect($admin->schools()->sole()->is($first))->toBeTrue();

    $page->fillForm(['schools' => [$second->id]])->call('save')->assertHasNoFormErrors();
    expect($admin->schools()->sole()->is($second))->toBeTrue();
    expect($root->canManageSchool($first->id))->toBeTrue();
    expect($root->canManageSchool($second->id))->toBeTrue();
});
test('reserved school slugs cannot be created through the form', function (): void {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();
    Livewire::test(CreateSchool::class)->fillForm(['name' => 'Escola', 'slug' => 'admin', 'primary_color' => '#06498F', 'cta_color' => '#087E30', 'status' => 'active'])->call('create')->assertHasFormErrors(['slug']);
    expect(School::count())->toBe(0);
});
test('an inactive or unsafe plan URL is rejected before an offer is saved', function (string $url): void {
    [$course] = managedCourse();
    expect(fn () => app(CourseRecordWriter::class)->save($course, Plan::class, ['name' => 'Oferta', 'price_cents' => 990, 'status' => 'active', 'checkout_url' => $url, 'delivery_info' => 'Entrega externa']))->toThrow(ValidationException::class);
    expect($course->plans()->count())->toBe(0);
})->with(['http://checkout.example.test', 'javascript:alert(1)', 'https://user:secret@checkout.example.test']);
test('variants remain available only in authenticated preview', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $this->get(route('preview.course', ['course' => $course, 'tab' => 'planos', 'inicio' => 'comercial', 'planos' => 'compactos']))->assertOk()->assertSee('Ver benefícios')->assertSee('inicio=comercial');
    $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos', 'planos' => 'compactos']))->assertOk()->assertDontSee('Ver benefícios');
});
test('the initial administrator command uses an entered password without a seeded credential', function (): void {
    $this->artisan('eduflow:admin', ['email' => 'owner@example.test', '--name' => 'Responsável'])->expectsQuestion('Senha (mínimo de 8 caracteres, letras e números)', 'Senha123')->assertSuccessful();
    $user = User::where('email', 'owner@example.test')->firstOrFail();
    expect($user->is_superadmin)->toBeTrue();
    expect(Hash::check('Senha123', $user->password))->toBeTrue();
});

test('profile updates cannot inject administrative privileges or school memberships', function (): void {
    $user = User::factory()->create();
    $school = School::factory()->create();
    $otherSchool = School::factory()->create();
    $user->schools()->attach($school);
    $this->actingAs($user);
    setAdminPanel();
    Livewire::test(EditProfile::class)
        ->set('data.is_superadmin', true)
        ->set('data.schools', [$otherSchool->id])
        ->call('save')->assertHasNoFormErrors();
    expect($user->fresh()->is_superadmin)->toBeFalse();
    expect($user->schools()->pluck('schools.id')->all())->toBe([$school->id]);
});
