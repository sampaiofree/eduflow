<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\SchoolCapabilities;
use App\Services\SchoolShowcase;
use App\Services\SchoolWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('the school catalog promotes the selected public courses in order without exposing stale or foreign selections', function (): void {
    $school = School::factory()->create();
    $courses = Course::factory()->for($school)->count(4)->sequence(['title' => 'A'], ['title' => 'B'], ['title' => 'C'], ['title' => 'D'])->create(['status' => 'published']);
    $other = Course::factory()->create(['status' => 'published']);
    $courses[2]->update(['status' => 'draft']);
    $school->school_page = ['featured_course_ids' => [$other->id, $courses[3]->id, $courses[2]->id, $courses[1]->id]];

    $page = app(SchoolShowcase::class)->catalog($school, '')['courses'];

    expect($page->pluck('title')->all())->toBe(['D', 'B', 'A']);
    expect($page->pluck('featured')->all())->toBe([true, true, false]);
});

test('the catalog displays an optional starting price and an actual public certificate preview', function (): void {
    fakeSchoolStorage();
    $school = configureSchoolCertificate(School::factory()->create());
    $course = Course::factory()->for($school)->create(['status' => 'published', 'description' => '<b>Atendimento</b>']);
    Plan::factory()->for($course)->create(['price_cents' => 100]);
    Plan::factory()->for($course)->active()->create(['price_cents' => 4990]);
    $certified = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40, 'price_cents' => 9000]);
    $showcase = app(SchoolShowcase::class);

    expect($showcase->catalog($school, '')['courses']->first()->price_label)->toBeNull();
    $school->school_page = ['show_prices' => true];
    $catalog = $showcase->catalog($school, '', ['utm_source' => 'anuncio']);
    $card = $catalog['courses']->first();
    expect($card->card_description)->toBe('Atendimento');
    expect($card->price_label)->toBe('A partir de R$ 49,90');
    expect($card->action_url)->toBe(route('public.course', [$school->slug, $course->slug, 'utm_source' => 'anuncio']));
    expect($catalog['certificatePreview'])->toBe([
        'course_title' => $course->title,
        'hours' => 40,
        'image_url' => route('public.asset', [$school->slug, $course->slug, 'certificate', $certified->id]),
        'url' => route('public.course', [$school->slug, $course->slug, 'certificados', 'utm_source' => 'anuncio']),
    ]);
});

test('the free lesson link requires a published accessible video and distinguishes workbooks', function (): void {
    fakeSchoolStorage();
    $school = School::factory()->create();
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    Content::factory()->for($course)->freeVideo()->create(['status' => 'draft']);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    Content::factory()->for($course)->freeVisual()->create();
    $showcase = app(SchoolShowcase::class);
    $card = $showcase->catalog($school, '')['courses']->first();

    expect($card->is_free_sample)->toBeFalse();
    expect($card->cover_materials)->toBe(1);
    expect($card->action_label)->toBe('Conhecer o curso');

    Content::factory()->for($course)->freeVideo()->create();
    $card = $showcase->catalog($school, '')['courses']->first();
    expect($card->is_free_sample)->toBeTrue();
    expect($card->action_label)->toBe('Ver aula grátis');
});

test('the catalog only serves authorized text testimonials without photos or ratings', function (): void {
    $school = School::factory()->create();
    $course = Course::factory()->for($school)->create(['status' => 'published', 'presentation_testimonials' => [
        ['name' => 'Rosa', 'text' => 'Confidencial', 'authorized' => false],
        ['name' => 'Ana', 'text' => 'Gostei das aulas', 'authorized' => true, 'rating' => 5, 'photo' => 'foto.webp'],
    ]]);

    $catalog = app(SchoolShowcase::class)->catalog($school, '');
    expect($catalog['testimonials'])->toBe([[
        'name' => 'Ana', 'text' => 'Gostei das aulas', 'course_title' => $course->title,
    ]]);
    expect($catalog['courses']->first()->toArray())->not->toHaveKey('presentation_testimonials');
    expect($catalog['certificatePreview'])->toBeNull();
});

test('licensed catalog prices need credits and eligible paid content for the exact plan', function (string $kind): void {
    fakeSchoolStorage();
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $official->id]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $school = School::factory()->create(['partner_since' => now(), 'school_page' => ['show_prices' => true]]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $offer = LicensingOffer::factory()->create(['source_course_id' => Course::factory()->for($official), 'catalog_status' => 'available']);
    $license = SchoolLicense::factory()->for($offer, 'offer')->for($school, 'licensee')->create();
    $link = CourseLicense::factory()->for($license)->for($course)->create();
    $factory = Content::factory()->for($course);
    $item = ($kind === 'video' ? $factory->freeVideo() : $factory->freeVisual())->create(['access_level' => 'paid']);
    if ($kind !== 'video') {
        $suffix = $kind === 'shared' ? '1/shared-material/item/'.str_repeat('a', 64).'/'.str_repeat('f', 64).'.enc' : 'material-pages/item.enc';
        $item->pages()->update(['image_path' => "schools/{$school->id}/courses/{$course->id}/".$suffix]);
    }
    Plan::factory()->for($course)->active()->create(['price_cents' => 100]);
    $plan = Plan::factory()->for($course)->active()->create(['price_cents' => 3590]);
    $plan->contents()->attach($item, ['school_id' => $school->id, 'course_id' => $course->id]);
    $showcase = app(SchoolShowcase::class);

    expect($showcase->catalog($school, '')['courses']->first()->price_label)->toBeNull();
    app(SchoolWallet::class)->adjust($school->id, 1, null, (string) Str::uuid(), 'Saldo inicial');
    expect($showcase->catalog($school, '')['courses']->first()->price_label)->toBeNull();
    DB::table('licensed_contents')->insert([
        'course_license_id' => $link->id, 'course_id' => $course->id, 'content_id' => $item->id,
        'source_key' => 'item', 'source_revision' => str_repeat('a', 64), 'free_ceiling' => 'paid', 'imported_at' => now(),
    ]);
    expect($showcase->catalog($school, '')['courses']->first()->price_label)->toBe('R$ 35,90');
    if ($kind === 'shared') {
        DB::table('licensed_contents')->where('content_id', $item->id)->update(['source_revision' => str_repeat('b', 64)]);
        expect($showcase->catalog($school, '')['courses']->first()->price_label)->toBeNull();
    }
})->with(['video', 'local', 'shared']);

test('catalog query count does not grow with the number of courses', function (): void {
    $school = School::factory()->create(['school_page' => ['show_prices' => true]]);
    $courses = Course::factory()->for($school)->count(12)->create(['status' => 'published']);
    foreach ($courses as $course) {
        Plan::factory()->for($course)->active()->create();
        Content::factory()->for($course)->freeVideo()->create();
    }
    $courses->first()->update(['title' => 'Treinamento exclusivo']);
    $catalog = app(SchoolShowcase::class);
    DB::enableQueryLog();
    try {
        $single = $catalog->catalog($school, 'Treinamento exclusivo');
        $count = count(DB::getQueryLog());
        DB::flushQueryLog();
        $page = $catalog->catalog($school, '');
        expect(DB::getQueryLog())->toHaveCount($count);
    } finally {
        DB::disableQueryLog();
    }

    expect($single['courses']->total())->toBe(1);
    expect($page['courses']->items())->toHaveCount(12);
});

test('legacy licensed offers show prices only while each license can admit a new student', function (): void {
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $school = School::factory()->create(['school_page' => ['show_prices' => true]]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    Plan::factory()->for($course)->active()->create(['price_cents' => 1990]);
    $license = SchoolLicense::factory()->for($school, 'licensee')->create();
    CourseLicense::factory()->for($course)->for($license)->create();
    $catalog = app(SchoolShowcase::class);

    expect($catalog->catalog($school, '')['courses']->first()->price_label)->toBeNull();
    grantTestCredits($license, 1);
    expect($catalog->catalog($school, '')['courses']->first()->price_label)->toBe('R$ 19,90');
    config(['eduflow.licensing.enrollments_enabled' => false]);
    expect($catalog->catalog($school, '')['courses']->first()->price_label)->toBeNull();
});
