<?php

use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Content;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolLogo;
use Dom\HTMLDocument;
use Livewire\Livewire;

test('a school can start with an icon and color without file storage', function (): void {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();

    Livewire::test(CreateSchool::class)
        ->assertSee('Criar com ícone')
        ->fillForm(['name' => 'Escola Horizonte', 'slug' => 'horizonte', 'logo_design' => SchoolLogo::DEFAULT_DESIGN])
        ->call('create')->assertHasNoFormErrors();

    $school = School::where('slug', 'horizonte')->sole();
    expect($school->logo_design)->toEqual(SchoolLogo::DEFAULT_DESIGN)
        ->and($school->logo_path)->toBeNull();
});

test('the editor saves an icon without storage and the public logo follows the school name', function (): void {
    $school = School::factory()->create();
    $other = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();
    $design = ['palette' => 'purple', 'icon' => 'heart'];

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertFormSet(['logo_design' => null])
        ->fillForm(['logo_design' => $design])
        ->call('save')->assertHasNoFormErrors();
    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertFormSet(['logo_design' => $design])
        ->fillForm(['name' => 'Saúde & Arte <script>'])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->logo_design)->toEqual($design);
    $this->get(route('student.login', $school->slug))->assertOk()
        ->assertSee('school-logo-mark')->assertSeeHtml('data-palette="purple"')->assertSee($school->name)
        ->assertDontSeeHtml('Saúde & Arte <script>');
    $this->get(route('student.login', $other->slug))->assertOk()->assertDontSee('school-logo-mark');
    $this->get(route('public.school.terms', $school->slug))->assertOk()->assertSee('school-logo-mark');
    $this->get(route('filament.admin.resources.schools.edit', ['record' => $other]))->assertNotFound();
});

test('a saved school image can be restored after using an icon', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $path = 'schools/'.$school->id.'/brand/logo.png';
    schoolMediaDisk($school)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $school->update(['logo_path' => $path]);
    $login = route('student.login', $school->slug);
    $image = route('student.logo', $school->slug);
    setAdminPanel();

    $editor = Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertFormSet(['logo_design' => null])
        ->fillForm(['logo_design' => SchoolLogo::DEFAULT_DESIGN])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->logo_path)->toBe($path);
    $this->get($login)->assertOk()->assertSee('school-logo-mark')->assertDontSee($image, false);
    $editor->fillForm(['logo_design' => null])->call('save')->assertHasNoFormErrors();

    $this->get($login)->assertOk()->assertSee($image, false)->assertDontSee('school-logo-mark');
    schoolMediaDisk($school)->assertExists($path);
});

test('the school editor rejects invalid logo designs', function (array $design): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->set('data.logo_design', $design)
        ->call('save')->assertHasFormErrors(['logo_design']);

    expect($course->school->refresh()->logo_design)->toBeNull();
})->with([
    'unknown icon' => [['icon' => '../other', 'palette' => 'blue']],
    'unknown palette' => [['icon' => 'heart', 'palette' => 'other']],
    'extra key' => [['url' => 'custom'] + SchoolLogo::DEFAULT_DESIGN],
    'missing icon' => [['palette' => 'teal']],
]);

test('a course shows the school logo once alongside its own cover', function (bool $presentation): void {
    $school = School::factory()->create(['logo_design' => ['palette' => 'emerald', 'icon' => 'briefcase']]);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'presentation_enabled' => $presentation]);
    Content::factory()->for($course)->freeVideo()->create();

    $response = $this->get(route('public.course', [$school->slug, $course->slug]))->assertOk();
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    expect($document->querySelectorAll('.school-logo-mark'))->toHaveCount(1)
        ->and($document->querySelector('.school-logo-mark[data-palette="emerald"] svg'))->not->toBeNull()
        ->and($document->querySelector('.school-logo-mark')->parentElement->textContent)->toContain($school->name);
})->with([true, false]);
