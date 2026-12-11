<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseRecordWriter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('deleting all modules in the organizer preserves content plans and order and affects only the current tab and course', function (string $manager, string $type, string $otherType): void {
    [$course] = managedCourse();
    setAdminPanel();
    $last = Module::factory()->for($course)->create(['type' => $type, 'sort_order' => 2]);
    $first = Module::factory()->for($course)->create(['type' => $type, 'sort_order' => 1]);
    $empty = Module::factory()->for($course)->create(['type' => $type, 'sort_order' => 3]);
    $otherTab = Module::factory()->for($course)->create(['type' => $otherType]);
    $otherCourse = Course::factory()->create(['school_id' => $course->school_id]);
    $outside = Module::factory()->for($otherCourse)->create(['type' => $type]);
    $otherSchool = Module::factory()->create(['type' => $type]);
    $ungrouped = Content::factory()->for($course)->create(['type' => $type, 'sort_order' => 4]);
    $lastContent = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $last->id]);
    $firstContent = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $first->id]);
    $otherContent = Content::factory()->for($course)->create(['type' => $otherType, 'module_id' => $otherTab->id]);
    $plan = Plan::factory()->for($course)->create();
    $firstContent->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $action = [TestAction::make('modules')->table(), 'deleteAllModules'];

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->filterTable('module_group', (string) $first->id)
        ->selectTableRecords([$firstContent->id])
        ->mountAction($action)
        ->assertMountedActionModalSee('Os conteúdos serão preservados em Sem módulo, mantendo os planos vinculados.');
    $this->assertModelExists($first);
    $this->assertModelExists($last);

    $table->callMountedAction()->assertHasNoActionErrors()->assertNotified('Módulos excluídos')->assertActionNotMounted()
        ->assertCanSeeTableRecords([$ungrouped, $firstContent, $lastContent], inOrder: true)->assertSee('Sem módulo')
        ->assertDispatched('deselectAllTableRecords');

    $this->assertModelMissing($first);
    $this->assertModelMissing($last);
    $this->assertModelMissing($empty);
    $this->assertModelExists($otherTab);
    $this->assertModelExists($outside);
    $this->assertModelExists($otherSchool);
    expect($firstContent->fresh())->module_id->toBeNull()->sort_order->toBe(5);
    expect($lastContent->fresh())->module_id->toBeNull()->sort_order->toBe(6);
    expect($ungrouped->fresh()->sort_order)->toBe(4);
    expect($otherContent->fresh()->module_id)->toBe($otherTab->id);
    $this->assertDatabaseHas('content_plan', ['content_id' => $firstContent->id, 'plan_id' => $plan->id]);
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video', 'pdf'],
    'apostilas' => [PdfsRelationManager::class, 'pdf', 'video'],
]);

test('canceling the confirmation preserves every module and content', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $content = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountAction([TestAction::make('modules')->table(), 'deleteAllModules'])->unmountAction(false);

    $this->assertModelExists($module);
    expect($content->fresh()->module_id)->toBe($module->id);
});

test('a school administrator who loses access cannot delete the modules from an open confirmation', function (): void {
    $course = Course::factory()->create();
    $admin = User::factory()->hasAttached($course->school)->create();
    $this->actingAs($admin);
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountAction([TestAction::make('modules')->table(), 'deleteAllModules']);
    $admin->schools()->detach();

    $table->callMountedAction()->assertForbidden();

    $this->assertModelExists($module);
});

test('a failure on a later module rolls back all removed modules and moved content', function (): void {
    [$course] = managedCourse();
    $modules = Module::factory()->for($course)->count(2)->create(['type' => 'video']);
    $first = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $modules->first()->id]);
    $invalid = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $modules->last()->id]);
    DB::table('contents')->where('id', $invalid->id)->update(['title' => '']);

    expect(fn () => app(CourseRecordWriter::class)->deleteModules($course, 'video'))->toThrow(ValidationException::class);

    foreach ($modules as $module) {
        $this->assertModelExists($module);
    }
    expect($first->fresh()->module_id)->toBe($modules->first()->id);
    expect($invalid->fresh()->module_id)->toBe($modules->last()->id);
});

test('the delete all button is disabled when the tab has no saved modules', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertActionDisabled([TestAction::make('modules')->table(), 'deleteAllModules']);
});
