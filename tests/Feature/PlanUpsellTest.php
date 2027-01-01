<?php

use App\Models\Plan;
use App\Services\PlanUpsell;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

test('only plans offering an upgrade intercept the checkout link', function (): void {
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $target = Plan::factory()->for($course)->active()->create();
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'upsell_enabled' => true, 'upsell_plan_id' => $target->id]);
    $parameters = [$course->school->slug, $course->slug];
    $plans = route('public.course', [...$parameters, 'planos']);

    $this->get($plans)->assertOk()
        ->assertSee('data-upsell-url="'.route('public.upsell', [...$parameters, $source->id]).'"', false)
        ->assertDontSee(route('public.upsell', [...$parameters, $target->id]))
        ->assertSee('href="'.route('public.checkout', [...$parameters, $target->id]).'"', false)
        ->assertSee('data-event="checkout_click" data-subject="'.$target->id.'"', false);

    $target->delete();
    $this->get($plans)->assertOk()->assertDontSee('data-upsell-url')
        ->assertSee('href="'.route('public.checkout', [...$parameters, $source->id]).'"', false);
});

test('upsell uses current destination data and skips an unavailable target', function (): void {
    [$course] = managedCourse();
    $target = Plan::factory()->for($course)->active()->create(['price_cents' => 4990, 'benefits' => ['Benefício atual']]);
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'upsell_enabled' => true, 'upsell_plan_id' => $target->id]);
    $service = app(PlanUpsell::class);
    expect($service->offer($source)['difference'])->toBe(4000);
    $target->update(['benefits' => ['Benefício atualizado']]);
    expect($service->offer($source)['benefits'])->toBe(['Benefício atualizado']);
    $target->update(['status' => 'inactive']);
    expect($service->offer($source))->toBeNull();
});

test('upsell cannot target another course', function (): void {
    $source = Plan::factory()->active()->create(['price_cents' => 990]);
    $target = Plan::factory()->active()->create();
    expect(fn () => $source->update(['upsell_enabled' => true, 'upsell_plan_id' => $target->id]))->toThrow(ValidationException::class);
});

test('confirmation rejects an offer changed since presentation', function (): void {
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $target = Plan::factory()->for($course)->active()->create();
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'upsell_enabled' => true, 'upsell_plan_id' => $target->id]);
    $url = route('public.upsell', ['school' => $course->school->slug, 'course' => $course->slug, 'plan' => $source->id]);
    $token = $this->getJson($url)->assertOk()->json('token');
    $this->postJson($url, ['token' => $token, 'choice' => 'accept'])->assertOk()->assertJsonPath('plan_id', $target->id);
    $this->postJson($url, ['token' => $token, 'choice' => 'decline'])->assertOk()->assertJsonPath('plan_id', $source->id);
    $target->update(['price_cents' => 5900]);
    $this->postJson($url, ['token' => $token, 'choice' => 'accept'])->assertConflict();
});

test('tracking deduplicates upsell events and preserves the presented prices', function (): void {
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $target = Plan::factory()->for($course)->active()->create();
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'upsell_enabled' => true, 'upsell_plan_id' => $target->id]);
    $parameters = ['school' => $course->school->slug, 'course' => $course->slug];
    $token = $this->getJson(route('public.upsell', $parameters + ['plan' => $source->id]))->json('token');
    $event = ['event_id' => (string) Str::uuid(), 'session' => (string) Str::uuid(), 'attempt_id' => (string) Str::uuid(), 'event_type' => 'upsell_view', 'subject' => $source->id, 'offer_token' => $token];
    $url = route('public.tracking.store', $parameters);
    $this->postJson($url, $event)->assertNoContent();
    $this->postJson($url, $event)->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 1);
    $metadata = json_decode(DB::table('analytics_events')->value('metadata'), true);
    expect($metadata['source_price'])->toBe(990)->and($metadata['target_price'])->toBe(4990);
    $this->postJson($url, array_replace($event, ['offer_token' => 'forged']))->assertUnprocessable();
});

test('an existing plan defaults to no upsell and target deletion preserves its checkout', function (): void {
    [$course] = managedCourse();
    $target = Plan::factory()->for($course)->active()->create();
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990]);
    expect(app(PlanUpsell::class)->offer($source))->toBeNull();
    $source->update(['upsell_enabled' => true, 'upsell_plan_id' => $target->id]);
    $target->delete();
    expect($source->fresh()->upsell_plan_id)->toBeNull();
    expect(app(PlanUpsell::class)->offer($source->fresh()))->toBeNull();
    expect($source->fresh()->checkout_url)->toBe('https://checkout.example.test/offer?fixed=one#payment');
});
