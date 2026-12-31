<?php

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Pages\EditMaterial;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Module;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseDuplication;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\MaterialPages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function stageVisualPages(Course $course, array $names, ?Content $content = null): array
{
    $edition = (string) Str::uuid();
    $rows = array_map(fn (string $name): array => ['token' => app(MaterialPages::class)->stage($course, $content, $edition, UploadedFile::fake()->image($name, 800, 1200))['token']], $names);

    return ['material_pages' => $rows, 'material_edition' => $edition];
}

function createVisualMaterial(Course $course, array $attributes = []): Content
{
    return app(CourseRecordWriter::class)->save($course, Content::class, $attributes + [
        'type' => 'pdf', 'material_format' => 'images', 'access_level' => 'public', 'title' => 'Apostila visual', 'status' => 'published',
    ] + stageVisualPages($course, ['1.png', '2.jpg', '10.png']));
}

function createDetailedVisualMaterial(Course $course): Content
{
    $edition = (string) Str::uuid();
    $file = UploadedFile::fake()->createWithContent('detalhes.png', file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $staged = app(MaterialPages::class)->stage($course, null, $edition, $file);

    return app(CourseRecordWriter::class)->save($course, Content::class, [
        'type' => 'pdf', 'material_format' => 'images', 'access_level' => 'public', 'title' => 'Apostila detalhada', 'status' => 'published',
        'material_pages' => [['token' => $staged['token']]], 'material_edition' => $edition,
    ]);
}

test('a registered reader uses direct public image URLs when a domain is configured', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createVisualMaterial($course, ['access_level' => 'registered']);
    $course->school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $course->update(['capture_enabled' => true, 'status' => 'published']);
    $page = $material->pages()->firstOrFail();
    $url = route('public.course', [$course->school->slug, $course->slug, 'apostilas', $material->id]);

    $this->get($url)->assertOk()->assertDontSee($page->image_path, false);
    $registration = $this->postJson(route('public.registration.store', [$course->school->slug, $course->slug]), ['name' => 'Visitante', 'whatsapp' => '(62) 9577-2922', 'commercial_contact_allowed' => true]);
    $registration->assertOk();
    $cookie = 'eduflow_access_'.$course->school_id;
    $this->withCookie($cookie, $registration->getCookie($cookie)->getValue());
    $response = $this->get($url)->assertOk();

    expect($response->viewData('materialReader')['pages'][0]['url'])->toBe('https://media.example.test/'.($page->reading_path ?? $page->image_path));
    expect($response->viewData('materialReader')['source'])->toBe('r2');
});

test('the course administration previews individual failures and saves a naturally ordered visual booklet', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $this->get(CourseResource::getUrl('material', ['record' => $course]))->assertOk()->assertSee('Salvar apostila');

    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->assertSet('data.status', 'draft')
        ->set('data.title', 'Sequência ilustrada')
        ->set('data.status', 'published')
        ->set('data.access_level', 'public')
        ->set('data.material_format', 'images');
    foreach (['10.png', '2.png', '1.png'] as $filename) {
        $form->set('pendingImage', UploadedFile::fake()->image($filename, 800, 1200))->call('stagePage', $filename);
    }
    $form->set('pendingImage', UploadedFile::fake()->createWithContent('3.png', '<html>'))
        ->call('stagePage', '3.png')
        ->call('finishBatch')
        ->assertSeeInOrder(['1.png', '2.png', '3.png', '10.png']);
    expect($form->get('pages')[2]['error'])->toBeString();

    $form->call('save')->assertHasErrors('pages');
    $this->assertDatabaseMissing('contents', ['title' => 'Sequência ilustrada']);
    $form->call('removePage', $form->get('pages')[2]['key'])->call('save')->assertRedirect();

    $material = $course->contents()->sole();
    expect($material->pages()->pluck('original_filename')->all())->toBe(['1.png', '2.png', '10.png']);
    $firstPage = $material->pages()->firstOrFail();
    $bytes = schoolMediaDisk($course)->get($firstPage->image_path);
    expect(getimagesizefromstring($bytes))->toMatchArray([0 => 800, 1 => 1200, 'mime' => 'image/webp']);
    schoolMediaDisk($course)->assertExists($firstPage->thumbnail_path);
});

test('the material editor accepts fifty images in a batch and rejects a fifty-first image', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->fillForm(['title' => 'Apostila com cinquenta páginas', 'access_level' => 'public', 'material_format' => 'images'])
        ->assertSee('Até 50 arquivos por lote');

    foreach (range(1, 50) as $number) {
        $filename = $number.'.png';
        $form->set('pendingImage', UploadedFile::fake()->image($filename, 32, 48))->call('stagePage', $filename);
    }

    $form->assertHasNoErrors()->assertCount('pages', 50)
        ->call('stagePage', '51.png')->assertHasErrors('pages')
        ->assertSee('Este lote atingiu o limite de arquivos.')
        ->assertCount('pages', 50);
    expect(schoolMediaDisk($course)->allFiles())->toHaveCount(100);

    $form->call('finishBatch')->assertSet('batchSize', 0)
        ->call('save')->assertHasNoErrors()->assertRedirect();
    expect($course->contents()->sole()->pages()->count())->toBe(50);
});

test('the material editor saves and reopens pages moved by drag or position', function (string $method, int $source, int $position, array $expected): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $material = createVisualMaterial($course);
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id, 'material' => (string) $material->id]);
    $pages = $form->get('pages');

    $form->call($method, $pages[$source]['key'], $position)->assertHasNoErrors();

    expect($form->get('pages'))->toBe(array_map(fn (int $index): array => $pages[$index], $expected));
    expect($material->pages()->pluck('id')->all())->toBe(array_column($pages, 'id'));
    $form->call('save')->assertHasNoErrors()->assertRedirect();
    expect($material->pages()->pluck('id')->all())->toBe(array_map(fn (int $index): int => $pages[$index]['id'], $expected));
    $reopened = Livewire::test(EditMaterial::class, ['record' => $course->id, 'material' => (string) $material->id]);
    expect(array_column($reopened->get('pages'), 'id'))->toBe(array_map(fn (int $index): int => $pages[$index]['id'], $expected));
})->with([
    'drag to start' => ['sortPage', 2, 0, [2, 0, 1]],
    'drag to middle' => ['sortPage', 0, 1, [1, 0, 2]],
    'drag to end' => ['sortPage', 0, 2, [1, 2, 0]],
    'move to first position' => ['movePageToPosition', 2, 1, [2, 0, 1]],
    'move to middle position' => ['movePageToPosition', 0, 2, [1, 0, 2]],
    'move to last position' => ['movePageToPosition', 0, 3, [1, 2, 0]],
    'keep current position' => ['movePageToPosition', 1, 2, [0, 1, 2]],
]);

test('invalid page positions leave the sequence unchanged', function (mixed $position): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $material = createVisualMaterial($course);
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id, 'material' => (string) $material->id]);
    $pages = $form->get('pages');

    $form->call('movePageToPosition', $pages[0]['key'], $position)
        ->assertHasErrors('pagePosition')
        ->assertSee('Informe uma posição inteira entre 1 e 3.');

    expect($form->get('pages'))->toBe($pages);
    expect($material->pages()->pluck('id')->all())->toBe(array_column($pages, 'id'));
    $form->call('movePageToPosition', $pages[0]['key'], '3')->assertHasNoErrors();
})->with([
    'empty' => [''],
    'zero' => [0],
    'negative' => [-1],
    'past the last page' => [4],
    'fractional' => ['1.5'],
    'not numeric' => ['abc'],
    'null' => [null],
    'array' => [[]],
]);

test('manual ordering survives new batches replacements and the existing move buttons', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->fillForm(['title' => 'Ordem manual', 'access_level' => 'public', 'material_format' => 'images']);
    foreach (['10.png', '2.png', '1.png'] as $filename) {
        $form->set('pendingImage', UploadedFile::fake()->image($filename, 32, 48))->call('stagePage', $filename);
    }
    $pages = $form->get('pages');

    $form->call('movePageToPosition', $pages[2]['key'], 2)->call('finishBatch')
        ->set('pendingImage', UploadedFile::fake()->image('substituta.png', 32, 48))
        ->call('stagePage', 'substituta.png', $pages[2]['key'])
        ->set('pendingImage', UploadedFile::fake()->image('0.png', 32, 48))
        ->call('stagePage', '0.png')->call('finishBatch')->assertHasNoErrors();

    expect(array_column($form->get('pages'), 'original_filename'))->toBe(['10.png', 'substituta.png', '2.png', '0.png']);
    expect($form->get('pages')[1]['key'])->toBe($pages[2]['key']);
    $form->call('movePage', $pages[2]['key'], 'up');
    expect(array_column($form->get('pages'), 'original_filename'))->toBe(['substituta.png', '10.png', '2.png', '0.png']);
    $form->call('movePage', $pages[2]['key'], 'down');
    expect(array_column($form->get('pages'), 'original_filename'))->toBe(['10.png', 'substituta.png', '2.png', '0.png']);
    $form->call('save')->assertHasNoErrors()->assertRedirect();
    expect($course->contents()->sole()->pages()->pluck('original_filename')->all())->toBe(['10.png', 'substituta.png', '2.png', '0.png']);
});

test('page reordering cannot bypass revoked course access', function (string $method, int $position): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $user = User::factory()->create();
    $user->schools()->attach($course->school_id);
    $this->actingAs($user);
    setAdminPanel();
    $material = createVisualMaterial($course);
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id, 'material' => (string) $material->id]);
    $pages = $form->get('pages');
    $user->schools()->detach($course->school_id);

    $form->call($method, $pages[0]['key'], $position)->assertNotFound();

    expect($material->pages()->pluck('id')->all())->toBe(array_column($pages, 'id'));
})->with([
    'drag' => ['sortPage', 2],
    'position' => ['movePageToPosition', 3],
]);

test('published image edits preserve identity, order and the previous revision on failure', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createVisualMaterial($course);
    $course->update(['status' => 'published']);
    [$first, $second, $third] = $material->pages()->get()->all();
    $oldUrl = visualPageUrl($course, $material, $first);
    $writer = app(CourseRecordWriter::class);

    expect(fn () => $writer->save($course, Content::class, ['material_pages' => [['id' => $third->id], ['id' => $first->id, 'token' => 'invalid']], 'material_revision' => 1], $material))
        ->toThrow(ValidationException::class);
    expect($material->fresh()->file_version)->toBe(1);
    expect($material->pages()->pluck('id')->all())->toBe([$first->id, $second->id, $third->id]);
    $this->get($oldUrl)->assertOk();

    $staged = stageVisualPages($course, ['substituta.png', 'nova.png'], $material);
    [$replacement, $new] = $staged['material_pages'];
    $staged['material_pages'] = [['id' => $third->id], ['id' => $first->id] + $replacement, $new];
    $result = $writer->save($course, Content::class, $staged + ['material_revision' => 1], $material);

    expect($result->file_version)->toBe(2);
    expect($result->pages()->pluck('original_filename')->all())->toBe(['10.png', 'substituta.png', 'nova.png']);
    expect($result->pages()->get()[1]->id)->toBe($first->id);
    $this->get($oldUrl)->assertNotFound();
    $this->get(visualPageUrl($course, $result, $first))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(fn () => $writer->save($course, Content::class, ['material_pages' => [], 'material_revision' => 1], $material))->toThrow(ValidationException::class);
    expect(fn () => $writer->save($course, Content::class, ['material_pages' => [], 'material_revision' => 2], $material))->toThrow(ValidationException::class);
    expect($material->pages()->count())->toBe(3);
});

test('the material editor renames a booklet without requiring its pages again', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $material = Content::factory()->for($course)->freeVisual()->create();
    $page = $material->pages()->sole();

    Livewire::test(EditMaterial::class, ['record' => $course->id, 'material' => (string) $material->id])
        ->set('data.title', 'Apostila renomeada')->call('save')->assertRedirect();

    expect($material->fresh()->title)->toBe('Apostila renomeada')
        ->and($material->pages()->sole()->id)->toBe($page->id)
        ->and($material->fresh()->file_version)->toBe($material->file_version);
});

test('replacing pages keeps the booklet address and switching to premium blocks public EduFlow delivery', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = Content::factory()->for($course)->freeVisual()->create();
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $reader = route('public.course', [$course->school->slug, $course->slug, 'apostilas', $material->id]);
    $previousUrl = visualPageUrl($course, $material, $material->pages()->sole());
    $writer = app(CourseRecordWriter::class);

    $updated = $writer->save($course, Content::class, stageVisualPages($course, ['nova.png'], $material), $material);
    expect($updated->id)->toBe($material->id);
    $this->get($reader)->assertOk()->assertSee('imageReader', false);
    $this->get($previousUrl)->assertNotFound();
    $pageUrl = visualPageUrl($course, $updated, $updated->pages()->sole());
    $this->get($pageUrl)->assertOk();

    $paid = $writer->save($course, Content::class, ['access_level' => 'paid'], $updated);
    expect($paid->material_format)->toBe('images')->and($paid->pages()->exists())->toBeTrue();
    $this->get($pageUrl)->assertNotFound();
    $this->get($reader)->assertRedirect();
});

test('a private page uses school registration and an authorized preview without exposing storage paths', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['privacy_url' => 'https://example.test/privacidade']);
    $module = Module::factory()->for($course)->create(['type' => 'pdf', 'title' => 'Fundamentos']);
    $pdf = Content::factory()->for($course)->freeVisual()->create(['title' => 'Versão pública', 'module_id' => $module->id]);
    $material = createVisualMaterial($course, ['access_level' => 'registered', 'module_id' => $module->id, 'title' => 'Versão visual']);
    $page = $material->pages()->firstOrFail();
    $course->update(['capture_enabled' => true]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $preview = route('preview.course', ['course' => $course, 'tab' => 'apostilas', 'content' => $material->id, 'acesso' => 'registrado']);
    $previewPage = route('preview.material.page', [$course, $material->id, $page->id, 'v' => $material->file_version, 'tamanho' => 'miniatura']);

    $this->get($preview)->assertOk()->assertSee('imageReader', false)->assertSee('data-material-reader="images"', false)->assertDontSee('data-course-tracking', false);
    $this->get($previewPage)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $otherCourse = Course::factory()->create(['status' => 'published']);
    $otherAdmin = User::factory()->create();
    $otherAdmin->schools()->attach($otherCourse->school);
    $this->actingAs($otherAdmin);
    $this->get($previewPage)->assertNotFound();

    $publicBase = [$course->school->slug, $course->slug];
    $reader = route('public.course', [...$publicBase, 'apostilas', $material->id]);
    $pageUrl = visualPageUrl($course, $material, $page);
    $readingUrl = visualPageUrl($course, $material, $page, ['tamanho' => 'leitura']);
    $this->get(route('public.course', [...$publicBase, 'apostilas']))->assertSeeInOrder(['Fundamentos', $pdf->title, $material->title]);
    $this->get($reader)->assertOk()->assertDontSee(['imageReader', $pageUrl, $page->image_path], false);
    $this->get($pageUrl)->assertNotFound();
    $this->get($readingUrl)->assertNotFound();
    $this->get($reader.'?fragmento=barra')->assertNotFound();

    $this->get(visualPageUrl($otherCourse, $material, $page, ['tamanho' => 'leitura']))->assertNotFound();
    $registration = $this->postJson(route('public.registration.store', $publicBase), ['name' => 'Visitante', 'whatsapp' => '(62) 9577-2922', 'commercial_contact_allowed' => true]);
    $registration->assertOk()->assertJsonPath('unlocked.pdf', 1);
    $name = 'eduflow_access_'.$course->school_id;
    $this->withCookie($name, $registration->getCookie($name)->getValue());
    $this->get($reader)->assertOk()->assertSee('imageReader', false)->assertDontSee([$page->image_path, '<nav class="bottom-navigation"'], false);
    $this->get($pageUrl)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertStreamedContent(schoolMediaDisk($course)->get($page->image_path));
    $this->get($readingUrl)->assertOk()->assertStreamedContent(schoolMediaDisk($course)->get($page->reading_path ?? $page->image_path));
    $this->get($reader.'?fragmento=barra')->assertOk()->assertDontSee(['imageReader', 'data-register'], false);
    $course->refresh()->update(['status' => 'draft']);
    $this->get($pageUrl)->assertNotFound();
});

test('the reader serves a smaller WebP and falls back to the original when the reading image is missing', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createDetailedVisualMaterial($course);
    $course->update(['status' => 'published']);
    $page = $material->pages()->sole();
    $disk = schoolMediaDisk($course);
    expect($page->reading_path)->not->toBeNull();
    $reading = $disk->get($page->reading_path);
    $original = $disk->get($page->image_path);
    $detailUrl = visualPageUrl($course, $material, $page);
    $readingUrl = visualPageUrl($course, $material, $page, ['v' => $material->file_version, 'tamanho' => 'leitura']);

    expect(strlen($reading))->toBeLessThan(strlen($original));
    expect(getimagesizefromstring($reading))->toMatchArray([0 => 1672, 1 => 941, 'mime' => 'image/webp']);
    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'apostilas', $material->id]))
        ->assertOk()->assertDontSee($page->reading_path, false);
    expect($response->viewData('materialReader')['pages'])->toBe([['url' => $readingUrl, 'detailUrl' => $detailUrl]]);
    expect($response->viewData('materialReader')['source'])->toBe('laravel');
    $this->get($readingUrl)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private')->assertStreamedContent($reading);
    $this->get($detailUrl)->assertOk()->assertStreamedContent($original);
    $this->get(visualPageUrl($course, $material, $page, ['v' => $material->file_version + 1, 'tamanho' => 'leitura']))->assertNotFound();

    $disk->delete($page->reading_path);
    $this->get($readingUrl)->assertOk()->assertStreamedContent($original);
});

test('a visual material failure logs the supplied diagnostics and accepts reports from older readers', function (array $diagnostics): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createVisualMaterial($course);
    $course->update(['status' => 'published']);
    $report = ['reason' => 'timeout', 'page' => 1, 'version' => $material->file_version] + $diagnostics;
    Log::spy();

    $this->postJson(route('public.material.failure', [$course->school->slug, $course->slug, $material->id]), $report)->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->with('Falha ao abrir apostila', [
        'school_id' => $course->school_id, 'course_id' => $course->id, 'content_id' => $material->id,
    ] + $report);
})->with([
    'with fallback diagnostics' => [[
        'source' => 'r2', 'variant' => 'original', 'elapsed_ms' => 25000,
        'reading_reason' => 'timeout', 'reading_elapsed_ms' => 12000,
    ]],
    'from an older reader' => [[]],
]);

test('invalid material failure diagnostics return 422 without logging the report', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createVisualMaterial($course);
    $course->update(['status' => 'published']);
    Log::spy();

    $this->postJson(route('public.material.failure', [$course->school->slug, $course->slug, $material->id]), [
        'reason' => 'timeout', 'page' => 1, 'version' => $material->file_version,
        'source' => 'https://media.example.test/private', 'variant' => 'unexpected', 'elapsed_ms' => -1,
        'reading_reason' => 'unexpected', 'reading_elapsed_ms' => -1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['source', 'variant', 'elapsed_ms', 'reading_reason', 'reading_elapsed_ms']);

    Log::shouldNotHaveReceived('warning');
});

test('backfilling a booklet is scoped, resumes after a failed page and preserves its revision', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = createDetailedVisualMaterial($course);
    $successful = $material->pages()->sole();
    $successful->update(['reading_path' => null]);
    $failing = ContentPage::factory()->for($material)->create(['sort_order' => 2]);
    $unrelated = ContentPage::factory()->for(createVisualMaterial($course))->create();
    $disk = schoolMediaDisk($course);
    $disk->delete($failing->image_path);
    $options = ['--material' => $material->id];

    $this->artisan('eduflow:optimize-material-pages', $options + ['--dry-run' => true])
        ->expectsOutput('2 páginas elegíveis.')->assertSuccessful();
    expect($successful->fresh()->reading_path)->toBeNull();

    $this->artisan('eduflow:optimize-material-pages', $options)->assertFailed();
    $readingPath = $successful->fresh()->reading_path;
    expect($readingPath)->not->toBeNull();
    $disk->assertExists($readingPath);
    expect($failing->fresh()->reading_path)->toBeNull();

    $disk->copy($successful->image_path, $failing->image_path);
    $this->artisan('eduflow:optimize-material-pages', $options)->assertSuccessful();
    expect($failing->fresh()->reading_path)->not->toBeNull();
    expect($successful->fresh()->reading_path)->toBe($readingPath);
    expect($unrelated->fresh()->reading_path)->toBeNull();
    expect($material->fresh()->file_version)->toBe($material->file_version);
    expect($material->pages()->pluck('id')->all())->toBe([$successful->id, $failing->id]);
});

test('duplication copies pages in order and pruning preserves referenced variants', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $original = createVisualMaterial($course);
    $originalPages = $original->pages()->get();
    $disk = schoolMediaDisk($course);
    $reading = $originalPages->first()->image_path.'-reading.webp';
    $disk->copy($originalPages->first()->image_path, $reading);
    $originalPages->first()->update(['reading_path' => $reading]);
    $originalPages->last()->update(['reading_path' => $originalPages->last()->image_path.'-missing.webp']);
    $copy = app(CourseDuplication::class)->duplicate($course)->contents()->sole();
    $copyPages = $copy->pages()->get();

    expect($copyPages->pluck('original_filename')->all())->toBe(['1.png', '2.jpg', '10.png']);
    expect($copyPages->first()->id)->not->toBe($originalPages->first()->id);
    expect($copyPages->first()->image_path)->not->toBe($originalPages->first()->image_path);
    expect($copyPages->first()->reading_path)->not->toBe($reading);
    expect($disk->get($copyPages->first()->reading_path))->toBe($disk->get($reading));
    expect($copyPages->last()->reading_path)->toBeNull();
    $orphan = app(CourseFiles::class)->prefix($course).'material-pages/orphan.webp';
    $disk->copy($originalPages->first()->image_path, $orphan);
    touch($disk->path($orphan), now()->subDays(2)->timestamp);
    touch($disk->path($copyPages->first()->thumbnail_path), now()->subDays(2)->timestamp);
    touch($disk->path($copyPages->first()->reading_path), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files')->assertSuccessful();
    $disk->assertMissing($orphan);
    $disk->assertExists($copyPages->first()->thumbnail_path);
    $disk->assertExists($copyPages->first()->reading_path);
    $disk->assertExists($originalPages->first()->image_path);
});
