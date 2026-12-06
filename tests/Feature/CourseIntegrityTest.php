<?php

use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\Plan;
use App\Services\CourseData;
use App\Services\CourseDuplication;
use App\Services\CourseFiles;
use App\Services\CourseOrdering;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\VideoUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

test('a course needs content or an active plan before publishing', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class);
    expect($course->fresh()->status)->toBe('draft');
});
test('free content without offers can be published', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVisual()->create();
    app(CoursePublishing::class)->publish($course);
    expect($course->fresh()->status)->toBe('published');
    expect(app(CourseData::class)->get($course)['barPlan'])->toBeNull();
});
test('premium content requires an active plan', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->create(['status' => 'published']);
    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class);
});
test('deactivating the last plan rolls back when premium content is published', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    Content::factory()->for($course)->create(['status' => 'published']);
    app(CoursePublishing::class)->publish($course);
    expect(fn () => app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $plan))->toThrow(ValidationException::class);
    expect($plan->fresh()->status)->toBe('active');
});
test('a published free item cannot lack its required media', function (string $type): void {
    [$course] = managedCourse();
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, ['type' => $type, 'title' => 'Material', 'is_free' => true, 'status' => 'published']))->toThrow(ValidationException::class);
    expect($course->contents()->count())->toBe(0);
})->with(['pdf', 'video']);
test('contents cannot use a module from another course or content type', function (bool $otherCourse): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($otherCourse ? Course::factory()->create() : $course)->create(['type' => $otherCourse ? 'pdf' : 'video']);
    expect(fn () => app(CourseRecordWriter::class)->save($course, Content::class, ['type' => 'pdf', 'title' => 'Material', 'module_id' => $module->id]))->toThrow(ValidationException::class);
})->with([true, false]);
test('plan certificate associations cannot cross courses', function (): void {
    [$course] = managedCourse();
    $certificate = Certificate::factory()->create();
    expect(fn () => app(CourseRecordWriter::class)->save($course, Plan::class, ['name' => 'Oferta', 'price_cents' => 990, 'certificate_ids' => [$certificate->id]]))->toThrow(ValidationException::class);
    expect($course->plans()->count())->toBe(0);
});
test('recommendation and commercial bar are independent and fall back by order', function (): void {
    [$course] = managedCourse();
    $first = Plan::factory()->for($course)->active()->create(['sort_order' => 1, 'price_cents' => 9700]);
    $second = Plan::factory()->for($course)->active()->create(['sort_order' => 2, 'price_cents' => 990]);
    $writer = app(CourseRecordWriter::class);
    $writer->markPlan($course, $second, 'recommended_plan_id');
    expect(app(CourseData::class)->get($course->fresh())['barPlan']->id)->toBe($first->id);
    $writer->markPlan($course, $second, 'bar_plan_id');
    expect($course->fresh()->recommended_plan_id)->toBe($second->id);
    $writer->save($course, Plan::class, ['status' => 'inactive'], $second);
    expect($course->fresh()->bar_plan_id)->toBeNull();
    expect(app(CourseData::class)->get($course->fresh())['barPlan']->id)->toBe($first->id);
});
test('removing a module preserves its contents in deterministic order', function (): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create();
    $loose = Content::factory()->for($course)->create(['sort_order' => 3]);
    $child = Content::factory()->for($course)->create(['module_id' => $module->id]);
    app(CourseRecordWriter::class)->delete($course, $module);
    expect($child->fresh()->module_id)->toBeNull();
    expect($child->fresh()->sort_order)->toBe(4);
    expect($loose->fresh())->not->toBeNull();
});
test('reordering stays within the current course and module', function (): void {
    [$course] = managedCourse();
    $one = Content::factory()->for($course)->create(['sort_order' => 1]);
    $two = Content::factory()->for($course)->create(['sort_order' => 2]);
    $other = Content::factory()->create();
    app(CourseOrdering::class)->reorder($course, Content::class, [$two->id, $one->id], 'pdf');
    expect($two->fresh()->sort_order)->toBe(1);
    expect(fn () => app(CourseOrdering::class)->reorder($course, Content::class, [$other->id, $one->id], 'pdf'))->toThrow(ValidationException::class);
});
test('duplicating copies files and remaps associations without changing the source', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create();
    $pdf = Content::factory()->for($course)->freeVisual()->create(['module_id' => $module->id]);
    $files = app(CourseFiles::class);
    $images = [
        ['path' => $files->store(UploadedFile::fake()->image('frente.png'), $course, 'certificates'), 'label' => 'Frente'],
        ['path' => $files->store(UploadedFile::fake()->image('verso.png'), $course, 'certificates'), 'label' => 'Verso'],
    ];
    $certificate = Certificate::factory()->for($course)->create(['model_images' => $images]);
    $plan = Plan::factory()->for($course)->active()->create();
    $plan->certificates()->attach($certificate->id, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $course->update(['bar_plan_id' => $plan->id, 'recommended_plan_id' => $plan->id]);
    $copy = app(CourseDuplication::class)->duplicate($course);
    expect($copy->status)->toBe('draft');
    expect($copy->requires_commercial_review)->toBeTrue();
    expect($copy->slug)->not->toBe($course->slug);
    expect($copy->contents()->first()->module_id)->toBe($copy->modules()->first()->id);
    expect($copy->contents()->first()->pages()->sole()->image_path)->not->toBe($pdf->pages()->sole()->image_path);
    schoolMediaDisk($course)->assertExists($copy->contents()->first()->pages()->sole()->image_path);
    expect($copy->plans()->first()->certificates()->first()->id)->toBe($copy->certificates()->first()->id);
    $copiedImages = $copy->certificates()->first()->modelImages();
    expect(array_column($copiedImages, 'label'))->toBe(['Frente', 'Verso']);
    foreach ($copiedImages as $index => $image) {
        expect($image['path'])->toStartWith($files->prefix($copy));
        expect(schoolMediaDisk($course)->get($image['path']))->toBe(schoolMediaDisk($course)->get($images[$index]['path']));
    }
    expect($copy->recommended_plan_id)->toBe($copy->plans()->first()->id);
    expect(fn () => app(CoursePublishing::class)->publish($copy))->toThrow(ValidationException::class);
    expect($course->fresh()->contents()->count())->toBe(1);
});
test('duplication cleans copied files when storage fails midway', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $first = Content::factory()->for($course)->freeVisual()->create();
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $course->update(['cover_path' => null]);
    $disk = schoolMediaDisk($course);
    // An interrupted source file must leave neither a partial copy nor a database draft.
    $disk->delete($pdf->pages()->sole()->image_path);
    expect(fn () => app(CourseDuplication::class)->duplicate($course))->toThrow(ValidationException::class);
    expect(Course::count())->toBe(1);
    expect($disk->allFiles())->toBe([$first->pages()->sole()->image_path]);
});
test('video embedding only accepts supported HTTPS provider URLs', function (string $url, ?string $expected): void {
    expect(app(VideoUrl::class)->embed($url))->toBe($expected);
})->with([
    ['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    ['https://vimeo.com/123456/abc123', 'https://player.vimeo.com/video/123456?dnt=1&h=abc123'],
    ['javascript:alert(1)', null], ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', null], ['http://youtu.be/dQw4w9WgXcQ', null], ['<iframe></iframe>', null],
]);
test('the last active superadmin cannot be demoted or disabled', function (): void {
    [$course,$admin] = managedCourse();
    expect(fn () => $admin->update(['is_superadmin' => false]))->toThrow(ValidationException::class);
    expect($admin->fresh()->is_superadmin)->toBeTrue();
});
test('money is rendered without floating point conversion', function (): void {
    $plan = Plan::factory()->make(['price_cents' => 990]);
    expect($plan->formattedPrice())->toBe('R$ 9,90');
});
