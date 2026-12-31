<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('courses default to vertical plans and reject invalid layouts', function (): void {
    $course = Course::factory()->create();
    expect($course->fresh()->plans_layout)->toBe('vertical');

    expect(fn () => $course->update(['plans_layout' => 'invalid']))->toThrow(ValidationException::class);
    expect($course->fresh()->plans_layout)->toBe('vertical');
});

test('the plans editor saves the layout for public and preview cards and duplicates it', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $first = Plan::factory()->for($course)->active()->create(['sort_order' => 1]);
    $second = Plan::factory()->for($course)->active()->create(['sort_order' => 2]);
    $inactive = Plan::factory()->for($course)->create(['status' => 'inactive']);
    $course->update(['recommended_plan_id' => $second->id]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $public = route('public.course', [$course->school->slug, $course->slug, 'planos']);

    $this->get($public)->assertOk()->assertDontSee('x-data="plansCarousel"', false);
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('editPlansLayout', data: ['plans_layout' => 'carousel'])
        ->assertHasNoTableActionErrors();

    expect($course->fresh()->plans_layout)->toBe('carousel');
    foreach ([$public, route('preview.course', ['course' => $course, 'tab' => 'planos', 'planos' => 'compactos'])] as $url) {
        $this->get($url)->assertOk()->assertSee('x-data="plansCarousel"', false)
            ->assertSee('Deslize para conhecer todos os planos')
            ->assertSeeInOrder(['id="plano-'.$first->id.'"', 'id="plano-'.$second->id.'"'], false)
            ->assertDontSee('id="plano-'.$inactive->id.'"', false)
            ->assertSee('recommended-plan', false);
    }
    $copy = app(CourseDuplication::class)->duplicate($course);
    expect($copy->fresh()->plans_layout)->toBe('carousel');

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course->fresh(), 'pageClass' => EditCourse::class])
        ->callTableAction('editPlansLayout', data: ['plans_layout' => 'vertical'])
        ->assertHasNoTableActionErrors();
    $this->get($public)->assertOk()->assertDontSee('x-data="plansCarousel"', false);
});

test('the plans layout editor rejects unsupported values', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('editPlansLayout', data: ['plans_layout' => 'random'])
        ->assertHasTableActionErrors(['plans_layout']);

    expect($course->fresh()->plans_layout)->toBe('vertical');
});

test('a mounted layout editor cannot update a course after school access is revoked', function (): void {
    [$course] = managedCourse();
    $admin = User::factory()->create();
    $admin->schools()->attach([$course->school_id, School::factory()->create()->id]);
    $this->actingAs($admin);
    setAdminPanel();
    $editor = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('editPlansLayout')->setTableActionData(['plans_layout' => 'carousel']);
    $admin->schools()->detach($course->school);

    $editor->callMountedTableAction();

    expect($course->fresh()->plans_layout)->toBe('vertical');
});

test('an unrecognized stored layout falls back to the vertical public list', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    Course::whereKey($course->id)->update(['plans_layout' => 'legacy']);

    $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))
        ->assertOk()->assertDontSee('x-data="plansCarousel"', false);
});

test('certificate navigation highlights only the selected plan and the recommended plan in either layout', function (string $layout): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plans = Plan::factory()->for($course)->active()->count(3)->sequence(
        ['sort_order' => 1], ['sort_order' => 2], ['sort_order' => 3],
    )->create();
    $plans[1]->update(['certificate_hours' => 40]);
    $plans[2]->update(['certificate_hours' => 40]);
    $course->update(['plans_layout' => $layout, 'recommended_plan_id' => $plans[2]->id]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [
        'school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos', 'certificado' => $plans[2]->id,
    ]))->assertOk()->assertSeeInOrder($plans->map(fn (Plan $plan): string => 'id="plano-'.$plan->id.'"')->all(), false);

    expect(substr_count($response->getContent(), ' data-matching-plan'))->toBe(1);
    $response->assertSee('recommended-plan matching-plan', false)
        ->assertSee(route('public.checkout', [$course->school->slug, $course->slug, $plans[1]->id]), false)
        ->assertDontSee('class="commercial-bar', false);
})->with(['vertical', 'carousel']);
