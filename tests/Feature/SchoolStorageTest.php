<?php

use App\Filament\Resources\Courses\Pages\ImportContents;
use App\Filament\Resources\Schools\Pages\ManageStorage;
use App\Jobs\DeleteMediaObjects;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\ContentImport;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\MediaMigration;
use App\Services\MediaReferences;
use App\Services\SchoolStorage;
use App\Services\SchoolStorageSettings;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToWriteFile;
use Livewire\Livewire;

function r2Candidate(array $overrides = []): array
{
    return $overrides + [
        'account_id' => str_repeat('a', 32),
        'bucket' => 'eduflow-school',
        'access_key_id' => 'fake-access-key',
        'secret_access_key' => 'fake-secret-key',
    ];
}

test('a school administrator can test and save its R2 bucket with encrypted credentials', function (): void {
    $storage = fakeSchoolStorage(false);
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    setAdminPanel();
    $this->actingAs($admin);
    Log::spy();
    $candidate = r2Candidate();
    $disk = $storage->disk($school->storageSetting()->make($candidate));

    $page = Livewire::test(ManageStorage::class, ['record' => $school->id])
        ->assertSee('Armazenamento')
        ->assertSee('Não preenchida')
        ->assertDontSee('Chave salva')
        ->fillForm($candidate)
        ->call('testConnection')
        ->assertNotified('Conexão validada')
        ->assertSet('data.access_key_id', '')
        ->assertSet('data.secret_access_key', '');
    $this->assertDatabaseEmpty('school_storage_settings');
    expect($disk->allFiles())->toBe([]);

    $page->fillForm($candidate)
        ->call('saveConfiguration')
        ->assertHasNoErrors()
        ->assertNotified('Configurações salvas')
        ->assertSet('configurationVersion', 1)
        ->assertSet('data.secret_access_key', '')
        ->assertSee('Chave salva')
        ->assertDontSee('Não preenchida')
        ->assertDontSee('fake-access-key')
        ->assertDontSee('fake-secret-key');
    $settings = $school->storageSetting()->sole();
    $row = DB::table('school_storage_settings')->first();

    expect($settings->verified_at)->not->toBeNull()
        ->and($settings->access_key_id)->toBe($candidate['access_key_id'])
        ->and($settings->secret_access_key)->toBe($candidate['secret_access_key'])
        ->and($row->access_key_id)->not->toContain($candidate['access_key_id'])
        ->and($row->secret_access_key)->not->toContain($candidate['secret_access_key'])
        ->and($settings->toArray())->not->toHaveKeys(['access_key_id', 'secret_access_key'])
        ->and($disk->allFiles())->toBe([]);
    Log::shouldHaveReceived('info')
        ->with('Operação de armazenamento R2', ['school_id' => $school->id, 'user_id' => $admin->id, 'operation' => 'save', 'result' => 'success'])
        ->once();
    Log::shouldNotHaveReceived('error');
});

test('a failed or unconfirmed edit preserves the settings, and a stale editor cannot replace a newer configuration', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $school = $course->school;
    $previous = $storage->settings($school->id);
    $candidate = r2Candidate();
    $failing = Mockery::mock($storage->disk($school->storageSetting()->make($candidate)));
    $failing->shouldReceive('put')->once()->andThrow(UnableToWriteFile::atLocation('probe', 'sensitive-r2-response'));
    $failing->shouldReceive('delete')->once()->andReturnTrue();
    $storage->replaceDisk($school->storageSetting()->make($candidate), $failing);
    setAdminPanel();

    $page = Livewire::test(ManageStorage::class, ['record' => $school->id]);
    $page->fillForm($candidate)->call('saveConfiguration')->assertHasErrors('data.confirmation');
    $page->fillForm($candidate + ['confirmation' => true])->call('saveConfiguration')->assertHasErrors('data.storage')->assertDontSee('sensitive-r2-response');
    $page->call('saveConfiguration')->assertHasErrors(['data.access_key_id', 'data.secret_access_key']);
    expect($previous->fresh()->getAttributes())->toBe($previous->getAttributes());

    $page->call('cancelConfiguration')->assertHasNoErrors()->assertSet('data.bucket', $previous->bucket);
    app(SchoolStorageSettings::class)->save($school, r2Candidate(['bucket' => 'eduflow-replacement']), $previous->version, true);
    $page->fillForm($candidate + ['confirmation' => true])->call('saveConfiguration')->assertHasErrors('data.storage');

    expect($previous->fresh()->bucket)->toBe('eduflow-replacement');
});

test('another school cannot open or act on the storage configuration', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached(School::factory()->create())->create();
    $this->actingAs($admin);
    $this->get(route('filament.admin.resources.schools.storage', $school))->assertNotFound();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, r2Candidate(), 1))
        ->toThrow(AuthorizationException::class);
});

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
    $storage->replaceDisk($storage->requireSettings($course->school_id), $failing);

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
    $settings = $storage->requireSettings($course->school_id);
    $previous = $storage->version($settings);
    $oldDisk = schoolMediaDisk($course);
    $settings->update(['bucket' => 'new-media', 'version' => $settings->version + 1]);
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    expect(fn () => $import->commitPdf($course, ['title' => 'Apostila'], $file, (string) Str::uuid(), $previous, false))
        ->toThrow(ValidationException::class, 'A configuração R2 mudou durante a importação.');

    expect($course->contents()->count())->toBe(0)
        ->and($oldDisk->allFiles())->toBe([])
        ->and(schoolMediaDisk($course)->allFiles())->toBe([]);
});

test('replaying an already committed PDF item does not send it twice', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $version = $storage->version($storage->requireSettings($course->school_id));
    $token = (string) Str::uuid();
    $row = ['title' => 'Apostila da escola'];
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    $import->commitPdf($course, $row, $file, $token, $version, false);
    $import->commitPdf($course, $row, $file, $token, $version, false);

    expect($course->contents()->count())->toBe(1)
        ->and(schoolMediaDisk($course)->allFiles())->toHaveCount(1);
});

test('each school writes to its own bucket without central credentials', function (): void {
    fakeSchoolStorage();
    config([
        'filesystems.disks.r2_media.bucket' => null,
        'filesystems.disks.r2_media.endpoint' => null,
        'filesystems.disks.r2_media.key' => null,
        'filesystems.disks.r2_media.secret' => null,
    ]);
    [$first] = managedCourse();
    $second = Course::factory()->create();
    $firstPdf = Content::factory()->for($first)->freePdf()->create();
    $secondPdf = Content::factory()->for($second)->freePdf()->create();
    schoolMediaDisk($first)->assertExists($firstPdf->pdf_path)->assertMissing($secondPdf->pdf_path);
    schoolMediaDisk($second)->assertExists($secondPdf->pdf_path)->assertMissing($firstPdf->pdf_path);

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
    $version = $storage->version($storage->requireSettings($first->school_id));
    $job = new DeleteMediaObjects($first->school_id, $version, [$referenced->pdf_path, $other->pdf_path, $orphan]);
    expect(fn () => $job->handle($storage, app(MediaReferences::class)))->toThrow(RuntimeException::class, 'HTTP 429');
    $disk->assertMissing($orphan);
    $job->handle($storage, app(MediaReferences::class));

    $disk->assertExists($referenced->pdf_path);
    schoolMediaDisk($second)->assertExists($other->pdf_path);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === mediaPurgeEndpoint()
        && $request['prefixes'] === ['assets.example.test/'.$orphan]);
});

test('a queued deletion for an earlier configuration leaves both buckets untouched', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $settings = $storage->requireSettings($course->school_id);
    $path = app(CourseFiles::class)->prefix($course).'pdfs/orphan.pdf';
    $job = new DeleteMediaObjects($course->school_id, $storage->version($settings), [$path]);
    $previousDisk = schoolMediaDisk($course);
    $previousDisk->put($path, 'old file');
    $settings->update(['bucket' => 'new-media', 'version' => $settings->version + 1]);
    $currentDisk = schoolMediaDisk($course);
    $currentDisk->put($path, 'current file');

    $job->handle($storage, app(MediaReferences::class));

    expect($previousDisk->get($path))->toBe('old file')
        ->and($currentDisk->get($path))->toBe('current file');
    Http::assertNothingSent();
});

test('migration inventories a school bucket then copies only approved references into the configured destination', function (): void {
    fakeSchoolStorage();
    config([
        'filesystems.disks.r2_media.bucket' => 'public-media',
        'filesystems.disks.r2_media.endpoint' => 'https://destination.r2.cloudflarestorage.com',
        'filesystems.disks.r2_media.key' => 'destination-key',
        'filesystems.disks.r2_media.secret' => 'destination-secret',
    ]);
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $destination = Storage::fake('r2_media', ['throw' => true]);
    $source = schoolMediaDisk($course);
    $bytes = $source->get($pdf->pdf_path);
    $source->put('private-backup.zip', 'untouched');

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
    $settings = SchoolStorageSetting::factory()->make([
        'account_id' => str_repeat('a', 32),
        'bucket' => 'school-assets',
        'access_key_id' => 'fake-key',
    ]);
    $disk = (new SchoolStorage)->disk($settings);
    $handler = new MockHandler([new Result, new Result(['ContentLength' => 5]), new Result]);
    $disk->getClient()->getHandlerList()->setHandler($handler);

    expect($disk->put('schools/1/brand/test.png', 'bytes', ['ContentType' => 'image/png']))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse()
        ->and($handler->getLastRequest()->getHeaderLine('Content-Type'))->toBe('image/png')
        ->and($handler->getLastRequest()->getUri()->getHost())->toBe(str_repeat('a', 32).'.r2.cloudflarestorage.com')
        ->and($handler->getLastRequest()->getUri()->getPath())->toBe('/school-assets/schools/1/brand/test.png')
        ->and($handler->getLastRequest()->getHeaderLine('Authorization'))->toContain('Credential=fake-key');

    expect($disk->copy('schools/1/brand/test.png', 'schools/1/brand/copy.png'))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse();
});
