<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\School;
use Generator;
use Illuminate\Database\Eloquent\Builder;

class MediaReferences
{
    /** @return Generator<array{path: string, prefix: string}> */
    public function forSchool(School $school): Generator
    {
        $prefix = 'schools/'.$school->id.'/';
        if (filled($school->logo_path)) {
            yield ['path' => $school->logo_path, 'prefix' => $prefix.'brand/'];
        }

        foreach ($school->courses()->lazyById() as $course) {
            $coursePrefix = $prefix.'courses/'.$course->id.'/';
            foreach ($this->coursePaths($course) as $path) {
                if (is_string($path) && $path !== '') {
                    yield ['path' => $path, 'prefix' => $coursePrefix];
                }
            }
        }
    }

    public function manages(SchoolStorage $storage, int $schoolId, string $path): bool
    {
        return $storage->authorizedPath($path, 'schools/'.$schoolId.'/')
            && preg_match('~\Aschools/[0-9]+/(?:brand/|courses/[0-9]+/)~', $path) === 1;
    }

    private function coursePaths(Course $course): Generator
    {
        yield $course->cover_path;
        yield from array_column($course->cover_variants['files'] ?? [], 'path');

        foreach ($course->contents()->where('school_id', $course->school_id)->lazyById() as $content) {
            yield $content->pdf_path;
        }
        foreach (ContentPage::where('school_id', $course->school_id)->whereRelation('content', 'course_id', $course->id)->lazyById() as $page) {
            yield $page->image_path;
            yield $page->reading_path;
            yield $page->thumbnail_path;
        }
        foreach ($course->certificates()->where('school_id', $course->school_id)->lazyById() as $certificate) {
            yield $certificate->model_image_path;
            yield from array_column($certificate->modelImages(), 'path');
            yield from array_column($certificate->modelImages(), 'thumbnail');
        }
    }

    /** @param list<string> $paths
     * @return list<string>
     */
    public function unreferenced(int $schoolId, array $paths): array
    {
        $referenced = School::whereKey($schoolId)->whereIn('logo_path', $paths)->pluck('logo_path')->all();
        $referenced = array_merge($referenced, Content::where('school_id', $schoolId)->whereIn('pdf_path', $paths)->pluck('pdf_path')->all());

        foreach (ContentPage::where('school_id', $schoolId)->where(function (Builder $query) use ($paths): void {
            $query->whereIn('image_path', $paths)->orWhereIn('thumbnail_path', $paths)->orWhereIn('reading_path', $paths);
        })->get(['image_path', 'thumbnail_path', 'reading_path']) as $page) {
            array_push($referenced, $page->image_path, $page->thumbnail_path, $page->reading_path);
        }

        foreach (Course::where('school_id', $schoolId)->select('id', 'cover_path', 'cover_variants')->lazyById() as $course) {
            $covered = array_column($course->cover_variants['files'] ?? [], 'path');
            $referenced = [...$referenced, ...array_intersect([$course->cover_path, ...$covered], $paths)];
        }
        foreach (Certificate::where('school_id', $schoolId)->select('id', 'model_image_path', 'model_images')->lazyById() as $certificate) {
            $images = $certificate->modelImages();
            $referenced = [...$referenced, ...array_intersect([$certificate->model_image_path, ...array_column($images, 'path'), ...array_column($images, 'thumbnail')], $paths)];
        }

        return array_values(array_diff($paths, $referenced));
    }
}
