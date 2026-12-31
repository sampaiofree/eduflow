<?php

use App\Models\Course;
use App\Models\Plan;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\SchoolStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use League\Flysystem\UnableToCheckFileExistence;

/** @return array{course: Course, disk: FilesystemAdapter, path: string, url: string, plan: Plan} */
function revalidatableImage(string $kind = 'cover'): array
{
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $owner = $kind === 'logo' ? $course->school : $course;
    $files = app(CourseFiles::class);
    $school = configureSchoolCertificate($course->school);
    if ($kind === 'certificate') {
        $path = $school->certificate_template_front_path;
        $plan->update(['certificate_hours' => 40]);
    } else {
        $path = $files->store(UploadedFile::fake()->image('imagem.png', 60, 40), $owner, 'covers');
        $owner->update([$kind === 'logo' ? 'logo_path' : 'cover_path' => $path]);
    }
    app(CoursePublishing::class)->publish($course);
    $course->refresh();
    $settings = app(SchoolStorage::class)->requireSettings($course->school_id);
    $disk = schoolMediaDisk($course);
    $url = route('public.asset', [
        'school' => $course->school->slug, 'course' => $course->slug,
        'kind' => $kind, 'id' => $kind === 'certificate' ? $plan->id : 0,
        ...($kind === 'certificate' ? ['side' => 'front'] : ['v' => $files->publicImageVersion($path, $settings)]),
    ]);

    return compact('course', 'disk', 'path', 'url', 'plan');
}

test('a public image revalidates its cached bytes and supports head requests', function (string $kind): void {
    ['url' => $url, 'disk' => $disk, 'path' => $path] = revalidatableImage($kind);

    $response = $this->get($url)->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, private')
        ->assertHeader('Content-Type', 'image/png')->assertHeader('ETag');
    $etag = $response->headers->get('ETag');
    expect($response->getContent())->toBe($disk->get($path));
    $this->get($url, ['If-None-Match' => 'W/'.$etag])->assertNotModified()->assertContent('')
        ->assertHeader('ETag', $etag)->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, private');
    $this->get($url, ['If-None-Match' => '"outdated"'])->assertOk()->assertContent($disk->get($path));
    $this->head($url)->assertOk()->assertContent('')->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Content-Length', (string) $disk->size($path));
})->with(['cover', 'logo']);

test('generated certificate samples revalidate without exposing the private school art', function (): void {
    ['url' => $url, 'disk' => $disk, 'path' => $path] = revalidatableImage('certificate');

    $preview = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'no-cache, private')->assertHeader('ETag');

    expect($preview->getContent())->not->toBe($disk->get($path));
    $this->get($url, ['If-None-Match' => $preview->headers->get('ETag')])->assertNotModified()->assertContent('');
    $this->head($url)->assertOk()->assertContent('')->assertHeader('Content-Type', 'image/png');
});

test('revalidation never retains an image whose publication or association was withdrawn', function (string $change, string $kind): void {
    ['course' => $course, 'url' => $url, 'plan' => $plan] = revalidatableImage($kind);
    $etag = $this->get($url)->assertOk()->headers->get('ETag');

    match ($change) {
        'school' => $course->school->update(['status' => 'inactive']),
        'course' => $course->update(['status' => 'draft']),
        'certificate' => $plan->update(['certificate_hours' => null]),
        'plan' => $plan->update(['status' => 'inactive']),
        'replacement' => $course->update(['cover_path' => null]),
    };

    $this->get($url, ['If-None-Match' => $etag])->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
})->with([
    'inactive school' => ['school', 'logo'],
    'unpublished course' => ['course', 'cover'],
    'removed certificate hours' => ['certificate', 'certificate'],
    'inactive associated plan' => ['plan', 'certificate'],
    'removed cover' => ['replacement', 'cover'],
]);

test('a missing stored image cannot return not modified', function (): void {
    ['url' => $url, 'disk' => $disk, 'path' => $path] = revalidatableImage();
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $disk->delete($path);

    $this->get($url, ['If-None-Match' => $etag])->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
});

test('storage versions and the former immutable URLs cannot validate a public image', function (): void {
    ['course' => $course, 'url' => $url, 'path' => $path] = revalidatableImage();
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $settings = app(SchoolStorage::class)->requireSettings($course->school_id);
    $oldVersion = hash('sha256', $settings->id.'|'.$settings->version.'|'.$path);
    $legacyUrl = preg_replace('/v=[a-f0-9]+/', 'v='.$oldVersion, $url);
    $this->get($legacyUrl, ['If-None-Match' => $etag])->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
    $settings->increment('version');

    $this->get($url, ['If-None-Match' => $etag])->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
});

test('a cached certificate cannot validate through another school or course', function (): void {
    ['course' => $course, 'url' => $url] = revalidatableImage('certificate');
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $otherCourse = Course::factory()->for($course->school)->create(['status' => 'published']);
    $otherSchoolCourse = Course::factory()->create(['status' => 'published']);

    foreach ([$otherCourse, $otherSchoolCourse] as $other) {
        $otherUrl = str_replace('/'.$course->school->slug.'/'.$course->slug.'/', '/'.$other->school->slug.'/'.$other->slug.'/', $url);
        $this->get($otherUrl, ['If-None-Match' => $etag])->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
    }
});

test('a storage outage during revalidation does not authorize reuse of the cached image', function (): void {
    ['course' => $course, 'url' => $url, 'path' => $path, 'disk' => $disk] = revalidatableImage();
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $storage = app(SchoolStorage::class);
    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('fileExists')->once()->with($path)->andThrow(UnableToCheckFileExistence::forLocation($path));
    $storage->replaceDisk($storage->requireSettings($course->school_id), $failingDisk);

    $this->get($url, ['If-None-Match' => $etag])->assertServiceUnavailable()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
});

test('preview images keep no store even when sent a public validator', function (): void {
    ['course' => $course, 'url' => $url] = revalidatableImage();
    $etag = $this->get($url)->assertOk()->headers->get('ETag');

    $this->get(route('preview.asset', ['course' => $course, 'kind' => 'cover', 'id' => 0]), ['If-None-Match' => $etag])
        ->assertRedirect()->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
});

test('the student header logo reuses cached bytes through its stable school URL', function (): void {
    ['course' => $course, 'disk' => $disk, 'path' => $path] = revalidatableImage('logo');
    $url = route('student.logo', $course->school->slug);

    $response = $this->get($url);

    $response->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('ETag')
        ->assertHeaderMissing('Location')->assertContent($disk->get($path))
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, private');
    $etag = $response->headers->get('ETag');
    $this->get($url, ['If-None-Match' => $etag])->assertNotModified()->assertContent('')->assertHeader('ETag', $etag);
    $this->head($url)->assertOk()->assertContent('')->assertHeader('Content-Length', (string) $disk->size($path));
});

test('replacing the school logo refreshes the student header image at the same URL', function (): void {
    ['course' => $course, 'disk' => $disk] = revalidatableImage('logo');
    $url = route('student.logo', $course->school->slug);
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $replacement = app(CourseFiles::class)->store(UploadedFile::fake()->image('nova-marca.png', 90, 50), $course->school, 'covers');
    $course->school->update(['logo_path' => $replacement]);

    $response = $this->get($url, ['If-None-Match' => $etag]);

    $response->assertOk()->assertContent($disk->get($replacement));
    expect($response->headers->get('ETag'))->not->toBe($etag);
});

test('a removed student logo cannot validate cached bytes', function (): void {
    ['course' => $course, 'disk' => $disk, 'path' => $path] = revalidatableImage('logo');
    $url = route('student.logo', $course->school->slug);
    $etag = $this->get($url)->assertOk()->headers->get('ETag');
    $disk->delete($path);

    $this->get($url, ['If-None-Match' => $etag])->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
});
