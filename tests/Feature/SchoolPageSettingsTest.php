<?php

use App\Filament\Resources\Schools\Pages\CreateSchool;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolBanners;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('the school owner chooses a gallery photo and personalizes the storefront without storage', function (): void {
    $faq = [['question' => 'Como entrar?', 'answer' => 'Use o link do aluno.']];
    $school = School::factory()->create(['faq' => $faq]);
    $courses = Course::factory()->for($school)->count(2)->create(['status' => 'published']);
    $this->actingAs(User::factory()->hasAttached($school)->create());
    setAdminPanel();
    $settings = [
        'title' => 'Cursos para o seu futuro',
        'description' => 'Aprenda no seu ritmo.',
        'banner' => 'biblioteca',
        'testimonials' => $school->school_page['testimonials'],
        'show_prices' => true,
        'show_whatsapp' => false,
        'highlights' => [['title' => 'Aulas práticas', 'description' => 'Exercícios em todas as aulas.']],
        'featured_course_ids' => [$courses->last()->id, $courses->first()->id],
    ];

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSeeText(['Página da escola', 'Foto de abertura', 'Botão flutuante do WhatsApp'])
        ->assertSeeHtml('id="pagina-da-escola"')->assertSee(SchoolBanners::url('biblioteca'))
        ->assertDontSeeHtml('type="file"')
        ->assertFormSet(['school_page.banner' => 'estudos', 'school_page.show_prices' => false, 'school_page.show_whatsapp' => true])
        ->fillForm(['school_page' => $settings])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->school_page)->toEqual($settings)
        ->and($school->school_page['show_prices'])->toBeTrue()
        ->and($school->school_page['show_whatsapp'])->toBeFalse()
        ->and($school->faq)->toBe($faq);
    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertFormSet(['school_page.banner' => 'biblioteca', 'school_page.show_whatsapp' => false])
        ->fillForm(['name' => 'Escola Renovada'])->call('save')->assertHasNoFormErrors();
    expect($school->refresh()->school_page)->toEqual($settings)
        ->and($school->faq)->toBe($faq);
});

test('the editor rejects arbitrary banner paths and preserves the current selection', function (): void {
    [$course] = managedCourse();
    $course->school->update(['school_page' => ['banner' => 'celular']]);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->set('data.school_page.banner', '../../imagem.png')
        ->call('save')->assertHasFormErrors(['school_page.banner' => 'in']);

    expect($course->school->refresh()->school_page)->toBe(['banner' => 'celular']);
});

test('the school cannot select a course from another school for its storefront', function (): void {
    [$course] = managedCourse();
    $original = $course->school->school_page;
    $other = Course::factory()->create(['status' => 'published']);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->set('data.school_page.featured_course_ids', [$other->id])
        ->call('save')->assertHasErrors();

    expect($course->school->refresh()->school_page)->toBe($original);
});

test('the editor drops an unavailable featured course without losing other settings', function (): void {
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $school = $course->school;
    $school->update(['school_page' => ['featured_course_ids' => [$course->id], 'title' => 'Cursos da escola']]);
    $course->update(['status' => 'archived']);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertFormSet(['school_page.featured_course_ids' => []])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->school_page['title'])->toBe('Cursos da escola')
        ->and($school->school_page['featured_course_ids'])->toBe([]);
});

test('the school page only accepts supported options and published courses', function (array $settings): void {
    $school = School::factory()->create();

    $original = $school->school_page;
    expect(fn () => $school->update(['school_page' => $settings]))->toThrow(ValidationException::class);
    expect($school->refresh()->school_page)->toBe($original);
})->with([
    'private file path' => [['banner_path' => '/private.png']],
    'external URL' => [['banner' => 'https://other.test/image.webp']],
    'missing courses' => [['featured_course_ids' => [1]]],
    'incomplete highlight' => [['highlights' => [['title' => 'Só título']]]],
]);

test('the form does not accept a new logo path while the icon editor remains available', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $course->school_id])
        ->assertSeeText('Criar com ícone')->assertDontSeeHtml('type="file"')
        ->set('data.logo_path', ['schools/other/brand/outside.png'])
        ->call('save')->assertHasNoFormErrors();

    expect($course->school->refresh()->logo_path)->toBeNull();
});

test('a school with a legacy logo only shows a read-only preview and preserves the original file', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $path = "schools/{$school->id}/brand/saved.png";
    schoolMediaDisk($school)->put($path, UploadedFile::fake()->image('logo.png')->get());
    $school->update(['logo_path' => $path]);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertSee(route('preview.school-logo', $school))->assertDontSeeHtml('type="file"')
        ->set('data.logo_path', [UploadedFile::fake()->image('replacement.png')])
        ->call('save')->assertHasNoFormErrors();

    expect($school->refresh()->logo_path)->toBe($path)
        ->and(schoolMediaDisk($school)->allFiles())->toBe([$path]);
});

test('creating a school uses the icon editor and disregards a supplied logo path', function (): void {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();

    Livewire::test(CreateSchool::class)
        ->assertSeeText('Criar com ícone')->assertDontSeeHtml('type="file"')
        ->fillForm(['name' => 'Escola Jardim', 'slug' => 'escola-jardim'])
        ->set('data.logo_path', ['schools/other/brand/logo.png'])
        ->call('create')->assertHasNoFormErrors();

    expect(School::where('slug', 'escola-jardim')->sole()->logo_path)->toBeNull();
});
