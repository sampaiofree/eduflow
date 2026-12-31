<?php

use App\Models\Content;
use App\Models\Plan;

test('upsell exposes published comparison data for both plans', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $target = Plan::factory()->for($course)->active()->create(['benefits' => ['Material adicional']]);
    $source = Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'upsell_enabled' => true, 'upsell_plan_id' => $target->id, 'benefits' => ['Acesso básico']]);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $paid = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $pdf = Content::factory()->for($course)->freeVisual()->create(['access_level' => 'paid']);
    $draft = Content::factory()->for($course)->create(['type' => 'video', 'access_level' => 'paid']);
    foreach ([$paid, $pdf, $draft] as $content) {
        $target->contents()->attach($content, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    }
    Content::factory()->freeVideo()->create();
    $target->update(['certificate_hours' => 80]);

    $this->getJson(route('public.upsell', ['school' => $course->school->slug, 'course' => $course->slug, 'plan' => $source->id]))
        ->assertOk()
        ->assertJsonPath('offer.source_comparison', ['totals' => ['video' => 2, 'pdf' => 0], 'benefits' => ['Acesso básico'], 'certificate_hours' => null])
        ->assertJsonPath('offer.target_comparison', ['totals' => ['video' => 3, 'pdf' => 1], 'benefits' => ['Material adicional'], 'certificate_hours' => 80])
        ->assertJsonMissingPath('offer.source_checkout')
        ->assertJsonMissingPath('offer.target_checkout');
});
