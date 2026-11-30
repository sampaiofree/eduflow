<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentPage;
use App\Services\CourseFiles;
use App\Services\SchoolStorage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ContentPage> */
class ContentPageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'content_id' => Content::factory()->state(['access_level' => 'public', 'material_format' => 'images']),
            'school_id' => fn (array $attributes): int => Content::findOrFail($attributes['content_id'])->school_id,
            'image_path' => function (array $attributes): string {
                $course = Content::findOrFail($attributes['content_id'])->course;

                return app(CourseFiles::class)->prefix($course).'material-pages/'.Str::uuid().'.webp';
            },
            'thumbnail_path' => fn (array $attributes): string => $attributes['image_path'],
            'original_filename' => '001.png',
            'width' => 360,
            'height' => 640,
            'sort_order' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (ContentPage $page): void {
            $image = imagecreatetruecolor($page->width, $page->height);
            imagefill($image, 0, 0, imagecolorallocate($image, 245, 250, 255));
            imagestring($image, 5, 24, 40, 'EduFlow | Demonstracao', imagecolorallocate($image, 6, 73, 143));
            imagestring($image, 5, 24, 80, 'Pagina '.$page->sort_order, imagecolorallocate($image, 15, 23, 42));

            $stream = fopen('php://memory', 'w+b');
            try {
                imagewebp($image, $stream, 90);
                rewind($stream);
                $storage = app(SchoolStorage::class);
                $disk = $storage->disk($storage->requireSettings($page->school_id));
                $disk->writeStream($page->image_path, $stream, ['ContentType' => 'image/webp', 'CacheControl' => 'private, no-store']);
            } finally {
                fclose($stream);
            }
        });
    }
}
