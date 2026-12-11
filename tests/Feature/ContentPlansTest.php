<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseAccess;
use App\Services\CourseRecordWriter;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('bulk linking preserves existing plans and skips free content in both tabs', function (string $manager, string $type): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => $type]);
    $contents = Content::factory()->for($course)->count(2)->create(['type' => $type, 'module_id' => $module->id]);
    $public = Content::factory()->for($course)->create(['type' => $type, 'access_level' => 'public']);
    $registered = Content::factory()->for($course)->create(['type' => $type, 'access_level' => 'registered']);
    $existing = Plan::factory()->for($course)->create(['name' => 'Básico']);
    $added = Plan::factory()->for($course)->create(['name' => 'Completo']);
    $contents->first()->plans()->attach($existing, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $selectedIds = [...$contents->modelKeys(), $public->id, $registered->id];
    $action = TestAction::make('attachPlans')->table()->bulk();

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords($selectedIds)
        ->mountAction($action)
        ->assertMountedActionModalSee('4 conteúdo(s) selecionado(s): 2 pago(s) serão considerados; 2 gratuito(s) permanecerão sem alteração.');
    $table->fillForm(['plan_ids' => [$added->id]])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Vinculação concluída');

    $this->assertDatabaseHas('content_plan', ['content_id' => $contents->first()->id, 'plan_id' => $existing->id]);
    foreach ($contents as $content) {
        $this->assertDatabaseHas('content_plan', ['content_id' => $content->id, 'plan_id' => $added->id, 'school_id' => $course->school_id, 'course_id' => $course->id]);
    }
    $this->assertDatabaseMissing('content_plan', ['content_id' => $public->id]);
    $this->assertDatabaseMissing('content_plan', ['content_id' => $registered->id]);
    expect($public->fresh()->access_level)->toBe('public');
    expect($registered->fresh()->access_level)->toBe('registered');
    $table->assertSee('Básico')->assertSee('Completo')->assertDispatched('deselectAllTableRecords');

    $later = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id]);
    $this->assertDatabaseMissing('content_plan', ['content_id' => $later->id]);
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video'],
    'apostilas' => [PdfsRelationManager::class, 'pdf'],
]);

test('unlinking removes only chosen plans and warns when paid content has no plans left', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $contents = Content::factory()->for($course)->count(2)->create(['type' => 'video']);
    $removed = Plan::factory()->for($course)->create();
    $retained = Plan::factory()->for($course)->create();
    foreach ($contents as $content) {
        $content->plans()->attach($removed, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    }
    $contents->first()->plans()->attach($retained, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $action = TestAction::make('detachPlans')->table()->bulk();

    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords($contents->modelKeys())
        ->mountAction($action)
        ->assertMountedActionModalSee('Isso pode retirar o acesso de alunos já matriculados.');
    $table->fillForm(['plan_ids' => [$removed->id]])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(Notification::make()->title('Desvinculação concluída')->body('2 conteúdo(s) alterado(s). 0 gratuito(s) ignorado(s). Atenção: 1 conteúdo(s) pago(s) ficaram sem plano vinculado.')->warning()->persistent());

    $this->assertDatabaseMissing('content_plan', ['plan_id' => $removed->id]);
    $this->assertDatabaseHas('content_plan', ['content_id' => $contents->first()->id, 'plan_id' => $retained->id]);
});

test('repeating a bulk link does not duplicate links or report unchanged content as updated', function (): void {
    [$course] = managedCourse();
    $content = Content::factory()->for($course)->create();
    $plan = Plan::factory()->for($course)->create();
    $writer = app(CourseRecordWriter::class);
    $writer->updateContentPlans($course, [$content->id], [$plan->id]);

    $result = $writer->updateContentPlans($course, [$content->id, (string) $content->id], [$plan->id, (string) $plan->id]);

    expect($result)->toBe(['updated' => 0, 'skipped' => 0, 'without_plans' => 0]);
    $this->assertDatabaseCount('content_plan', 1);
});

test('bulk operations reject foreign contents and plans before changing any link', function (bool $otherSchool, string $foreignRecord, bool $detach): void {
    [$course] = managedCourse();
    $outside = $otherSchool ? Course::factory()->create() : Course::factory()->create(['school_id' => $course->school_id]);
    $content = Content::factory()->for($course)->create();
    $plan = Plan::factory()->for($course)->create();
    $content->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $contentIds = [$content->id];
    $planIds = [$plan->id];
    if ($foreignRecord === 'content') {
        $contentIds[] = Content::factory()->for($outside)->create()->id;
    } else {
        $planIds[] = Plan::factory()->for($outside)->create()->id;
    }

    expect(fn () => app(CourseRecordWriter::class)->updateContentPlans($course, $contentIds, $planIds, $detach))
        ->toThrow(ValidationException::class, $foreignRecord === 'content' ? 'Selecione somente conteúdos deste curso.' : 'Selecione somente planos deste curso.');

    $this->assertDatabaseCount('content_plan', 1);
    $this->assertDatabaseHas('content_plan', ['content_id' => $content->id, 'plan_id' => $plan->id]);
})->with([
    'content from same school' => [false, 'content'],
    'content from another school' => [true, 'content'],
    'plan from same school' => [false, 'plan'],
    'plan from another school' => [true, 'plan'],
])->with(['link' => false, 'unlink' => true]);

test('bulk linking requires at least one plan in the form', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video']);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])
        ->callAction(TestAction::make('attachPlans')->table()->bulk(), ['plan_ids' => []])
        ->assertHasActionErrors(['plan_ids' => 'required']);

    $this->assertDatabaseCount('content_plan', 0);
});

test('a school administrator who loses access cannot execute a mounted bulk action', function (string $actionName): void {
    $course = Course::factory()->create();
    $admin = User::factory()->hasAttached($course->school)->create();
    $this->actingAs($admin);
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video']);
    $plan = Plan::factory()->for($course)->create();
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])
        ->mountAction(TestAction::make($actionName)->table()->bulk());
    if (in_array($actionName, ['attachPlans', 'detachPlans'], true)) {
        $table->fillForm(['plan_ids' => [$plan->id]]);
    }
    $admin->schools()->detach();
    $admin->unsetRelation('schools');

    $table->callMountedAction()->assertForbidden();

    $this->assertDatabaseCount('content_plan', 0);
    $this->assertModelExists($content);
})->with(['attachPlans', 'detachPlans', 'moveToModule', 'delete']);

test('a failed publication check rolls back every bulk link', function (): void {
    [$course] = managedCourse();
    $contents = Content::factory()->for($course)->count(2)->create();
    $plan = Plan::factory()->for($course)->create();
    $course->update(['status' => 'published']);

    expect(fn () => app(CourseRecordWriter::class)->updateContentPlans($course, $contents->modelKeys(), [$plan->id]))
        ->toThrow(ValidationException::class, 'Cadastre ao menos um conteúdo publicado ou plano ativo.');

    $this->assertDatabaseCount('content_plan', 0);
});

test('a failure on a later content rolls back earlier plan changes', function (): void {
    [$course] = managedCourse();
    $contents = Content::factory()->for($course)->count(2)->create();
    $plan = Plan::factory()->for($course)->create();
    DB::table('contents')->where('id', $contents->last()->id)->update(['title' => '']);

    expect(fn () => app(CourseRecordWriter::class)->updateContentPlans($course, $contents->modelKeys(), [$plan->id]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('content_plan', 0);
});

test('module grouping respects module order and keeps identical names and ungrouped content separate', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $last = Module::factory()->for($course)->create(['type' => 'video', 'title' => 'Introdução', 'sort_order' => 2]);
    $first = Module::factory()->for($course)->create(['type' => 'video', 'title' => 'Introdução', 'sort_order' => 1]);
    $lastContent = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $last->id]);
    $secondContent = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $first->id, 'sort_order' => 2]);
    $firstContent = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $first->id, 'sort_order' => 1]);
    $ungrouped = Content::factory()->for($course)->create(['type' => 'video']);
    $pdf = Content::factory()->for($course)->create();

    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertCanSeeTableRecords([$firstContent, $secondContent, $lastContent, $ungrouped], inOrder: true)
        ->assertCanNotSeeTableRecords([$pdf])
        ->assertSee('01 · Introdução')->assertSee('02 · Introdução')->assertSee('Sem módulo')->assertSee('2 aulas');

    $instance = $table->instance();
    expect($instance->getGroupedSelectableTableRecordKeys((string) $first->id))->toEqualCanonicalizing([(string) $firstContent->id, (string) $secondContent->id]);
    expect($instance->getGroupedSelectableTableRecordKeys((string) $last->id))->toBe([(string) $lastContent->id]);
    expect($instance->getGroupedSelectableTableRecordKeys(null))->toBe([(string) $ungrouped->id]);

    $table->callTableAction('modules', data: ['modules' => [['id' => $last->id, 'title' => 'Revisado'], ['id' => $first->id, 'title' => 'Introdução']]])
        ->assertHasNoTableActionErrors()->assertSee('01 · Revisado')->assertSee('02 · Introdução');
});

test('module numbering skips empty modules and order gaps and stays stable when filtered', function (string $manager, string $type): void {
    [$course] = managedCourse();
    setAdminPanel();
    Module::factory()->for($course)->create(['type' => $type, 'sort_order' => 1]);
    $first = Module::factory()->for($course)->create(['type' => $type, 'title' => 'Fundamentos', 'sort_order' => 11]);
    $second = Module::factory()->for($course)->create(['type' => $type, 'title' => 'Rotinas', 'sort_order' => 18]);
    $firstContent = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $first->id]);
    Content::factory()->for($course)->create(['type' => $type, 'module_id' => $second->id]);

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertSee('01 · Fundamentos')->assertSee('02 · Rotinas')
        ->filterTable('module_group', (string) $second->id)
        ->assertSee('02 · Rotinas')->assertDontSee('01 · Fundamentos');

    $table->removeTableFilter('module_group')
        ->callTableAction('delete', $firstContent)
        ->assertHasNoTableActionErrors()->assertSee('01 · Rotinas')->assertDontSee('02 · Rotinas');
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video'],
    'apostilas' => [PdfsRelationManager::class, 'pdf'],
]);

test('group selection uses search results and changing search or filters clears the selection', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $match = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id, 'title' => 'Comunicação']);
    $hidden = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id, 'title' => 'Finanças']);
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$match->id, $hidden->id])
        ->searchTable('Comunicação')
        ->assertDispatched('deselectAllTableRecords')
        ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$hidden])->assertSee('1 aula');

    expect($table->instance()->getGroupedSelectableTableRecordKeys((string) $module->id))->toBe([(string) $match->id]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$match->id])->filterTable('module_group', 'none')
        ->assertDispatched('deselectAllTableRecords')->assertCanNotSeeTableRecords([$match, $hidden]);
});

test('moving a content to another module preserves its plans', function (): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $content = Content::factory()->for($course)->create(['type' => 'video']);
    $plan = Plan::factory()->for($course)->create();
    $content->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    app(CourseRecordWriter::class)->save($course, Content::class, ['module_id' => $module->id], $content);

    $this->assertDatabaseHas('content_plan', ['content_id' => $content->id, 'plan_id' => $plan->id]);
    expect($content->fresh()->module_id)->toBe($module->id);
});

test('bulk plan changes update access for existing enrollments while other acquired plans still grant access', function (): void {
    [$course] = managedCourse();
    $enrollment = Enrollment::factory()->for($course)->create();
    $otherPlan = Plan::factory()->for($course)->create();
    Enrollment::factory()->for($course)->create(['lead_id' => $enrollment->lead_id, 'plan_id' => $otherPlan->id]);
    $contents = Content::factory()->for($course)->count(2)->create();
    $writer = app(CourseRecordWriter::class);
    $writer->updateContentPlans($course, $contents->modelKeys(), [$enrollment->plan_id]);
    $writer->updateContentPlans($course, [$contents->first()->id], [$otherPlan->id]);
    $access = app(CourseAccess::class);
    $plans = $access->memberPlans($enrollment->lead, $course);
    expect($access->memberContentIds($course, $plans))->toEqualCanonicalizing($contents->modelKeys());

    $writer->updateContentPlans($course, $contents->modelKeys(), [$enrollment->plan_id], detach: true);

    expect($access->memberContentIds($course, $plans))->toBe([$contents->first()->id]);
    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'status' => 'active']);
});
