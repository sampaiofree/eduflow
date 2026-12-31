<?php

use App\Models\Content;
use App\Models\Plan;
use App\Services\CourseData;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

test('new course covers reserve their actual dimensions before the image loads', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    app(CourseRecordWriter::class)->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('capa.png', 1200, 800)]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'aulas']))->assertOk();
    $image = HTMLDocument::createFromString($response->getContent())->querySelector('.course-hero-image');

    expect($image->getAttribute('width'))->toBe('960');
    expect($image->getAttribute('height'))->toBe('640');
    expect($image->getAttribute('fetchpriority'))->toBe('high');
    expect($image->hasAttribute('loading'))->toBeFalse();
    $response->assertDontSee(['data-course-images', '<iframe', 'data-material-reader', '/css/filament/', '/livewire/livewire.js'], false);
});

test('already optimized legacy covers gain dimensions and an intermediate variant while retaining their files', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $writer = app(CourseRecordWriter::class);
    $writer->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('capa.png', 1200, 800)]);
    $variants = $course->fresh()->cover_variants;
    $disk = schoolMediaDisk($course);
    $intermediate = array_splice($variants['files'], 1, 1)[0];
    $disk->delete($intermediate['path']);
    $bytes = [];
    foreach ($variants['files'] as &$file) {
        $bytes[$file['path']] = $disk->get($file['path']);
        unset($file['height']);
    }
    unset($file);
    $course->cover_variants = $variants;
    $course->save();

    $this->artisan('eduflow:optimize-covers', ['--course' => $course->id])->assertSuccessful();

    $updated = $course->fresh()->cover_variants;
    expect(array_column($updated['files'], 'width'))->toBe([480, 720, 960]);
    expect(array_column($updated['files'], 'height'))->toBe([320, 480, 640]);
    expect($course->fresh()->cover_path)->toBe($variants['files'][1]['path']);
    foreach ($bytes as $path => $original) {
        expect($disk->get($path))->toBe($original);
    }
    expect($disk->allFiles('schools/'.$course->school_id.'/courses/'.$course->id.'/covers'))->toHaveCount(3);
    $this->artisan('eduflow:optimize-covers', ['--course' => $course->id])->assertSuccessful();
    expect($course->fresh()->cover_variants)->toBe($updated);
});

test('duplicating a course preserves the cover dimensions and copies its variants', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    app(CourseRecordWriter::class)->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('capa.png', 1200, 800)]);
    $original = $course->fresh()->cover_variants;

    $copy = app(CourseDuplication::class)->duplicate($course);

    expect(array_column($copy->cover_variants['files'], 'height'))->toBe([320, 480, 640]);
    expect(array_column($copy->cover_variants['files'], 'path'))->not->toBe(array_column($original['files'], 'path'));
    $disk = schoolMediaDisk($course);
    foreach ($copy->cover_variants['files'] as $index => $variant) {
        expect($disk->get($variant['path']))->toBe($disk->get($original['files'][$index]['path']));
    }
});

test('public data omits draft contents and inactive plans while reusing its loaded school', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $video = Content::factory()->for($course)->freeVideo()->create();
    $draft = Content::factory()->for($course)->create(['type' => 'video']);
    $active = Plan::factory()->for($course)->active()->create();
    Plan::factory()->for($course)->create();
    $course = $course->fresh()->load('school');
    DB::enableQueryLog();

    $data = app(CourseData::class)->get($course);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($data['course']->contents->modelKeys())->toBe([$video->id]);
    expect($data['course']->plans->modelKeys())->toBe([$active->id]);
    expect(collect($queries)->filter(fn (array $query): bool => str_contains($query['query'], 'from "schools"')))->toBeEmpty();
    $preview = app(CourseData::class)->get($course, preview: true);
    expect($preview['contents']->modelKeys())->toBe([$video->id, $draft->id]);
});
