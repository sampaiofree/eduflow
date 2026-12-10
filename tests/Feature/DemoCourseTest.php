<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\PilotSchoolSeeder;
use Filament\Actions\EditAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function legacyDemoCourse(): Course
{
    $course = Course::factory()->create(['status' => 'published']);
    (require database_path('migrations/2026_11_28_134340_add_is_demo_to_courses_table.php'))->up();
    DB::table('courses')->where('id', $course->id)->update(['is_demo' => true]);

    return $course;
}

function removeDemoModeMigration(): Migration
{
    return require database_path('migrations/2026_11_28_134342_remove_demo_mode_from_courses.php');
}

function convertedCourseUrl(Course $course, ?string $tab = null, ?int $content = null): string
{
    return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $tab, 'content' => $content]);
}

test('a converted course remains public with its cover and all four sections', function (): void {
    fakeSchoolStorage();
    $course = legacyDemoCourse();
    $assets = 'schools/'.$course->school_id.'/courses/'.$course->id.'/demo/';
    $cover = $assets.'cover.png';
    $certificateImage = $assets.'certificado-auxiliar-administrativo.png';
    foreach ([$cover, $certificateImage] as $asset) {
        schoolMediaDisk($course)->put($asset, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/'.basename($asset))));
    }
    $course->update(['cover_path' => $cover]);
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $video = Content::factory()->for($course)->freeVideo()->create();
    $plan = Plan::factory()->for($course)->active()->create(['checkout_url' => 'https://example.com/eduflow-demo/profissional']);
    $certificate = Certificate::factory()->for($course)->create(['status' => 'published', 'model_image_path' => $certificateImage, 'requirements' => 'Concluir a formação.']);
    $plan->certificates()->attach($certificate->id, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $course->update(['bar_plan_id' => $plan->id, 'recommended_plan_id' => $plan->id]);

    removeDemoModeMigration()->up();

    $coverUrl = route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug, 'kind' => 'cover', 'id' => 0]);
    $this->get(convertedCourseUrl($course))->assertRedirect(convertedCourseUrl($course, 'apostilas'));
    $this->get(convertedCourseUrl($course, 'apostilas'))->assertOk()
        ->assertSee($coverUrl, false)->assertSee($pdf->title)
        ->assertDontSee('Demonstração · dados fictícios e compras simuladas')->assertDontSee('noindex,nofollow');
    $this->get($coverUrl)->assertRedirect();
    $this->get(convertedCourseUrl($course, 'aulas'))->assertOk()->assertSee($video->title);
    $this->get(convertedCourseUrl($course, 'certificados'))->assertOk()->assertSee($certificate->title);
    $this->get(convertedCourseUrl($course, 'planos'))->assertOk()->assertSee($plan->name)->assertSee('Compra indisponível');
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'published', 'cover_path' => $cover, 'bar_plan_id' => $plan->id, 'recommended_plan_id' => $plan->id]);
});

test('the booklet of a converted course still opens in the reader', function (): void {
    fakeSchoolStorage();
    $course = legacyDemoCourse();
    $pdf = Content::factory()->for($course)->freeVisual()->create();

    removeDemoModeMigration()->up();

    $this->get(convertedCourseUrl($course, 'apostilas', $pdf->id))->assertOk()->assertSee('imageReader', false);
    $this->get(visualPageUrl($course, $pdf, $pdf->pages()->sole()))->assertOk()
        ->assertHeader('Content-Type', 'image/webp');
});

test('the editor can enable checkout for one converted plan after migration inactivates unfinished offers', function (): void {
    $course = legacyDemoCourse();
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Básico', 'checkout_url' => 'https://example.com/eduflow-demo/básico']);
    $professional = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'checkout_url' => 'https://example.com/eduflow-demo/profissional']);
    $complete = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'checkout_url' => 'https://example.com/eduflow-demo/completo']);
    $url = convertedCourseUrl($course, 'planos');
    $checkout = 'https://checkout.example.test/profissional';

    removeDemoModeMigration()->up();

    expect($course->plans()->pluck('checkout_url', 'id')->all())->toBe([$basic->id => null, $professional->id => null, $complete->id => null]);
    $course->plans()->update(['status' => 'inactive']);
    $this->get($url)->assertOk()->assertSeeText('Este curso ainda não tem planos disponíveis.')
        ->assertDontSee($basic->name)->assertDontSee($professional->name)->assertDontSee($complete->name);

    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();
    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(EditAction::class, $professional->fresh(), data: ['checkout_url' => $checkout, 'delivery_info' => 'Entrega na plataforma externa.', 'status' => 'active'])
        ->assertHasNoTableActionErrors();

    $this->get($url)->assertOk()->assertDontSeeText('Este curso ainda não tem planos disponíveis.')
        ->assertDontSee($basic->name)->assertDontSee($complete->name)
        ->assertSee('href="'.route('public.checkout', [$course->school->slug, $course->slug, $professional->id]).'"', false)->assertDontSee('Compra indisponível');
});

test('old simulation links return not found for plans from any course', function (): void {
    $course = Course::factory()->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $other = Plan::factory()->active()->create();

    foreach ([$plan, $other] as $offer) {
        $this->get(convertedCourseUrl($course).'/demonstracao/'.$offer->id)->assertNotFound();
    }
});

test('reapplying the standard pilot seeder does not duplicate its records or add checkouts', function (): void {
    $this->seed(PilotSchoolSeeder::class);
    $course = Course::where('slug', 'auxiliar-administrativo')->firstOrFail();

    $this->seed(PilotSchoolSeeder::class);

    expect($course->plans()->count())->toBe(3);
    expect($course->certificates()->count())->toBe(2);
    expect($course->plans()->whereNotNull('checkout_url')->count())->toBe(0);
    expect($course->fresh()->status)->toBe('draft');
});

test('a former demonstration course stays private when migrated in production', function (): void {
    $course = legacyDemoCourse();
    $plan = Plan::factory()->for($course)->active()->create(['checkout_url' => 'https://example.com/eduflow-demo/completo']);
    $this->app->instance('env', 'production');

    removeDemoModeMigration()->up();

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => 'draft']);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'status' => 'active', 'checkout_url' => null]);
    $this->get(convertedCourseUrl($course, 'planos'))->assertNotFound();
});

test('a regular published course stays public when migrated in production', function (): void {
    legacyDemoCourse();
    $course = Course::factory()->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $this->app->instance('env', 'production');

    removeDemoModeMigration()->up();

    expect(Schema::hasColumn('courses', 'is_demo'))->toBeFalse();
    $this->get(convertedCourseUrl($course, 'planos'))->assertOk()->assertSee(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]));
});

test('removing the old mode preserves authored content and real checkouts on a converted course', function (): void {
    $course = legacyDemoCourse();
    $content = Content::factory()->for($course)->freeVideo()->create(['title' => 'Material próprio da escola']);
    $plan = Plan::factory()->for($course)->active()->create();

    removeDemoModeMigration()->up();

    $this->assertDatabaseHas('contents', ['id' => $content->id, 'course_id' => $course->id, 'title' => $content->title, 'video_url' => $content->video_url]);
    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'course_id' => $course->id, 'checkout_url' => $plan->checkout_url]);
});
