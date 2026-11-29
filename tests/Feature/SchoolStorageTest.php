<?php

use App\Filament\Resources\Courses\Pages\ImportContents;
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
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Auth\Access\AuthorizationException;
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

test('writes, signed reads and pruning are scoped to the current bucket of each school', function (): void {
    $storage = fakeSchoolStorage();
    [$first] = managedCourse();
    $second = Course::factory()->create();
    $firstPdf = Content::factory()->for($first)->freePdf()->create();
    $secondPdf = Content::factory()->for($second)->freePdf()->create();
    app(CoursePublishing::class)->publish($first);
    app(CoursePublishing::class)->publish($second);
    $firstDisk = schoolMediaDisk($first);
    $secondDisk = schoolMediaDisk($second);
    $firstDisk->assertMissing($secondPdf->pdf_path);
    $secondDisk->assertMissing($firstPdf->pdf_path);

    foreach ([[$first, $firstPdf], [$second, $secondPdf]] as [$course, $pdf]) {
        $settings = $storage->settings($course->school_id);
        $url = route('public.asset', [$course->school->slug, $course->slug, 'pdf', $pdf->id]);
        $response = $this->getJson($url)->assertOk()->assertJsonPath('expiresIn', 600);
        expect($response->json('url'))
            ->toStartWith('https://'.$settings->account_id.'.r2.cloudflarestorage.com/'.$settings->bucket.'/'.$pdf->pdf_path)
            ->toContain('ResponseContentDisposition=inline');
    }

    $firstSettings = $storage->settings($first->school_id);
    app(SchoolStorageSettings::class)->save($first->school, r2Candidate(), $firstSettings->version, true);
    $missing = route('public.asset', [$first->school->slug, $first->slug, 'pdf', $firstPdf->id]);
    $this->getJson($missing)->assertNotFound();
    expect($firstPdf->fresh()->pdf_path)->toBe($firstPdf->pdf_path);

    $orphan = app(CourseFiles::class)->prefix($second).'pdfs/orphan.pdf';
    $secondDisk->put($orphan, 'orphan');
    touch($secondDisk->path($orphan), now()->subDays(2)->timestamp);
    $this->artisan('eduflow:prune-files')->assertSuccessful();
    $firstDisk->assertExists($firstPdf->pdf_path);
    $secondDisk->assertExists($secondPdf->pdf_path);
    $secondDisk->assertMissing($orphan);
});

test('an R2 outage leaves the public offer available and returns a sanitized media error', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $failing = Mockery::mock(schoolMediaDisk($course));
    $failing->shouldReceive('fileExists')->once()->with($pdf->pdf_path)
        ->andThrow(UnableToCheckFileExistence::forLocation('sensitive-path'));
    $storage->replaceDisk($storage->settings($course->school_id), $failing);

    $this->getJson(route('public.asset', [$course->school->slug, $course->slug, 'pdf', $pdf->id]))
        ->assertServiceUnavailable()->assertJsonPath('message', 'Arquivo temporariamente indisponível.')->assertDontSee('sensitive-path');
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))->assertOk()->assertSee($plan->name);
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
    $storage->replaceDisk($storage->settings($course->school_id), $failing);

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
