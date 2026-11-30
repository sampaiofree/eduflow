<?php

use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Models\Certificate;
use App\Models\Content;
use App\Services\CourseFiles;
use App\Services\CourseRecordWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('a PDF upload batch reviews original names and imports into an optional module', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $source = Content::factory()->for($course)->freePdf()->create();
    $file = UploadedFile::fake()->createWithContent('Introdução ao curso.pdf', schoolMediaDisk($course)->get($source->pdf_path));
    Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])->set('source', 'files')->set('moduleTitle', 'Fundamentos')->set('uploads', [$file])->call('analyse')->assertHasNoErrors()->assertSet('rows.0.title', 'Introdução ao curso')->assertSet('analysed', true)->call('confirm')->assertHasNoErrors();
    $this->assertDatabaseHas('contents', ['course_id' => $course->id, 'title' => 'Introdução ao curso', 'is_free' => true, 'status' => 'draft']);
    expect($course->modules()->first()->title)->toBe('Fundamentos');
});
test('file content is validated instead of trusting its PDF extension', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $path = app(CourseFiles::class)->prefix($course).'pdfs/unsafe.pdf';
    schoolMediaDisk($course)->put($path, '<?php echo "unexpected";');
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, ['title' => 'Documento', 'type' => 'pdf', 'is_free' => true, 'pdf_path' => $path, 'status' => 'published']))->toThrow(ValidationException::class);
});
test('a content cannot claim a file owned by another course', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $other = Content::factory()->freePdf()->create();
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, ['title' => 'Documento', 'type' => 'pdf', 'is_free' => true, 'pdf_path' => $other->pdf_path]))->toThrow(ValidationException::class);
});
test('replacing a PDF increments its local reading version', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $next = app(CourseFiles::class)->prefix($course).'pdfs/replacement.pdf';
    schoolMediaDisk($course)->copy($pdf->pdf_path, $next);
    app(CourseRecordWriter::class)->save($course, Content::class, ['pdf_path' => $next], $pdf);
    expect($pdf->fresh()->file_version)->toBe(2);
});
test('orphan cleanup preserves referenced and recent files', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $disk = schoolMediaDisk($course);
    $old = app(CourseFiles::class)->prefix($course).'pdfs/orphan.pdf';
    $recent = app(CourseFiles::class)->prefix($course).'pdfs/recent.pdf';
    $disk->put($old, 'orphan');
    $disk->put($recent, 'recent');
    touch($disk->path($old), now()->subDays(2)->timestamp);
    touch($disk->path($pdf->pdf_path), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files', ['--dry-run' => true])->assertSuccessful();
    $disk->assertExists($old);
    $this->artisan('eduflow:prune-files')->assertSuccessful();
    $disk->assertMissing($old);
    $disk->assertExists($recent);
    $disk->assertExists($pdf->pdf_path);
});

test('orphan cleanup preserves every referenced certificate image', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $files = app(CourseFiles::class);
    $front = $files->store(UploadedFile::fake()->image('frente.png'), $course, 'certificates');
    $back = $files->store(UploadedFile::fake()->image('verso.png'), $course, 'certificates');
    $removed = $files->store(UploadedFile::fake()->image('removido.png'), $course, 'certificates');
    Certificate::factory()->for($course)->create(['model_images' => [['path' => $front], ['path' => $back]]]);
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
    expect($old)->toHaveCount(2)->and($current)->toHaveCount(2);
    foreach ([...$old, ...$current] as $path) {
        touch($disk->path($path), now()->subDays(2)->timestamp);
    }

    $this->artisan('eduflow:prune-files')->assertSuccessful();

    $disk->assertExists($current);
    $disk->assertMissing($old);
});

test('a failed PDF does not discard the other reviewed uploads', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $source = Content::factory()->for($course)->freePdf()->create();
    $valid = UploadedFile::fake()->createWithContent('Válido.pdf', schoolMediaDisk($course)->get($source->pdf_path));
    $invalid = UploadedFile::fake()->createWithContent('Inválido.pdf', 'Not a PDF document')->mimeType('text/plain');
    Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])
        ->set('source', 'files')->set('uploads.0', $valid)->set('uploads.1', $invalid)
        ->call('analyse')->assertHasNoErrors()->assertSet('analysed', true)
        ->assertCount('rows', 1)->assertCount('fileErrors', 1)
        ->call('confirm')->assertHasNoErrors();
    $this->assertDatabaseHas('contents', ['course_id' => $course->id, 'title' => 'Válido']);
    $this->assertDatabaseMissing('contents', ['course_id' => $course->id, 'title' => 'Inválido']);
});

test('review rows cannot multiply a single upload by tampering with its index', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $source = Content::factory()->for($course)->freePdf()->create();
    $file = UploadedFile::fake()->createWithContent('Documento.pdf', schoolMediaDisk($course)->get($source->pdf_path));
    Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])
        ->set('source', 'files')->set('uploads.0', $file)->call('analyse')
        ->set('rows.1', ['title' => 'Outra linha', 'module_title' => null, 'file_index' => 0])
        ->call('confirm')->assertHasErrors(['rows.0.file_index' => 'distinct']);
    expect($course->contents()->count())->toBe(1);
});

test('an uploaded file can be removed before retrying or analysing the batch', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $source = Content::factory()->for($course)->freePdf()->create();
    $file = UploadedFile::fake()->createWithContent('Documento.pdf', schoolMediaDisk($course)->get($source->pdf_path));
    Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])
        ->set('source', 'files')->set('uploads.0', $file)
        ->call('removeFile', 0)->assertHasNoErrors()->assertSet('uploads', []);
    expect($course->contents()->count())->toBe(1);
});
