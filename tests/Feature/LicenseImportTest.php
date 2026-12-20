<?php

use App\Jobs\CopyLicensedCourse;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\CourseDuplication;
use App\Services\CourseRecordWriter;
use App\Services\LicensedMaterialMedia;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use App\Services\SchoolStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

test('a course import copies protected media into the licensee storage and preserves permanent links on duplication', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([CopyLicensedCourse::class]);
    fakeSchoolStorage();
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
    }
    $licensee = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($licensee)->create());
    $source = Course::factory()->for($producer)->create();
    $video = Content::factory()->for($source)->freeVideo()->create();
    $material = Content::factory()->for($source)->freeVisual()->create();
    $offer = LicensingOffer::factory()->create(['source_course_id' => $source->id, 'producer_school_id' => $producer->id]);
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $licensee->id]);
    $importer = app(LicenseImport::class);
    $id = $importer->prepare($license, 'synthetic-import');
    expect($importer->prepare($license, 'synthetic-import'))->toBe($id);
    Queue::assertPushed(CopyLicensedCourse::class, 1);
    $importer->run($id);
    $import = DB::table('licensing_imports')->find($id);
    expect($import->state)->toBe('complete');
    $copy = Course::findOrFail($import->course_id);
    expect($copy->school_id)->toBe($licensee->id)->and($copy->isLicensed())->toBeTrue()->and($copy->status)->toBe('draft')->and($copy->contents()->count())->toBe(2);
    $page = $copy->contents()->where('type', 'pdf')->firstOrFail()->pages()->sole();
    expect($page->image_path)->toEndWith('.enc')->and(schoolMediaDisk($copy)->get($page->image_path))->not->toBe(schoolMediaDisk($source)->get($material->pages()->sole()->image_path));
    expect(app(LicensedMaterialMedia::class)->read($copy, $page->image_path, app(SchoolStorage::class)->requireSettings($licensee->id)))->toBe(schoolMediaDisk($source)->get($material->pages()->sole()->image_path));
    $localVideo = $copy->contents()->where('type', 'video')->sole();
    expect(fn () => app(CourseRecordWriter::class)->save($copy, Content::class, ['video_url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa'], $localVideo))->toThrow(ValidationException::class);
    $duplicate = app(CourseDuplication::class)->duplicate($copy);
    expect($duplicate->courseLicenses()->pluck('school_license_id')->all())->toBe([$license->id])->and($duplicate->contents()->count())->toBe(2);
    $copy->contents()->delete();
    expect($copy->isLicensed())->toBeTrue();
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('a failed second workbook page leaves no partial link and the same import can be retried', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([CopyLicensedCourse::class]);
    fakeSchoolStorage();
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
    }
    $licensee = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($licensee)->create());
    $source = Course::factory()->for($producer)->create();
    $material = Content::factory()->for($source)->freeVisual()->create();
    $second = ContentPage::factory()->for($material)->create(['sort_order' => 2]);
    $sourceDisk = schoolMediaDisk($source);
    $bytes = $sourceDisk->get($second->image_path);
    $sourceDisk->delete($second->image_path);
    $offer = LicensingOffer::factory()->create(['source_course_id' => $source->id, 'producer_school_id' => $producer->id]);
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $licensee->id]);
    $importer = app(LicenseImport::class);
    $id = $importer->prepare($license, 'retry-copy');
    $importer->run($id);
    $import = DB::table('licensing_imports')->find($id);
    $target = Course::findOrFail($import->course_id);
    expect($import->state)->toBe('failed')->and($target->courseLicenses()->count())->toBe(0)->and($target->contents()->count())->toBe(0)->and($target->licensing_import_pending)->toBeTrue();
    expect(schoolMediaDisk($target)->allFiles('schools/'.$target->school_id.'/courses/'.$target->id.'/licensed-media'))->toBeEmpty();
    $sourceDisk->put($second->image_path, $bytes);
    $importer->run($id);
    expect(DB::table('licensing_imports')->find($id)->state)->toBe('complete')->and($target->courseLicenses()->count())->toBe(1)->and($target->contents()->sole()->pages()->count())->toBe(2);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('an explicit update preserves the local content identity and plans and removal at the source keeps the copy', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([CopyLicensedCourse::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
    }
    $licensee = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($licensee)->create());
    $source = Course::factory()->for($producer)->create();
    $video = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    $offer = LicensingOffer::factory()->create(['source_course_id' => $source->id, 'producer_school_id' => $producer->id]);
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $licensee->id]);
    $importer = app(LicenseImport::class);
    $id = $importer->prepare($license, 'version-one');
    $importer->run($id);
    $target = Course::findOrFail(DB::table('licensing_imports')->find($id)->course_id);
    $copy = $target->contents()->sole();
    $plan = Plan::factory()->for($target)->active()->create();
    app(CourseRecordWriter::class)->updateContentPlans($target, [$copy->id], [$plan->id]);
    expect(fn () => app(CourseRecordWriter::class)->save($target, Content::class, ['access_level' => 'public'], $copy))->toThrow(ValidationException::class);
    $old = $copy->video_url;
    $video->update(['video_url' => 'https://www.youtube.com/watch?v=abcdefghijk']);
    $repeated = $importer->prepare($license, 'version-repeat', $target->id, null, true, false);
    $importer->run($repeated);
    expect($copy->fresh()->video_url)->toBe($old);
    $updated = $importer->prepare($license, 'version-two', $target->id, null, true, true);
    $importer->run($updated);
    expect($copy->fresh()->video_url)->toBe($video->video_url)->and($copy->plans()->pluck('plans.id')->all())->toBe([$plan->id]);
    $video->delete();
    expect($copy->fresh()->video_url)->toBe('https://www.youtube.com/watch?v=abcdefghijk')->and($target->isLicensed())->toBeTrue();
    expect(app(LicensingOfferWriter::class)->items($offer))->toBeEmpty();
})->with(['legacy' => false, 'exclusive pilot' => true]);
