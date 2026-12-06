<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Validation\ValidationException;

class CoverVariants
{
    public function __construct(private CourseFiles $files, private SchoolStorage $storage) {}

    /** @return array<int, string> */
    public function paths(Course $course): array
    {
        $variants = $course->cover_variants;
        if (! $course->cover_path || ! in_array($course->cover_path, array_column($variants['files'] ?? [], 'path'), true)) {
            return [];
        }

        return array_column(array_filter($variants['files'], fn (array $file): bool => $this->storage->authorizedPath($file['path'] ?? null, $this->files->prefix($course))), 'path', 'width');
    }

    /** @return array{width: int, height: int}|null */
    public function dimensions(Course $course): ?array
    {
        if (! in_array($course->cover_path, $this->paths($course), true)) {
            return null;
        }
        foreach ($course->cover_variants['files'] as $file) {
            if ($file['path'] === $course->cover_path && ($file['height'] ?? 0) > 0 && $file['width'] > 0) {
                return ['width' => $file['width'], 'height' => $file['height']];
            }
        }

        return null;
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
            } elseif ($record->cover_path) {
                $variants = $record->cover_variants;
                foreach ($variants['files'] as &$file) {
                    if (! isset($file['height'])) {
                        $file = array_replace($file, $this->storedDimensions($record, $file['path']));
                    }
                }
                unset($file);
                if ($variants !== $record->cover_variants) {
                    $record->cover_variants = $variants;
                    $record->save();
                    $count++;
                }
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

    /** @return array{width: int, height: int} */
    private function storedDimensions(Course $course, string $path): array
    {
        $invalid = fn (): ValidationException => ValidationException::withMessages(['file' => 'Não foi possível identificar as dimensões da capa.']);
        if (! $this->storage->authorizedPath($path, $this->files->prefix($course))) {
            throw $invalid();
        }
        $settings = $this->storage->requireSettings($course->school_id);
        $stream = $this->storage->perform(fn () => $this->storage->disk($settings)->readStream($path));
        if (! is_resource($stream)) {
            throw new MediaUnavailable;
        }
        try {
            $limit = (int) config('eduflow.image_max_kb') * 1024;
            $bytes = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }
        $dimensions = is_string($bytes) && strlen($bytes) <= $limit ? @getimagesizefromstring($bytes) : false;
        if (! $dimensions || ! in_array($dimensions['mime'], CourseFiles::IMAGE_MIMES, true)) {
            throw $invalid();
        }

        return ['width' => $dimensions[0], 'height' => $dimensions[1]];
    }
}
