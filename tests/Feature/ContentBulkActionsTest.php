<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\Plan;
use App\Services\CourseOrdering;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('selected contents move to the end of a module or to ungrouped content without losing plans', function (string $manager, string $type, bool $ungrouped): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = Module::factory()->for($course)->create(['type' => $type]);
    $destination = $ungrouped ? null : Module::factory()->for($course)->create(['type' => $type]);
    $existing = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $destination?->id, 'sort_order' => 4]);
    $second = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $source->id, 'sort_order' => 2]);
    $first = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $source->id, 'sort_order' => 1]);
    $untouched = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $source->id, 'sort_order' => 3]);
    $plan = Plan::factory()->for($course)->create();
    $first->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$second->id, $first->id, $existing->id])
        ->callAction(TestAction::make('moveToModule')->table()->bulk(), ['module_id' => $destination?->id ?? 'none'])
        ->assertHasNoActionErrors()->assertNotified('Conteúdos movidos')->assertDispatched('deselectAllTableRecords');

    expect($first->fresh())->module_id->toBe($destination?->id)->sort_order->toBe(5);
    expect($second->fresh())->module_id->toBe($destination?->id)->sort_order->toBe(6);
    expect($existing->fresh()->sort_order)->toBe(4);
    expect($untouched->fresh())->module_id->toBe($source->id)->sort_order->toBe(3);
    $this->assertDatabaseHas('content_plan', ['content_id' => $first->id, 'plan_id' => $plan->id]);
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video'],
    'apostilas' => [PdfsRelationManager::class, 'pdf'],
])->with(['module' => false, 'ungrouped' => true]);

test('moving rejects modules from another course school or content type', function (string $invalidDestination): void {
    [$course] = managedCourse();
    $source = Module::factory()->for($course)->create(['type' => 'video']);
    $contents = Content::factory()->for($course)->count(2)->create(['type' => 'video', 'module_id' => $source->id]);
    $destination = match ($invalidDestination) {
        'school' => Module::factory()->create(['type' => 'video']),
        'course' => Module::factory()->for(Course::factory()->create(['school_id' => $course->school_id]))->create(['type' => 'video']),
        'type' => Module::factory()->for($course)->create(['type' => 'pdf']),
    };

    expect(fn () => app(CourseOrdering::class)->moveToModule($course, $contents->modelKeys(), 'video', $destination->id))
        ->toThrow(ValidationException::class, 'Selecione um módulo deste curso e tipo de conteúdo.');

    foreach ($contents as $content) {
        expect($content->fresh()->module_id)->toBe($source->id);
    }
})->with(['school', 'course', 'type']);

test('moving rejects foreign contents and mixed content types before moving any record', function (string $invalidContent): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $valid = Content::factory()->for($course)->create(['type' => 'video']);
    $invalid = match ($invalidContent) {
        'course' => Content::factory()->for(Course::factory()->create(['school_id' => $course->school_id]))->create(['type' => 'video']),
        'type' => Content::factory()->for($course)->create(['type' => 'pdf']),
    };

    expect(fn () => app(CourseOrdering::class)->moveToModule($course, [$valid->id, $invalid->id], 'video', $module->id))
        ->toThrow(ValidationException::class, 'Selecione somente conteúdos deste curso e tipo.');

    expect($valid->fresh()->module_id)->toBeNull();
    expect($invalid->fresh()->module_id)->toBeNull();
})->with(['course', 'type']);

test('bulk deletion requires confirmation and deletes only the selected contents and their plan links', function (string $manager, string $type): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => $type]);
    $grouped = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id]);
    $ungrouped = Content::factory()->for($course)->create(['type' => $type]);
    $retained = Content::factory()->for($course)->create(['type' => $type]);
    $plan = Plan::factory()->for($course)->create();
    $grouped->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $action = TestAction::make('delete')->table()->bulk();

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$grouped->id, $ungrouped->id])->mountAction($action)->assertActionMounted($action)
        ->assertMountedActionModalSee(['excluir 2 conteúdo(s)', 'Esta ação não pode ser desfeita.']);
    $this->assertModelExists($grouped);
    $this->assertModelExists($ungrouped);

    $table->callMountedAction()->assertHasNoActionErrors()->assertNotified('Conteúdos excluídos')->assertDispatched('deselectAllTableRecords');

    $this->assertModelMissing($grouped);
    $this->assertModelMissing($ungrouped);
    $this->assertModelExists($retained);
    $this->assertModelExists($module);
    $this->assertModelExists($plan);
    $this->assertDatabaseMissing('content_plan', ['content_id' => $grouped->id]);
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video'],
    'apostilas' => [PdfsRelationManager::class, 'pdf'],
]);

test('bulk deletion rolls back previous deletions when the course would lose required registration content', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $draft = Content::factory()->for($course)->create(['type' => 'video']);
    $registered = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();
    $draft->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $course->update(['status' => 'published', 'capture_enabled' => true, 'presentation_enabled' => false]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$draft->id, $registered->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Confira os dados antes de continuar');

    $this->assertModelExists($draft);
    $this->assertModelExists($registered);
    $this->assertDatabaseHas('content_plan', ['content_id' => $draft->id, 'plan_id' => $plan->id]);
});

test('publication bulk actions remain available in the shared menu', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $contents = Content::factory()->for($course)->count(2)->create(['type' => 'video']);
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class]);

    $table->selectTableRecords($contents->modelKeys())->callAction(TestAction::make('publish')->table()->bulk())->assertHasNoActionErrors();
    foreach ($contents as $content) {
        expect($content->fresh()->status)->toBe('published');
    }

    $table->selectTableRecords($contents->modelKeys())->callAction(TestAction::make('unpublish')->table()->bulk())->assertHasNoActionErrors();
    foreach ($contents as $content) {
        expect($content->fresh()->status)->toBe('draft');
    }
});
