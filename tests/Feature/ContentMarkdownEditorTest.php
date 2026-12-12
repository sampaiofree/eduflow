<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\Content;
use App\Models\Module;
use App\Models\Plan;
use App\Models\User;
use App\Services\ContentMarkdownEditor;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('markdown round trips preserve content attributes and plans', function (string $type): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create(['type' => $type]);
    $content = Content::factory()->for($course)->create(['type' => $type, 'module_id' => $module->id, 'title' => '# Título | especial', 'description' => "Primeira\n\nÚltima", 'sort_order' => 4]);
    $plan = Plan::factory()->for($course)->create();
    $content->plans()->attach($plan, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $attributes = $content->fresh()->getAttributes();
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, $type, [$content->id]);

    expect($editor->save($course, $type, $form['markdown'], $form['snapshot']))->toBe(0);

    expect($content->fresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('content_plan', ['content_id' => $content->id, 'plan_id' => $plan->id]);
})->with(['video', 'pdf']);

test('markdown updates selected titles links descriptions modules and order', function (): void {
    [$course] = managedCourse();
    $first = Content::factory()->for($course)->create(['type' => 'video', 'title' => 'Primeira', 'sort_order' => 1]);
    $untouched = Content::factory()->for($course)->create(['type' => 'video', 'sort_order' => 2]);
    $second = Content::factory()->for($course)->create(['type' => 'video', 'sort_order' => 3]);
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, 'video', [$first->id, $second->id]);
    $text = "<!-- content:{$second->id} -->\nSegunda editada\nDescrição: Resumo\n<!-- content:{$first->id} -->\nPrimeira editada | https://youtu.be/dQw4w9WgXcQ";

    expect($editor->save($course, 'video', $text, $form['snapshot']))->toBe(2);

    expect($first->fresh())->title->toBe('Primeira editada')->sort_order->toBe(3)->video_url->toBe('https://youtu.be/dQw4w9WgXcQ');
    expect($second->fresh())->title->toBe('Segunda editada')->description->toBe('Resumo')->sort_order->toBe(1);
    expect($untouched->fresh()->sort_order)->toBe(2);

    $form = $editor->open($course, 'video', [$first->id]);
    $editor->save($course, 'video', str_replace('# [Sem módulo]', '# Novo módulo', $form['markdown']), $form['snapshot']);
    expect($first->fresh()->module->title)->toBe('Novo módulo');
});

test('invalid identifiers and invalid links leave the whole batch unchanged', function (string $invalid): void {
    [$course] = managedCourse();
    $contents = Content::factory()->for($course)->count(2)->create(['type' => 'video']);
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, 'video', $contents->modelKeys());
    $first = $contents[0];
    $second = $contents[1];
    $tail = match ($invalid) {
        'missing' => '',
        'duplicate' => "<!-- content:{$first->id} -->\nDuplicada",
        'foreign' => '<!-- content:999999 -->'."\nExterna",
        'url' => "<!-- content:{$second->id} -->\nInválida | https://example.com/video",
    };

    expect(fn () => $editor->save($course, 'video', "<!-- content:{$first->id} -->\nAlterada\n".$tail, $form['snapshot']))->toThrow(ValidationException::class);

    expect($first->fresh()->title)->toBe($first->title);
    expect($second->fresh()->title)->toBe($second->title);
})->with(['missing', 'duplicate', 'foreign', 'url']);

test('concurrent changes require reopening markdown', function (): void {
    [$course] = managedCourse();
    $content = Content::factory()->for($course)->create(['type' => 'pdf']);
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, 'pdf', [$content->id]);
    $content->update(['title' => 'Alteração externa']);

    expect(fn () => $editor->save($course, 'pdf', $form['markdown'], $form['snapshot']))->toThrow(ValidationException::class);
    expect($content->fresh()->title)->toBe('Alteração externa');
});

test('markdown panel fills selected records and saves through the bulk action', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video', 'title' => 'Antes']);
    $form = app(ContentMarkdownEditor::class)->open($course, 'video', [$content->id]);
    $form['markdown'] = str_replace('Antes', 'Depois', $form['markdown']);

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])
        ->callAction(TestAction::make('editMarkdown')->table()->bulk(), $form)
        ->assertHasNoActionErrors()->assertNotified('Conteúdos atualizados');

    expect($content->fresh()->title)->toBe('Depois');
});

test('foreign selections and wrong content types are rejected', function (): void {
    [$course] = managedCourse();
    $foreign = Content::factory()->create(['type' => 'video']);
    $pdf = Content::factory()->for($course)->create(['type' => 'pdf']);
    $editor = app(ContentMarkdownEditor::class);

    expect(fn () => $editor->open($course, 'video', [$foreign->id]))->toThrow(ValidationException::class);
    expect(fn () => $editor->open($course, 'video', [$pdf->id]))->toThrow(ValidationException::class);
});

test('invalid publication changes roll back earlier edits and new modules', function (): void {
    [$course] = managedCourse();
    $first = Content::factory()->for($course)->create(['type' => 'video']);
    $second = Content::factory()->for($course)->create(['type' => 'video', 'access_level' => 'public', 'status' => 'published', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ']);
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, 'video', [$first->id, $second->id]);
    $text = "# Novo módulo\n<!-- content:{$first->id} -->\nAlterada\n<!-- content:{$second->id} -->\nSem link";

    expect(fn () => $editor->save($course, 'video', $text, $form['snapshot']))->toThrow(ValidationException::class);

    expect($first->fresh()->title)->toBe($first->title);
    expect($second->fresh()->video_url)->toBe('https://youtu.be/dQw4w9WgXcQ');
    $this->assertDatabaseMissing('modules', ['course_id' => $course->id, 'title' => 'Novo módulo']);
});

test('users without course permission cannot open or save markdown', function (): void {
    [$course] = managedCourse();
    $content = Content::factory()->for($course)->create(['type' => 'video']);
    $editor = app(ContentMarkdownEditor::class);
    $form = $editor->open($course, 'video', [$content->id]);
    $this->actingAs(User::factory()->create());

    expect(fn () => $editor->open($course, 'video', [$content->id]))->toThrow(AuthorizationException::class);
    expect(fn () => $editor->save($course, 'video', $form['markdown'], $form['snapshot']))->toThrow(HttpException::class);
});

test('markdown wizard reviews changes before saving', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $content = Content::factory()->for($course)->create(['type' => 'video', 'title' => 'Título original']);

    $panel = Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->selectTableRecords([$content->id])
        ->mountAction(TestAction::make('editMarkdown')->table()->bulk())
        ->goToNextWizardStep()
        ->assertHasNoActionErrors()
        ->assertWizardCurrentStep(2);

    $schemaName = $panel->instance()->getMountedActionSchemaName();
    $html = $panel->instance()->{$schemaName}->toHtml();
    expect($html)->toContain('Antes', 'Depois', 'Título original');

    expect($content->fresh()->title)->toBe('Título original');
});
