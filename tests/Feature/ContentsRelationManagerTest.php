<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PdfsRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Module;
use App\Models\Plan;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** @return array<int, string> */
function contentsTableRowCells(string $html, string $attribute, string $value): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
    $cells = (new DOMXPath($document))->query('//tr[@*[name()="'.$attribute.'"]="'.$value.'"]/td');

    return array_map(fn (DOMNode $cell): string => trim(preg_replace('/\s+/u', ' ', $cell->textContent)), iterator_to_array($cells));
}

test('module columns summarize filtered content while lesson rows show their own saved plans', function (string $manager, string $type, string $units): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => $type, 'title' => 'Fundamentos']);
    $first = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id, 'title' => 'Primeiro conteúdo', 'status' => 'published']);
    $second = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id, 'title' => 'Segundo conteúdo']);
    $free = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id, 'access_level' => 'public']);
    $common = Plan::factory()->for($course)->create(['name' => 'Completo']);
    $partial = Plan::factory()->for($course)->create(['name' => 'Básico']);
    $first->plans()->attach([$common->id, $partial->id], ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $second->plans()->attach($common, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->assertOk();

    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $module->id);
    expect($summary)->toHaveCount(7);
    expect($summary[2])->toBe('Variados');
    expect($summary[3])->toBe('Variados');
    expect($summary[4])->toContain('Completo · 2/2 '.$units.' pagas', 'Básico · 1/2 '.$units.' pagas');
    expect($summary[5])->toBe('0/2 configurados');
    $lesson = contentsTableRowCells($table->html(), 'wire:key', $table->instance()->getId().'.table.records.'.$second->id);
    expect($lesson[4])->toContain('Completo')->not->toContain('Básico');
    $freeLesson = contentsTableRowCells($table->html(), 'wire:key', $table->instance()->getId().'.table.records.'.$free->id);
    expect($freeLesson[4])->toBe('Não se aplica');
    $table->assertSeeHtml('<thead>')->assertSee('Planos vinculados');

    $table->searchTable('Segundo conteúdo')->assertOk();

    $filtered = contentsTableRowCells($table->html(), 'data-module-summary', (string) $module->id);
    expect($filtered[2])->toBe('Pago');
    expect($filtered[3])->toBe('Rascunho');
    expect($filtered[4])->toContain('Completo · 1/1')->not->toContain('Básico');
})->with([
    'videoaulas' => [VideosRelationManager::class, 'video', 'aulas'],
    'apostilas' => [PdfsRelationManager::class, 'pdf', 'apostilas'],
]);

test('linking and unlinking refresh both the lesson column and module summary immediately and after reload', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $content = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id]);
    $plan = Plan::factory()->for($course)->create(['name' => 'Completo']);
    $parameters = ['ownerRecord' => $course, 'pageClass' => EditCourse::class];
    $table = Livewire::test(VideosRelationManager::class, $parameters);

    $table->selectTableRecords([$content->id])
        ->callAction(TestAction::make('attachPlans')->table()->bulk(), ['plan_ids' => [$plan->id]])
        ->assertHasNoActionErrors()->assertNotified('Vinculação concluída');

    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $module->id);
    expect($summary[4])->toBe('Completo · 1/1 aula paga');
    $lesson = contentsTableRowCells($table->html(), 'wire:key', $table->instance()->getId().'.table.records.'.$content->id);
    expect($lesson[4])->toBe('Completo');
    $this->assertDatabaseHas('content_plan', ['content_id' => $content->id, 'plan_id' => $plan->id]);

    $reloaded = Livewire::test(VideosRelationManager::class, $parameters)->assertSee('Completo · 1/1 aula paga');
    $reloaded->selectTableRecords([$content->id])
        ->callAction(TestAction::make('detachPlans')->table()->bulk(), ['plan_ids' => [$plan->id]])
        ->assertHasNoActionErrors()->assertNotified('Desvinculação concluída');

    $summary = contentsTableRowCells($reloaded->html(), 'data-module-summary', (string) $module->id);
    expect($summary[4])->toBe('Sem plano vinculado');
    $lesson = contentsTableRowCells($reloaded->html(), 'wire:key', $reloaded->instance()->getId().'.table.records.'.$content->id);
    expect($lesson[4])->toBe('Sem plano vinculado');
    $this->assertDatabaseMissing('content_plan', ['content_id' => $content->id, 'plan_id' => $plan->id]);
});

test('module delivery counts paid videos with both plans and media', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $configured = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id, 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id]);
    $plan = Plan::factory()->for($course)->create();
    $configured->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->assertOk();

    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $module->id);
    expect($summary[5])->toBe('1/2 configurados');
});

test('module delivery counts paid visual materials with both plans and pages', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'pdf']);
    $configured = Content::factory()->for($course)->create(['type' => 'pdf', 'module_id' => $module->id, 'material_format' => 'images']);
    ContentPage::factory()->for($configured, 'content')->create();
    Content::factory()->for($course)->create(['type' => 'pdf', 'module_id' => $module->id]);
    $plan = Plan::factory()->for($course)->create();
    $configured->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    $table = Livewire::test(PdfsRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])->assertOk();

    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $module->id);
    expect($summary[5])->toBe('1/2 configurados');
});

test('moving and deleting lessons update module coverage and remove empty summaries', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = Module::factory()->for($course)->create(['type' => 'video']);
    $destination = Module::factory()->for($course)->create(['type' => 'video']);
    $moving = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $source->id]);
    Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $destination->id]);
    $plan = Plan::factory()->for($course)->create(['name' => 'Completo']);
    $moving->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class]);

    $table->selectTableRecords([$moving->id])
        ->callAction(TestAction::make('moveToModule')->table()->bulk(), ['module_id' => $destination->id])
        ->assertHasNoActionErrors()->assertNotified('Conteúdos movidos');

    expect(contentsTableRowCells($table->html(), 'data-module-summary', (string) $source->id))->toBeEmpty();
    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $destination->id);
    expect($summary[4])->toBe('Completo · 1/2 aulas pagas');
    expect($moving->fresh()->module_id)->toBe($destination->id);

    $table->callTableAction('delete', $moving)->assertHasNoTableActionErrors();

    $summary = contentsTableRowCells($table->html(), 'data-module-summary', (string) $destination->id);
    expect($summary[4])->toBe('Sem plano vinculado');
    $this->assertModelMissing($moving);
});

test('native table reordering stays available when filtering a module', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video']);
    $first = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id, 'sort_order' => 1]);
    $second = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id, 'sort_order' => 2]);

    $table = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->filterTable('module_group', (string) $module->id)->call('toggleTableReordering')
        ->assertOk()->assertSeeHtml('x-sortable-item="'.$first->id.'"')
        ->assertDontSeeHtml('class="fi-ta-table course-contents-grid"');
    $table->call('reorderTable', [(string) $second->id, (string) $first->id])->assertOk();

    expect($second->fresh()->sort_order)->toBe(1);
    expect($first->fresh()->sort_order)->toBe(2);
});

test('module titles and plan names are escaped in summaries and lesson cells', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $module = Module::factory()->for($course)->create(['type' => 'video', 'title' => '<script>alert("module")</script>']);
    $content = Content::factory()->for($course)->create(['type' => 'video', 'module_id' => $module->id]);
    $plan = Plan::factory()->for($course)->create(['name' => '<img src=x onerror=alert("plan")>']);
    $content->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->assertOk()->assertSee($module->title)->assertSee($plan->name)
        ->assertDontSeeHtml($module->title)->assertDontSeeHtml($plan->name);
});
