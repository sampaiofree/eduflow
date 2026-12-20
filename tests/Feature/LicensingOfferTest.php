<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\LicensingOfferWriter;
use Illuminate\Validation\ValidationException;

test('a producer can publish a free package and control current and future items', function (): void {
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $school = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $course = Course::factory()->for($school)->create();
    $first = Content::factory()->for($course)->freeVideo()->create(['status' => 'published']);
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($course, ['headline' => 'Venda com sua marca', 'selection_mode' => 'all']);
    $package = $writer->savePackage($offer, ['label' => '5 gratuitos', 'quantity' => 5, 'is_free' => true, 'price_cents' => 0, 'enabled' => true]);
    $writer->publish($offer, true);
    $this->get(route('licensing.show', $offer->public_key))->assertOk()->assertSee('5 créditos');
    $second = Content::factory()->for($course)->freeVideo()->create(['status' => 'published']);
    expect($writer->items($offer)->pluck('content_id')->all())->toBe([$first->id, $second->id]);
    $offer = $writer->save($course, ['headline' => 'Venda', 'selection_mode' => 'selected', 'content_ids' => [$first->id]]);
    Content::factory()->for($course)->freeVideo()->create(['status' => 'published']);
    expect($writer->items($offer)->pluck('content_id')->all())->toBe([$first->id]);
    expect(fn () => $writer->savePackage($offer, ['label' => 'Outro', 'quantity' => 5, 'is_free' => true, 'price_cents' => 0, 'enabled' => true]))->toThrow(ValidationException::class);
    expect($offer->packages()->count())->toBe(1);
    $writer->publish($offer, false);
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();
});
