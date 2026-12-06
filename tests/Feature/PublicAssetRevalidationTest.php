<?php

use App\Models\Content;
use App\Models\Course;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;

test('draft and published course pages use the same immutable CDN path for a saved cover', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    $writer = app(CourseRecordWriter::class);
    $course = $writer->updateCourse($course, ['cover_path' => UploadedFile::fake()->image('primeira.png', 1200, 800)]);
    $url = cdnUrl($course->cover_path);
    $draft = route('preview.course', [$course, 'aulas', 'inicio' => 'comercial']);
    $public = route('public.course', [$course->school->slug, $course->slug, 'aulas', 'inicio' => 'comercial']);

    $this->get($draft)->assertOk()->assertSee($url, false);
    $this->get($public)->assertNotFound();
    app(CoursePublishing::class)->publish($course);
    $this->get($public)->assertOk()->assertSee($url, false);
    app(CoursePublishing::class)->changeStatus($course->fresh(), 'draft');
    $this->get($public)->assertNotFound();
    schoolMediaDisk($course)->assertExists($course->cover_path);
});

test('the public URL is constrained to the configured hostname and owner prefix', function (): void {
    fakeSchoolStorage();
    $first = Course::factory()->create();
    $second = Course::factory()->create();
    $files = app(CourseFiles::class);
    $path = $files->prefix($first).'covers/example.webp';

    expect($files->url($first, $path))->toBe(cdnUrl($path));
    expect($files->url($second, $path))->toBeNull();
    expect($files->url($first, $files->prefix($first).'covers/../example.webp'))->toBeNull();
    expect($files->url($first, 'https://unexpected.example.test/cover.webp'))->toBeNull();
});

test('rendering a PDF with the public CDN URL requires no access to the storage disk', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    app(CoursePublishing::class)->publish($course);
    $storage->replaceDisk($storage->requireSettings($course->school_id), Mockery::mock(FilesystemAdapter::class));

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'apostilas', $pdf->id]))->assertOk();
    expect($response->viewData('materialReader')['url'])->toBe(cdnUrl($pdf->pdf_path));
});

test('the legacy media endpoints are retired for public and preview pages', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $this->get('/'.$course->school->slug.'/'.$course->slug.'/arquivo/cover/0')->assertNotFound();
    $this->get('/admin/preview/'.$course->id.'/arquivo/cover/0')->assertNotFound();
});
