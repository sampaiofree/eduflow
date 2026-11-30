<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolStorageSetting;

class CoverVariants
{
    public function __construct(private CourseFiles $files) {}

    /** @return array<int, string> */
    public function paths(Course $course, SchoolStorageSetting $settings): array
    {
        $variants = $course->cover_variants;
        if (! $course->cover_path || ($variants['source'] ?? null) !== $this->files->publicImageVersion($course->cover_path, $settings)) {
            return [];
        }

        return array_column($variants['files'], 'path', 'width');
    }

    public function optimizeExisting(Course $course, bool $includeCertificates): int
    {
        return $this->files->withUploads($course, function (callable $store, callable $optimize) use ($course, $includeCertificates): int {
            $record = Course::lockForUpdate()->findOrFail($course->id);
            $count = 0;
            if ($record->cover_path && ! in_array($record->cover_path, array_column($record->cover_variants['files'] ?? [], 'path'), true)) {
                $cover = $optimize($record->cover_path, 'covers');
                $record->cover_path = $cover['path'];
                $record->cover_variants = $cover['cover_variants'];
                $record->save();
                $count++;
            }

            if ($includeCertificates) {
                foreach ($record->certificates as $certificate) {
                    $images = $certificate->modelImages();
                    foreach ($images as $index => $image) {
                        if (! isset($image['thumbnail'])) {
                            $optimized = $optimize($image['path'], 'certificates');
                            $images[$index]['path'] = $optimized['path'];
                            $images[$index]['thumbnail'] = $optimized['thumbnail'];
                            $count++;
                        }
                    }
                    if ($images !== $certificate->modelImages()) {
                        $certificate->update(['model_images' => $images]);
                    }
                }
            }

            return $count;
        });
    }
}
