<?php

use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Content;
use App\Models\Module;
use App\Services\CourseCover;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('a new course starts with an editable blue book cover without storage', function (): void {
    [$existing] = managedCourse();
    setAdminPanel();

    Livewire::test(CreateCourse::class)
        ->assertFormSet(['cover_design.palette' => 'blue', 'cover_design.icon' => 'book-open'])
        ->assertDontSee('Capa horizontal')
        ->fillForm(['title' => 'Introdução à Música', 'slug' => 'musica'])
        ->call('create')->assertHasNoFormErrors();

    $course = $existing->school->courses()->where('slug', 'musica')->sole();
    expect($course->cover_design)->toEqual(CourseCover::DEFAULT_DESIGN)
        ->and($course->cover_path)->toBeNull();
});

test('a saved image survives ordinary edits and is only replaced visually by an explicit cover design', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $course = app(CourseRecordWriter::class)->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('original.png', 960, 540)]);
    $original = $course->cover_path;
    $variants = $course->cover_variants;
    $design = ['version' => 1, 'palette' => 'emerald', 'icon' => 'table-cells', 'category' => 'Produtividade'];

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->assertSee('Personalizar capa')->assertDontSee('Capa horizontal')
        ->fillForm(['title' => 'Excel na Prática'])->call('save')->assertHasNoFormErrors();
    expect($course->refresh()->coverDesign())->toBeNull();

    $editor->fillForm(['cover_design' => $design])->call('save')->assertHasNoFormErrors();
    expect($course->refresh()->cover_design)->toEqual($design)
        ->and($course->cover_path)->toBe($original)
        ->and($course->cover_variants)->toEqual($variants);
    schoolMediaDisk($course)->assertExists($original);
    Livewire::test(EditCourse::class, ['record' => $course->id])->assertFormSet(['cover_design' => $design]);

    $copy = app(CourseDuplication::class)->duplicate($course);
    expect($copy->cover_design)->toEqual($design)->and($copy->cover_path)->toBeNull();
    $copy->update(['cover_design' => CourseCover::DEFAULT_DESIGN]);
    expect($course->refresh()->cover_design)->toEqual($design);
});

test('the editor rejects invalid cover settings', function (array $invalid): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->set('data.cover_design', $invalid + CourseCover::DEFAULT_DESIGN)
        ->call('save')->assertHasFormErrors(['cover_design']);

    expect($course->refresh()->cover_design)->toBeNull();
})->with([
    'palette' => [['palette' => 'custom']],
    'icon' => [['icon' => '../outside']],
    'category' => [['category' => str_repeat('á', 33)]],
    'version' => [['version' => 2]],
    'unexpected key' => [['url' => 'custom']],
]);

test('the public and preview covers use the current title and only count visible content', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['title' => 'Saúde e gestão', 'presentation_enabled' => true, 'cover_design' => [
        'version' => 1, 'palette' => 'teal', 'icon' => 'heart', 'category' => '<b>Formação</b>',
    ]]);
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    Content::factory()->for($course)->freeVideo()->create(['module_id' => $module->id]);
    Content::factory()->for($course)->create(['type' => 'video']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.course', [$course->school->slug, $course->slug]);

    $page = $this->get($url)->assertOk()->assertSee('1 aula  /  1 módulo')
        ->assertSee('<b>Formação</b>')->assertDontSeeHtml('<b>Formação</b>')->assertDontSee('course-hero-image');
    $document = HTMLDocument::createFromString($page->getContent());
    expect($document->querySelectorAll('h1'))->toHaveCount(1)
        ->and($document->querySelector('[data-palette="teal"] h1')->textContent)->toBe('Saúde e gestão');
    $this->get(route('preview.course', $course))->assertOk()->assertSee('2 aulas  /  1 módulo');

    $course->update(['title' => 'Gestão da Saúde']);
    Content::factory()->for($course)->freeVideo()->create(['module_id' => $module->id]);
    $this->get($url)->assertOk()->assertSee('Gestão da Saúde')->assertSee('2 aulas  /  1 módulo');
});

test('each cover palette and icon can be rendered with a long accented title and no counters', function (): void {
    foreach (array_keys(CourseCover::PALETTES) as $palette) {
        foreach (array_keys(CourseCover::ICONS) as $icon) {
            $this->view('public.cover-design', [
                'design' => compact('palette', 'icon') + CourseCover::DEFAULT_DESIGN,
                'coverTitle' => str_repeat('É', 255),
                'coverSummary' => '',
            ])->assertSee('data-palette="'.$palette.'"', false)->assertSee('<svg', false)->assertDontSee('course-art-summary');
        }
    }
});
