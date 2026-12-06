<?php

use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Jobs\DeleteMediaObjects;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\SchoolStorageSetting;
use App\Services\ContentImport;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\MediaMigration;
use App\Services\MediaReferences;
use App\Services\SchoolStorage;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToWriteFile;
use Livewire\Livewire;

test('without R2, uploads and course publication fail while drafts and offers remain manageable', function (): void {
    fakeSchoolStorage(false);
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();

    expect(fn () => app(CourseFiles::class)->store(UploadedFile::fake()->image('capa.png'), $course, 'covers'))
        ->toThrow(ValidationException::class, SchoolStorage::SETUP_REQUIRED);
    expect(fn () => app(CoursePublishing::class)->publish($course))
        ->toThrow(ValidationException::class, SchoolStorage::SETUP_REQUIRED);

    expect($course->fresh()->status)->toBe('draft');
    app(CourseRecordWriter::class)->save($course, Plan::class, ['name' => 'Oferta atualizada'], $plan);
    expect($plan->fresh()->name)->toBe('Oferta atualizada');
});

test('a failed write during a reviewed PDF batch can be retried without duplicating successful items', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $file = fn (string $name) => UploadedFile::fake()->createWithContent($name, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/apostila-auxiliar-administrativo.pdf')));
    $disk = schoolMediaDisk($course);
    $failing = Mockery::mock($disk);
    $writes = 0;
    $failing->shouldReceive('writeStream')->times(3)->andReturnUsing(function (...$arguments) use ($disk, &$writes): bool {
        if (++$writes === 2) {
            throw UnableToWriteFile::atLocation('sensitive-path');
        }

        return $disk->writeStream(...$arguments);
    });
    $storage->replaceDisk($failing);

    $batch = Livewire::withQueryParams(['type' => 'pdf'])->test(ImportContents::class, ['record' => $course->id])
        ->set('source', 'files')->set('uploads', [$file('Primeiro.pdf'), $file('Segundo.pdf')])
        ->call('analyse')->assertCount('rows', 2)
        ->call('confirm')->assertCount('rows', 1)->assertSet('rows.0.title', 'Segundo')
        ->assertSee('Reenviar PDF')->assertDontSee('sensitive-path');
    expect($course->contents()->pluck('title')->all())->toBe(['Primeiro']);

    $batch->set('uploads.1', $file('Segundo.pdf'))->call('confirm')->assertRedirect();
    expect($course->contents()->orderBy('sort_order')->pluck('title')->all())->toBe(['Primeiro', 'Segundo'])
        ->and($disk->allFiles())->toHaveCount(2);
});

test('a PDF item that started with a previous storage version cannot save in the new bucket', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $previous = $storage->version();
    $oldDisk = schoolMediaDisk($course);
    config(['filesystems.disks.r2_media.bucket' => 'new-media']);
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    expect(fn () => $import->commitPdf($course, ['title' => 'Apostila'], $file, (string) Str::uuid(), $previous, false))
        ->toThrow(ValidationException::class, 'A configuração R2 mudou durante a importação.');

    expect($course->contents()->count())->toBe(0)
        ->and($oldDisk->allFiles())->toBe([])
        ->and(schoolMediaDisk($course)->allFiles())->toBe([]);
});

test('replaying an already committed PDF item does not send it twice', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $version = app(SchoolStorage::class)->version();
    $token = (string) Str::uuid();
    $row = ['title' => 'Apostila da escola'];
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    $import->commitPdf($course, $row, $file, $token, $version, false);
    $import->commitPdf($course, $row, $file, $token, $version, false);

    expect($course->contents()->count())->toBe(1)
        ->and(schoolMediaDisk($course)->allFiles())->toHaveCount(1);
});

test('two schools share the storage disk and retain tenant-specific keys and write validation', function (): void {
    fakeSchoolStorage();
    [$first] = managedCourse();
    $second = Course::factory()->create();
    $firstPdf = Content::factory()->for($first)->freePdf()->create();
    $secondPdf = Content::factory()->for($second)->freePdf()->create();
    $disk = schoolMediaDisk($first);
    expect(schoolMediaDisk($second))->toBe($disk);
    $disk->assertExists([$firstPdf->pdf_path, $secondPdf->pdf_path]);

    expect(fn () => app(CourseFiles::class)->validatePath($secondPdf->pdf_path, $first, 'pdf'))
        ->toThrow(ValidationException::class);
});

test('a deletion job purges only its unreferenced tenant media and can retry after deletion', function (): void {
    fakeSchoolStorage(fakePurge: false);
    Http::preventStrayRequests();
    [$first] = managedCourse();
    $second = Course::factory()->create();
    $referenced = Content::factory()->for($first)->freePdf()->create();
    $other = Content::factory()->for($second)->freePdf()->create();
    $orphan = app(CourseFiles::class)->prefix($first).'pdfs/orphan.pdf';
    $disk = schoolMediaDisk($first);
    $disk->put($orphan, 'orphan');

    Http::fake([mediaPurgeEndpoint() => Http::sequence()->push(['success' => false], 429)->push(['success' => true])]);
    $storage = app(SchoolStorage::class);
    $job = new DeleteMediaObjects($first->school_id, $storage->version(), [$referenced->pdf_path, $other->pdf_path, $orphan]);
    expect(fn () => $job->handle($storage, app(MediaReferences::class)))->toThrow(RuntimeException::class, 'HTTP 429');
    $disk->assertMissing($orphan);
    $job->handle($storage, app(MediaReferences::class));

    $disk->assertExists([$referenced->pdf_path, $other->pdf_path]);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === mediaPurgeEndpoint()
        && $request['prefixes'] === ['assets.example.test/'.$orphan]);
});

test('migration inventories a legacy bucket then copies only approved references into the central disk', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $legacy = SchoolStorageSetting::factory()->for($course->school)->create();
    $destination = schoolMediaDisk($course);
    $bytes = $destination->get($pdf->pdf_path);
    $source = $storage->legacyDisk($legacy);
    $source->put($pdf->pdf_path, $bytes);
    $source->put('private-backup.zip', 'untouched');
    $destination->delete($pdf->pdf_path);

    $this->artisan('eduflow:migrate-media')->expectsOutputToContain('Hash do inventário:')->assertSuccessful();
    $destination->assertMissing($pdf->pdf_path);
    $this->artisan('eduflow:migrate-media', ['--apply' => str_repeat('0', 64)])->assertFailed();

    $migration = app(MediaMigration::class);
    $approved = $migration->fingerprint($migration->inspect());
    $this->artisan('eduflow:migrate-media', ['--apply' => $approved])->assertSuccessful();
    expect($destination->get($pdf->pdf_path))->toBe($bytes);
    $destination->assertMissing('private-backup.zip');
    $source->assertExists('private-backup.zip');

    $destination->put('unknown.txt', 'not audited');
    $this->artisan('eduflow:migrate-media')->expectsOutputToContain('objeto sem referência')->assertFailed();
});

test('the SDK signs the R2 write endpoint and omits unsupported ACL headers', function (): void {
    fakeSchoolStorage();
    $disk = (new SchoolStorage)->disk();
    $handler = new MockHandler([new Result, new Result(['ContentLength' => 5]), new Result]);
    $disk->getClient()->getHandlerList()->setHandler($handler);

    expect($disk->put('schools/1/brand/test.png', 'bytes', ['ContentType' => 'image/png']))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse()
        ->and($handler->getLastRequest()->getHeaderLine('Content-Type'))->toBe('image/png')
        ->and($handler->getLastRequest()->getUri()->getHost())->toBe('central.r2.cloudflarestorage.com')
        ->and($handler->getLastRequest()->getHeaderLine('Authorization'))->toContain('Credential=fake-key');

    expect($disk->copy('schools/1/brand/test.png', 'schools/1/brand/copy.png'))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse();
});
