<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Validation\ValidationException;

class CoverVariants
{
    public function __construct(private CourseFiles $files, private SchoolStorage $storage) {}

    /** @return array<int, string> */
    public function paths(Course $course, SchoolStorageSetting $settings): array
    {
        $variants = $course->cover_variants;
        if (! $course->cover_path || ($variants['source'] ?? null) !== $this->files->imageSourceVersion($course->cover_path, $settings)) {
            return [];
        }

        return array_column($variants['files'], 'path', 'width');
    }

    /** @return array{width: int, height: int}|null */
    public function dimensions(Course $course, SchoolStorageSetting $settings): ?array
    {
        if (! in_array($course->cover_path, $this->paths($course, $settings), true)) {
            return null;
        }
        foreach ($course->cover_variants['files'] as $file) {
            if ($file['path'] === $course->cover_path && ($file['height'] ?? 0) > 0 && $file['width'] > 0) {
                return ['width' => $file['width'], 'height' => $file['height']];
            }
        }

        return null;
    }

    public function refreshStorageVersion(SchoolStorageSetting $previous, SchoolStorageSetting $current): void
    {
        Course::where('school_id', $current->school_id)
            ->whereNotNull('cover_path')->whereNotNull('cover_variants')
            ->select(['id', 'cover_path', 'cover_variants'])
            ->eachById(function (Course $course) use ($previous, $current): void {
                $previousSource = $this->files->imageSourceVersion($course->cover_path, $previous);
                if (($course->cover_variants['source'] ?? null) !== $previousSource) {
                    return;
                }

                Course::whereKey($course->id)->where('cover_path', $course->cover_path)
                    ->where('cover_variants->source', $previousSource)->toBase()
                    ->update(['cover_variants->source' => $this->files->imageSourceVersion($course->cover_path, $current)]);
            });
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
                $settings = $this->storage->requireSettings($record->school_id);
                $variants = $record->cover_variants;
                $source = $this->files->imageSourceVersion($record->cover_path, $settings);
                $refreshSource = ($variants['source'] ?? null) !== $source;
                foreach ($variants['files'] as &$file) {
                    if ($refreshSource || ! isset($file['height'])) {
                        $file = array_replace($file, $this->storedDimensions($record, $settings, $file['path']));
                    }
                }
                unset($file);
                $primary = array_column($variants['files'], null, 'path')[$record->cover_path];
                $size = max($primary['width'], $primary['height']);
                $intermediateSize = CourseImageEncoder::INTERMEDIATE_COVER_SIZE;
                $hasIntermediate = array_any($variants['files'], fn (array $file): bool => max($file['width'], $file['height']) === $intermediateSize);
                if ($size > $intermediateSize && ! $hasIntermediate) {
                    $width = max(1, (int) round($primary['width'] * ($intermediateSize / $size)));
                    if (! in_array($width, array_column($variants['files'], 'width'), true)) {
                        $intermediate = $optimize($record->cover_path, 'covers', true);
                        $variants['files'] = array_merge($variants['files'], $intermediate['cover_variants']['files']);
                        usort($variants['files'], fn (array $first, array $second): int => $first['width'] <=> $second['width']);
                    }
                }
                $variants['source'] = $source;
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
    private function storedDimensions(Course $course, SchoolStorageSetting $settings, string $path): array
    {
        $invalid = fn (): ValidationException => ValidationException::withMessages(['file' => 'Não foi possível identificar as dimensões da capa.']);
        if (! $this->storage->authorizedPath($path, $this->files->prefix($course))) {
            throw $invalid();
        }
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
