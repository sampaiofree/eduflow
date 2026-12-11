<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\Module;
use App\Models\Plan;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Livewire\Livewire;

test('bulk access changes affect only selected content and remove plan links only for free levels', function (string $manager, string $type, string $level): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => $type]);
    $paid = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id]);
    $free = Content::factory()->for($course)->create(['type' => $type, 'access_level' => 'registered']);
    $untouched = Content::factory()->for($course)->create(['type' => $type]);
    $plan = Plan::factory()->for($course)->create();
    $paid->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $action = TestAction::make('changeAccessLevel')->table()->bulk();

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$paid->id, $free->id])->mountAction($action)
        ->assertMountedActionModalSee('aos 2 conteúdos selecionados')
        ->fillForm(['access_level' => $level]);
    $table->assertMountedActionModalSee($level === 'paid' ? 'Os vínculos existentes serão preservados' : 'Os vínculos com planos serão removidos.');
    $table->callMountedAction()->assertHasNoActionErrors()->assertDispatched('deselectAllTableRecords');

    expect($paid->fresh())->access_level->toBe($level)->is_free->toBe($level !== 'paid')->module_id->toBe($module->id)->status->toBe('draft');
    expect($free->fresh())->access_level->toBe($level)->is_free->toBe($level !== 'paid')->status->toBe('draft');
    expect($untouched->fresh()->access_level)->toBe('paid');
    if ($level === 'paid') {
        $this->assertDatabaseHas('content_plan', ['content_id' => $paid->id, 'plan_id' => $plan->id]);
        $table->assertNotified(Notification::make()->title('Nível de acesso atualizado')
            ->body('1 conteúdo(s) alterado(s). Atenção: 1 conteúdo(s) pago(s) estão sem plano vinculado. Use Vincular a planos para liberar o acesso.')->warning()->persistent());
    } else {
        $this->assertDatabaseMissing('content_plan', ['content_id' => $paid->id]);
        $table->assertNotified('Nível de acesso atualizado');
    }
    $this->assertDatabaseMissing('content_plan', ['content_id' => $free->id]);
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video'],
    'apostilas' => [PdfsRelationManager::class, 'pdf'],
])->with(['public', 'registered', 'paid']);

test('published content with valid media can change from paid to free in bulk', function (string $level): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $contents = Content::factory()->for($course)->count(2)->freeVisual()->create();
    foreach ($contents as $content) {
        $content->update(['access_level' => 'paid']);
    }
    $pageIds = $contents->first()->pages()->pluck('id')->all();

    Livewire::test(PdfsRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords($contents->modelKeys())->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => $level])
        ->assertHasNoActionErrors()->assertNotified('Nível de acesso atualizado');

    foreach ($contents as $content) {
        expect($content->fresh())->access_level->toBe($level)->status->toBe('published')->material_format->toBe('images');
    }
    expect($contents->first()->pages()->pluck('id')->all())->toBe($pageIds);
})->with(['public', 'registered']);

test('a published video without media cancels the entire bulk change and restores removed plan links', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $valid = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    $invalid = Content::factory()->for($course)->create(['type' => 'video', 'status' => 'published']);
    $plan = Plan::factory()->for($course)->create();
    $valid->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$valid->id, $invalid->id])->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => 'public'])
        ->assertNotified('Confira os dados antes de continuar');

    expect($valid->fresh()->access_level)->toBe('paid');
    expect($invalid->fresh()->access_level)->toBe('paid');
    $this->assertDatabaseHas('content_plan', ['content_id' => $valid->id, 'plan_id' => $plan->id]);
});

test('a published workbook without pages cannot become free through the bulk action', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['status' => 'published']);

    Livewire::test(PdfsRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => 'registered'])
        ->assertNotified('Confira os dados antes de continuar');

    expect($content->fresh()->access_level)->toBe('paid');
});

test('the bulk access action respects the registration requirement of a published course', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $course->update(['status' => 'published', 'capture_enabled' => true, 'presentation_enabled' => false]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => 'public'])
        ->assertNotified('Confira os dados antes de continuar');

    expect($content->fresh()->access_level)->toBe('registered');
});

test('a published course without a plan cannot turn its free contents into paid contents in bulk', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->freeVideo()->create();
    $course->update(['status' => 'published']);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => 'paid'])
        ->assertNotified('Confira os dados antes de continuar');

    expect($content->fresh()->access_level)->toBe('public');
});

test('bulk access changes require a valid level', function (?string $level): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video']);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])->callAction(TestAction::make('changeAccessLevel')->table()->bulk(), ['access_level' => $level])
        ->assertHasActionErrors(['access_level']);

    expect($content->fresh()->access_level)->toBe('paid');
})->with([null, 'invalid']);

test('a school administrator who loses access cannot change access levels from a mounted bulk action', function (): void {
    [$course] = managedCourse();
    $admin = User::factory()->hasAttached($course->school)->create();
    $this->actingAs($admin);
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video']);
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])->mountAction(TestAction::make('changeAccessLevel')->table()->bulk())->fillForm(['access_level' => 'public']);
    $admin->schools()->detach();

    $table->callMountedAction()->assertForbidden();

    expect($content->fresh()->access_level)->toBe('paid');
});
