<?php

use App\Filament\Resources\Courses\Pages\EditMaterial;
use App\Filament\Resources\Schools\Pages\ManageStorage;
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
use App\Services\SchoolStorage;
use App\Services\SchoolStorageSettings;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToWriteFile;
use Livewire\Livewire;

function r2Candidate(array $overrides = []): array
{
    return $overrides + [
        'account_id' => str_repeat('a', 32),
        'bucket' => 'eduflow-private',
        'access_key_id' => 'fake-access-key',
        'secret_access_key' => 'fake-secret-key',
    ];
}

test('the public domain is saved and cleared when switching buckets', function (): void {
    fakeSchoolStorage(false);
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $settings = app(SchoolStorageSettings::class);

    $settings->save($school, r2Candidate(['public_url' => 'https://media.example.test/']), 0, false);
    expect($school->storageSetting()->sole()->public_url)->toBe('https://media.example.test');

    $settings->save($school, r2Candidate(['bucket' => 'another-bucket', 'public_url' => 'https://media.example.test']), 1, true);
    expect($school->storageSetting()->sole()->public_url)->toBeNull();
});

test('a school administrator can test and save a private bucket with encrypted credentials', function (): void {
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

test('R2 configuration failures log the failed stage and provider diagnostics without credentials', function (string $stage, string $command, string $operation): void {
    $storage = fakeSchoolStorage(false);
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $candidate = r2Candidate();
    $settings = $school->storageSetting()->make($candidate);
    $disk = (new SchoolStorage)->disk($settings);
    $failure = new S3Exception('sensitive-r2-response fake-access-key fake-secret-key X-Amz-Signature=private', $disk->getClient()->getCommand($command), [
        'code' => 'AccessDenied',
        'request_id' => 'r2-request-id',
        'response' => new Response(403, [], 'sensitive-r2-response'),
    ]);
    $payload = null;
    $response = function (CommandInterface $request) use ($command, $failure, &$payload): Result|S3Exception {
        if ($request->getName() === $command) {
            return $failure;
        }
        if ($request->getName() === 'PutObject') {
            $payload = (string) Utils::streamFor($request['Body']);
        }

        return new Result($request->getName() === 'GetObject' ? ['Body' => Utils::streamFor($payload)] : []);
    };
    $disk->getClient()->getHandlerList()->setHandler(new MockHandler([$response, $response, $response]));
    $storage->replaceDisk($settings, $disk);
    Log::spy();

    expect(fn () => $operation === 'save'
        ? app(SchoolStorageSettings::class)->save($school, $candidate, 0, false)
        : app(SchoolStorageSettings::class)->test($school, $candidate, 0))
        ->toThrow(ValidationException::class, 'Não foi possível validar leitura, escrita e remoção no bucket.');

    $this->assertDatabaseEmpty('school_storage_settings');
    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(function (array $context) use ($school, $admin, $stage, $command, $operation): bool {
        expect($context)->toMatchArray([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'operation' => $operation,
            'account_id' => str_repeat('a', 32),
            'bucket' => 'eduflow-private',
            'stage' => $stage,
            'result' => 'failed',
            'aws_operation' => $command,
            'aws_error_code' => 'AccessDenied',
            'http_status' => 403,
            'request_id' => 'r2-request-id',
            'connection_error' => false,
        ]);
        expect(json_encode($context))->not->toContain('fake-access-key', 'fake-secret-key', 'X-Amz-Signature', 'sensitive-r2-response');

        return true;
    }))->once();
})->with([
    'write during test' => ['write', 'PutObject', 'test'],
    'read during save' => ['read', 'GetObject', 'save'],
    'delete during test' => ['delete', 'DeleteObject', 'test'],
]);

test('R2 connection timeouts log the transport error without the signed request', function (): void {
    $storage = fakeSchoolStorage(false);
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $candidate = r2Candidate();
    $settings = $school->storageSetting()->make($candidate);
    $disk = (new SchoolStorage)->disk($settings);
    $request = new Request('PUT', 'https://example.test/?X-Amz-Credential=fake-access-key&X-Amz-Signature=private');
    $failure = new S3Exception('sensitive-r2-response', $disk->getClient()->getCommand('PutObject'), [
        'connection_error' => true,
    ], new ConnectException('cURL error 28: sensitive-r2-response fake-secret-key', $request));
    $disk->getClient()->getHandlerList()->setHandler(new MockHandler([$failure, new Result]));
    $storage->replaceDisk($settings, $disk);
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, $candidate, 0))
        ->toThrow(ValidationException::class);

    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(function (array $context): bool {
        expect($context)->toMatchArray([
            'stage' => 'write',
            'connection_error' => true,
            'curl_error_code' => 28,
            'cause_class' => ConnectException::class,
            'http_status' => null,
        ]);
        expect(json_encode($context))->not->toContain('fake-access-key', 'fake-secret-key', 'X-Amz-Signature', 'sensitive-r2-response');

        return true;
    }))->once();
});

test('R2 probe failures log an error even when the disk returns no exception', function (string $stage): void {
    $storage = fakeSchoolStorage(false);
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $candidate = r2Candidate();
    $settings = $school->storageSetting()->make($candidate);
    $disk = Mockery::mock($storage->disk($settings));
    $payload = null;
    $disk->shouldReceive('put')->once()->andReturnUsing(function (string $path, string $contents) use ($stage, &$payload): bool {
        $payload = $contents;

        return $stage !== 'write';
    });
    $disk->shouldReceive('get')->andReturnUsing(function () use ($stage, &$payload): ?string {
        return $stage === 'read' ? null : $payload;
    });
    $disk->shouldReceive('delete')->once()->andReturn($stage !== 'delete');
    $storage->replaceDisk($settings, $disk);
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, $candidate, 0))
        ->toThrow(ValidationException::class);

    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(fn (array $context): bool => $context['stage'] === $stage))->once();
    Log::shouldHaveReceived('error')->once();
})->with(['write', 'read', 'delete']);

test('R2 credentials that cannot be decrypted produce an error log', function (): void {
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $settings = SchoolStorageSetting::factory()->for($school)->create(r2Candidate());
    DB::table('school_storage_settings')->where('id', $settings->id)->update(['secret_access_key' => 'invalid-encrypted-secret']);
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, r2Candidate(['access_key_id' => '', 'secret_access_key' => '']), $settings->version))
        ->toThrow(ValidationException::class);

    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', [
        'school_id' => $school->id,
        'user_id' => $admin->id,
        'operation' => 'test',
        'result' => 'failed',
        'stage' => 'credentials',
        'exception_class' => DecryptException::class,
    ])->once();
});

test('invalid R2 form data does not produce a connection error log', function (): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, r2Candidate(['account_id' => 'invalid']), 0))
        ->toThrow(ValidationException::class);

    Log::shouldNotHaveReceived('error');
});

test('R2 disk initialization failures are logged and shown as a sanitized validation error', function (): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $storage = Mockery::mock(SchoolStorage::class)->makePartial();
    $storage->shouldReceive('disk')->once()->andThrow(new RuntimeException('sensitive-configuration fake-secret-key'));
    app()->instance(SchoolStorage::class, $storage);
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, r2Candidate(), 0))
        ->toThrow(ValidationException::class, 'Não foi possível validar leitura, escrita e remoção no bucket.');

    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(function (array $context): bool {
        expect($context)->toMatchArray(['stage' => 'configure', 'exception_class' => RuntimeException::class]);
        expect(json_encode($context))->not->toContain('sensitive-configuration', 'fake-secret-key');

        return true;
    }))->once();
});

test('a failed R2 cleanup does not hide the original write failure from the logs', function (): void {
    $storage = fakeSchoolStorage(false);
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $candidate = r2Candidate();
    $settings = $school->storageSetting()->make($candidate);
    $disk = Mockery::mock($storage->disk($settings));
    $disk->shouldReceive('put')->once()->andThrow(UnableToWriteFile::atLocation('probe'));
    $disk->shouldReceive('delete')->once()->andReturnFalse();
    $storage->replaceDisk($settings, $disk);
    Log::spy();

    expect(fn () => app(SchoolStorageSettings::class)->test($school, $candidate, 0))
        ->toThrow(ValidationException::class);

    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(fn (array $context): bool => $context['stage'] === 'write'))->once();
    Log::shouldHaveReceived('error')->with('Falha na conexão com o armazenamento R2', Mockery::on(fn (array $context): bool => $context['stage'] === 'delete'))->once();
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

test('writes, authorized page reads and pruning are scoped to the current bucket of each school', function (): void {
    $storage = fakeSchoolStorage();
    [$first] = managedCourse();
    $second = Course::factory()->create();
    $firstPdf = Content::factory()->for($first)->freeVisual()->create();
    $secondPdf = Content::factory()->for($second)->freeVisual()->create();
    configureSchoolCertificate($first->school);
    app(CoursePublishing::class)->publish($first);
    configureSchoolCertificate($second->school);
    app(CoursePublishing::class)->publish($second);
    $firstDisk = schoolMediaDisk($first);
    $secondDisk = schoolMediaDisk($second);
    $firstDisk->assertMissing($secondPdf->pages()->sole()->image_path);
    $secondDisk->assertMissing($firstPdf->pages()->sole()->image_path);

    foreach ([[$first, $firstPdf], [$second, $secondPdf]] as [$course, $pdf]) {
        $url = visualPageUrl($course, $pdf, $pdf->pages()->sole());
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    $firstSettings = $storage->settings($first->school_id);
    app(SchoolStorageSettings::class)->save($first->school, r2Candidate(), $firstSettings->version, true);
    $missing = visualPageUrl($first, $firstPdf, $firstPdf->pages()->sole());
    $this->getJson($missing)->assertNotFound();
    expect($firstPdf->fresh()->pages()->sole()->image_path)->toBe($firstPdf->pages()->sole()->image_path);

    $orphan = app(CourseFiles::class)->prefix($second).'pdfs/orphan.pdf';
    $secondDisk->put($orphan, 'orphan');
    touch($secondDisk->path($orphan), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files')->assertSuccessful();
    $firstDisk->assertExists($firstPdf->pages()->sole()->image_path);
    $secondDisk->assertExists($secondPdf->pages()->sole()->image_path);
    $secondDisk->assertMissing($orphan);
});

test('an R2 outage leaves the public offer available and returns a sanitized media error', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $failing = Mockery::mock(schoolMediaDisk($course));
    $page = $pdf->pages()->sole();
    $failing->shouldReceive('readStream')->once()->with($page->image_path)
        ->andThrow(UnableToCheckFileExistence::forLocation('sensitive-path'));
    $failing->shouldReceive('fileExists')->once()->with($page->image_path)
        ->andThrow(UnableToCheckFileExistence::forLocation('sensitive-path'));
    $storage->replaceDisk($storage->settings($course->school_id), $failing);

    $this->getJson(visualPageUrl($course, $pdf, $page))
        ->assertServiceUnavailable()->assertJsonPath('message', 'Arquivo temporariamente indisponível.')->assertDontSee('sensitive-path');
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))->assertOk()->assertSee($plan->name);
});

test('a failed page write can be retried without duplicating successful pages', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $disk = schoolMediaDisk($course);
    $failing = Mockery::mock($disk);
    $writes = 0;
    $failing->shouldReceive('put')->andReturnUsing(function (...$arguments) use ($disk, &$writes): bool {
        if (++$writes === 3) {
            throw UnableToWriteFile::atLocation('sensitive-path');
        }

        return $disk->put(...$arguments);
    });
    $storage->replaceDisk($storage->settings($course->school_id), $failing);

    $form = Livewire::test(EditMaterial::class, ['record' => $course->id])
        ->set('data.title', 'Apostila')->set('data.status', 'published')
        ->set('data.access_level', 'public')->set('data.material_format', 'images')
        ->set('pendingImage', UploadedFile::fake()->image('1.png'))->call('stagePage', '1.png')
        ->set('pendingImage', UploadedFile::fake()->image('2.png'))->call('stagePage', '2.png');
    expect($form->get('pages')[1]['error'])->not->toContain('sensitive-path');
    $form->set('pendingImage', UploadedFile::fake()->image('2.png'))
        ->call('stagePage', '2.png', $form->get('pages')[1]['key'])->call('save')->assertRedirect();
    expect($course->contents()->sole()->pages()->pluck('original_filename')->all())->toBe(['1.png', '2.png']);
});

test('a PDF item that started with a previous storage version cannot save in the new bucket', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $previous = $storage->settings($course->school_id);
    $oldDisk = schoolMediaDisk($course);
    app(SchoolStorageSettings::class)->save($course->school, r2Candidate(), $previous->version, true);
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    expect(fn () => $import->commitPdf($course, ['title' => 'Apostila'], $file, (string) Str::uuid(), $previous->version, false))
        ->toThrow(ValidationException::class, 'A configuração R2 mudou durante a importação.');

    expect($course->contents()->count())->toBe(0)
        ->and($oldDisk->allFiles())->toBe([])
        ->and(schoolMediaDisk($course)->allFiles())->toBe([]);
});

test('replaying an already committed PDF item does not send it twice', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $version = $course->school->storageSetting->version;
    $token = (string) Str::uuid();
    $row = ['title' => 'Apostila da escola'];
    $file = UploadedFile::fake()->createWithContent('Apostila.pdf', '%PDF-1.4');
    $import = app(ContentImport::class);

    $import->commitPdf($course, $row, $file, $token, $version, false);
    $import->commitPdf($course, $row, $file, $token, $version, false);

    expect($course->contents()->count())->toBe(1)
        ->and(schoolMediaDisk($course)->allFiles())->toHaveCount(1);
});

test('media uploads write public cache metadata to R2', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $settings = $storage->requireSettings($course->school_id);
    $disk = (new SchoolStorage)->disk($settings);
    $handler = new MockHandler([new Result]);
    $disk->getClient()->getHandlerList()->setHandler($handler);
    $storage->replaceDisk($settings, $disk);

    app(CourseFiles::class)->store(UploadedFile::fake()->image('logo.png'), $course->school, 'brand');

    expect($handler->getLastRequest()->getHeaderLine('Cache-Control'))->toBe('public, max-age=2592000, immutable');
});

test('the SDK signs the R2 endpoint and omits unsupported ACL headers for writes and copies', function (): void {
    $settings = SchoolStorageSetting::factory()->make(r2Candidate());
    $disk = app(SchoolStorage::class)->disk($settings);
    $handler = new MockHandler([new Result, new Result(['ContentLength' => 5]), new Result]);
    $disk->getClient()->getHandlerList()->setHandler($handler);

    expect($disk->put('schools/1/brand/test.png', 'bytes', ['ContentType' => 'image/png']))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse()
        ->and($handler->getLastRequest()->getHeaderLine('Content-Type'))->toBe('image/png');

    expect($disk->copy('schools/1/brand/test.png', 'schools/1/brand/copy.png'))->toBeTrue()
        ->and($handler->getLastRequest()->hasHeader('x-amz-acl'))->toBeFalse();

    $url = $disk->temporaryUrl('schools/1/brand/copy.png', now()->addMinutes(10), ['ResponseCacheControl' => 'private, no-store']);
    expect($url)->toStartWith('https://'.str_repeat('a', 32).'.r2.cloudflarestorage.com/eduflow-private/')
        ->toContain('X-Amz-Signature=', 'X-Amz-Credential=fake-access-key', '%2Fauto%2Fs3%2Faws4_request', 'response-cache-control=private%2C%20no-store')
        ->not->toContain('fake-secret-key');
});
