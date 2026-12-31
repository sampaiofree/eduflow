<?php

use App\Filament\Resources\Courses\Pages\EditMaterial;
use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Models\Content;
use App\Models\Course;
use App\Services\CertificateMedia;
use App\Services\CourseFiles;
use App\Services\CourseRecordWriter;
use App\Services\MaterialPages;
use App\Services\SchoolStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('a material title batch reviews titles and imports into an optional module', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])
        ->set('text', "# Fundamentos\nIntrodução ao curso")->call('analyse')
        ->assertHasNoErrors()->assertSet('rows.0.title', 'Introdução ao curso')->assertSet('analysed', true)
        ->call('confirm')->assertHasNoErrors();
    $this->assertDatabaseHas('contents', ['course_id' => $course->id, 'title' => 'Introdução ao curso', 'access_level' => 'paid', 'status' => 'draft']);
    expect($course->modules()->sole()->title)->toBe('Fundamentos');
});

test('file content is validated instead of trusting its PDF extension', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $path = app(CourseFiles::class)->prefix($course).'pdfs/unsafe.pdf';
    schoolMediaDisk($course)->put($path, '<?php echo "unexpected";');
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, ['title' => 'Documento', 'type' => 'pdf', 'is_free' => true, 'pdf_path' => $path, 'status' => 'published']))->toThrow(ValidationException::class);
});
test('a content cannot claim a staged page owned by another course', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $other = Course::factory()->create();
    $edition = (string) Str::uuid();
    $page = app(MaterialPages::class)->stage($other, null, $edition, UploadedFile::fake()->image('pagina.png'));
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, [
        'title' => 'Apostila', 'type' => 'pdf', 'access_level' => 'public', 'material_format' => 'images',
        'material_edition' => $edition, 'material_pages' => [['token' => $page['token']]],
    ]))->toThrow(ValidationException::class);
});

test('replacing a visual page increments the local reading version', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $material = Content::factory()->for($course)->freeVisual()->create();
    $edition = (string) Str::uuid();
    $page = app(MaterialPages::class)->stage($course, $material, $edition, UploadedFile::fake()->image('nova.png'));
    $updated = app(CourseRecordWriter::class)->save($course, Content::class, [
        'material_edition' => $edition, 'material_pages' => [['token' => $page['token']]],
    ], $material);
    expect($updated->file_version)->toBe($material->file_version + 1);
});

test('orphan cleanup preserves referenced and recent files', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $disk = schoolMediaDisk($course);
    $old = app(CourseFiles::class)->prefix($course).'pdfs/orphan.pdf';
    $recent = app(CourseFiles::class)->prefix($course).'pdfs/recent.pdf';
    $disk->put($old, 'orphan');
    $disk->put($recent, 'recent');
    touch($disk->path($old), now()->subDays(2)->timestamp);
    touch($disk->path($pdf->pages()->sole()->image_path), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files', ['--dry-run' => true])->assertSuccessful();
    $disk->assertExists($old);
    $this->artisan('eduflow:prune-files')->assertSuccessful();
    $disk->assertMissing($old);
    $disk->assertExists($recent);
    $disk->assertExists($pdf->pages()->sole()->image_path);
});

test('orphan cleanup preserves every referenced certificate image', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school, true);
    $front = $school->certificate_template_front_path;
    $back = $school->certificate_template_back_path;
    $media = app(CertificateMedia::class);
    $removed = $media->path($school, 'templates');
    $media->write(app(SchoolStorage::class)->requireBrand($school->id), $removed, UploadedFile::fake()->image('removido.png')->get());
    $disk = schoolMediaDisk($course);
    foreach ([$front, $back, $removed] as $path) {
        touch($disk->path($path), now()->subDays(2)->timestamp);
    }

    $this->artisan('eduflow:prune-files')->assertSuccessful();

    $disk->assertExists([$front, $back]);
    $disk->assertMissing($removed);
});

test('orphan cleanup retains the current responsive covers and removes replaced ones', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $writer = app(CourseRecordWriter::class);
    $original = file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png'));
    $disk = schoolMediaDisk($course);

    $writer->updateCourse($course, ['cover_path' => UploadedFile::fake()->createWithContent('original.png', $original)]);
    $old = array_column($course->fresh()->cover_variants['files'], 'path');
    $writer->updateCourse($course, ['cover_path' => UploadedFile::fake()->createWithContent('replacement.png', $original)]);
    $current = array_column($course->fresh()->cover_variants['files'], 'path');
    expect($old)->toHaveCount(3)->and($current)->toHaveCount(3);
    foreach ([...$old, ...$current] as $path) {
        touch($disk->path($path), now()->subDays(2)->timestamp);
    }

    $this->artisan('eduflow:prune-files')->assertSuccessful();

    $disk->assertExists($current);
    $disk->assertMissing($old);
});

test('the material editor allows correcting a failed page without losing reviewed pages', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->set('data.title', 'Apostila')->set('data.status', 'published')
        ->set('data.access_level', 'public')->set('data.material_format', 'images')
        ->set('pendingImage', UploadedFile::fake()->image('1.png'))->call('stagePage', '1.png')
        ->set('pendingImage', UploadedFile::fake()->createWithContent('2.png', 'Invalid image'))->call('stagePage', '2.png');
    $form->call('save')->assertHasErrors('pages');
    $form->set('pendingImage', UploadedFile::fake()->image('2.png'))
        ->call('stagePage', '2.png', $form->get('pages')[1]['key'])->call('save')->assertRedirect();
    expect($course->contents()->sole()->pages()->pluck('original_filename')->all())->toBe(['1.png', '2.png']);
});

test('review rows cannot multiply a single staged page', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $edition = (string) Str::uuid();
    $page = app(MaterialPages::class)->stage($course, null, $edition, UploadedFile::fake()->image('pagina.png'));
    $row = ['token' => $page['token']];
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, [
        'title' => 'Apostila', 'type' => 'pdf', 'access_level' => 'public', 'material_format' => 'images',
        'material_edition' => $edition, 'material_pages' => [$row, $row],
    ]))->toThrow(ValidationException::class);
    expect($course->contents()->count())->toBe(0);
});

test('a staged visual page can be removed before saving', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->set('data.access_level', 'public')->set('data.material_format', 'images')
        ->set('pendingImage', UploadedFile::fake()->image('pagina.png'))->call('stagePage', 'pagina.png');
    $form->call('removePage', $form->get('pages')[0]['key'])->assertSet('pages', []);
    expect($course->contents()->count())->toBe(0);
});
