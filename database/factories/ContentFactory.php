<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Services\SchoolStorage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Content> */
class ContentFactory extends Factory
{
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'school_id' => fn (array $attributes) => Course::findOrFail($attributes['course_id'])->school_id, 'title' => fake()->sentence(3), 'type' => 'pdf', 'is_free' => false, 'status' => 'draft', 'sort_order' => 1];
    }

    public function freeVideo(): static
    {
        return $this->state(fn (): array => ['type' => 'video', 'is_free' => true, 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'status' => 'published']);
    }

    public function freeVisual(): static
    {
        return $this->state(['type' => 'pdf', 'access_level' => 'public', 'material_format' => 'images', 'status' => 'draft'])
            ->afterCreating(function (Content $content): void {
                ContentPage::factory()->for($content)->create();
                $content->update(['status' => 'published']);
            });
    }

    public function freePdf(): static
    {
        return $this->state(['type' => 'pdf', 'is_free' => true, 'status' => 'published'])->afterMaking(function (Content $content): void {
            $course = Course::findOrFail($content->course_id);
            $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/pdfs/'.Str::uuid().'.pdf';
            $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R >>', "<< /Length 0 >>\nstream\n\nendstream"];
            $pdf = "%PDF-1.4\n";
            $offsets = [0];
            foreach ($objects as $i => $object) {
                $offsets[] = strlen($pdf);
                $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
            }
            $xref = strlen($pdf);
            $pdf .= "xref\n0 5\n0000000000 65535 f \n";
            foreach (array_slice($offsets, 1) as $offset) {
                $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
            }
            $pdf .= "trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
            $storage = app(SchoolStorage::class);
            $storage->disk($storage->requireSettings($course->school_id))->put($path, $pdf, ['ContentType' => 'application/pdf']);
            $content->pdf_path = $path;
        });
    }
}
