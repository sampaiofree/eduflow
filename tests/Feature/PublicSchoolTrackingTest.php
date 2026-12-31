<?php

use App\Models\Course;
use App\Models\Plan;
use App\Models\School;

test('the school catalog uses its own pixel and keeps the access token private', function (): void {
    $school = School::factory()->create(['meta_pixel_id' => '00123456789', 'meta_access_token' => 'private-token']);
    Course::factory()->for($school)->create(['status' => 'published', 'meta_pixel_id' => '987654321']);

    $this->getJson(route('public.school.tracking.status', $school->slug))->assertOk()
        ->assertExactJson(['notice' => false, 'declined' => false, 'pixelId' => '00123456789'])
        ->assertHeaderContains('Cache-Control', 'no-store')->assertCookieMissing(config('session.cookie'));
    $this->get(route('public.school', $school->slug))->assertOk()
        ->assertSee(route('public.school.tracking.status', $school->slug))
        ->assertDontSee(['private-token', '987654321', 'data-tracking-notice']);
});

test('a catalog with no school pixel never loads a course pixel', function (): void {
    $school = School::factory()->create();
    Course::factory()->for($school)->create(['status' => 'published', 'meta_pixel_id' => '987654321']);

    $this->get(route('public.school', $school->slug))->assertOk()
        ->assertDontSee(['987654321', 'data-school-tracking']);
    $this->getJson(route('public.school.tracking.status', $school->slug))->assertOk()->assertJsonPath('pixelId', null);
    $this->postJson(route('public.school.tracking.preference', $school->slug), ['preference' => 'yes'])->assertNotFound();
});

test('a malformed legacy pixel id is never sent to the browser', function (): void {
    $school = School::factory()->create();
    School::whereKey($school)->update(['meta_pixel_id' => '123456789x']);

    $this->getJson(route('public.school.tracking.status', $school->slug))->assertOk()
        ->assertExactJson(['notice' => false, 'declined' => false, 'pixelId' => null]);
});

test('a school requesting consent shows its message and keeps the pixel hidden', function (): void {
    $school = School::factory()->create([
        'tracking_requires_consent' => true, 'meta_pixel_id' => '123456789',
        'tracking_notice' => '<script>notice()</script>', 'tracking_button' => 'Permitir medição',
    ]);

    $this->get(route('public.school', $school->slug))->assertOk()
        ->assertSeeText(['Recusar', 'Permitir medição'])->assertSee($school->tracking_notice)
        ->assertDontSee($school->tracking_notice, false)->assertDontSee('123456789');
});

test('the school pixel waits for a decision isolated to that school', function (string $choice): void {
    $school = School::factory()->create(['tracking_requires_consent' => true, 'meta_pixel_id' => '123456789']);
    $other = School::factory()->create(['tracking_requires_consent' => true, 'meta_pixel_id' => '987654321']);
    $status = route('public.school.tracking.status', $school->slug);
    $cookie = 'eduflow_tracking_'.$school->id;

    $this->getJson($status)->assertOk()->assertExactJson(['notice' => true, 'declined' => false, 'pixelId' => null]);
    $this->getJson(route('public.school.tracking.challenge', $school->slug))->assertOk()->assertJsonStructure(['csrf']);

    $response = $this->postJson(route('public.school.tracking.preference', $school->slug), ['preference' => $choice])
        ->assertNoContent()->assertCookie($cookie, $choice);
    expect($response->getCookie($cookie)->getPath())->toBe('/'.$school->slug.'/');
    expect($response->getCookie($cookie)->isHttpOnly())->toBeTrue();
    $this->withCredentials()->withCookie($cookie, $choice)->getJson($status)->assertOk()
        ->assertExactJson(['notice' => false, 'declined' => $choice === 'no', 'pixelId' => $choice === 'yes' ? '123456789' : null]);
    $this->getJson(route('public.school.tracking.status', $other->slug))->assertOk()
        ->assertExactJson(['notice' => true, 'declined' => false, 'pixelId' => null]);
})->with(['yes', 'no']);

test('consent on the catalog permits the course to use its own pixel when available', function (): void {
    $school = School::factory()->create(['tracking_requires_consent' => true, 'meta_pixel_id' => '123456789']);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'meta_pixel_id' => '987654321']);
    Plan::factory()->for($course)->active()->create();
    $cookie = 'eduflow_tracking_'.$school->id;

    $saved = $this->postJson(route('public.school.tracking.preference', $school->slug), ['preference' => 'yes'])
        ->assertNoContent()->getCookie($cookie);
    $this->withCookie($cookie, $saved->getValue())->get(route('public.course', [$school->slug, $course->slug, 'planos']))
        ->assertOk()->assertSee('name="meta-pixel-id" content="987654321"', false)
        ->assertDontSee(['123456789', 'data-tracking-notice']);
});

test('an informational notice can be acknowledged but does not count as later consent', function (): void {
    $school = School::factory()->create(['tracking_notice_enabled' => true, 'meta_pixel_id' => '123456789']);
    $status = route('public.school.tracking.status', $school->slug);
    $preference = route('public.school.tracking.preference', $school->slug);
    $cookie = 'eduflow_tracking_'.$school->id;

    $this->getJson($status)->assertOk()->assertExactJson(['notice' => true, 'declined' => false, 'pixelId' => '123456789']);
    $this->postJson($preference, ['preference' => 'yes'])->assertUnprocessable()->assertJsonValidationErrors('preference');
    $this->postJson($preference, ['preference' => 'ack'])->assertNoContent()->assertCookie($cookie, 'ack');
    $this->withCredentials()->withCookie($cookie, 'ack')->getJson($status)->assertJsonPath('notice', false);

    $school->update(['tracking_requires_consent' => true]);
    $this->getJson($status)->assertOk()->assertExactJson(['notice' => true, 'declined' => false, 'pixelId' => null]);
    $this->postJson($preference, ['preference' => 'ack'])->assertUnprocessable()->assertJsonValidationErrors('preference');
});

test('an existing refusal on a course still suppresses the school pixel when consent becomes optional', function (): void {
    $school = School::factory()->create(['tracking_requires_consent' => true, 'meta_pixel_id' => '123456789']);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $cookie = 'eduflow_tracking_'.$school->id;
    $this->postJson(route('public.tracking.preference', [$school->slug, $course->slug]), ['preference' => 'no'])
        ->assertNoContent()->assertCookie($cookie, 'no');

    $school->update(['tracking_requires_consent' => false]);
    $this->withCredentials()->withCookie($cookie, 'no')->getJson(route('public.school.tracking.status', $school->slug))
        ->assertOk()->assertExactJson(['notice' => false, 'declined' => true, 'pixelId' => null]);
});

test('unavailable catalogs return 404 on all school tracking endpoints', function (array $attributes): void {
    $school = School::factory()->create($attributes + ['tracking_requires_consent' => true, 'meta_pixel_id' => '123456789']);

    $this->getJson(route('public.school.tracking.status', $school->slug))->assertNotFound();
    $this->getJson(route('public.school.tracking.challenge', $school->slug))->assertNotFound();
    $this->postJson(route('public.school.tracking.preference', $school->slug), ['preference' => 'yes'])->assertNotFound();
})->with([
    'inactive' => [['status' => 'inactive']],
    'partner missing support' => fn (): array => ['partner_since' => now()],
]);
