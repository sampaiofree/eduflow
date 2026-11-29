<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\User;
use App\Services\ContentImport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

test('a fifty lesson syllabus previews and imports in order without video URLs', function (): void {
    [$course] = managedCourse();
    $text = "Apresentação\n\n# Fundamentos\n";
    for ($i = 1; $i <= 49; $i++) {
        $text .= '- Aula '.$i."\n";
    }
    $service = app(ContentImport::class);
    $preview = $service->preview($course, 'video', $text);
    expect($preview['errors'])->toBe([]);
    expect($preview['rows'])->toHaveCount(50);
    expect($course->contents()->count())->toBe(0);
    expect($service->commit($course, 'video', $preview['rows'], (string) Str::uuid()))->toBe(50);
    expect($course->contents()->where('is_free', false)->where('status', 'draft')->count())->toBe(50);
    expect($course->contents()->whereNull('module_id')->first()->title)->toBe('Apresentação');
    expect($course->contents()->where('title', 'Aula 49')->first()->sort_order)->toBe(49);
});
test('empty headings and invalid lines prevent silent empty modules', function (): void {
    [$course] = managedCourse();
    $preview = app(ContentImport::class)->preview($course, 'pdf', "# Vazio\n# Outro\n- Conteúdo\n#");
    expect($preview['errors'])->not->toBeEmpty();
    expect($course->modules()->count())->toBe(0);
});
test('existing modules are reused and duplicated titles need confirmation', function (): void {
    [$course] = managedCourse();
    $module = Module::factory()->for($course)->create(['title' => 'Fundamentos', 'type' => 'video']);
    Content::factory()->for($course)->create(['module_id' => $module->id, 'type' => 'video', 'title' => 'Comunicação']);
    $service = app(ContentImport::class);
    $preview = $service->preview($course, 'video', "# fundamentos\n• Comunicação\nComunicação");
    expect($preview['warnings'])->toHaveCount(2);
    expect(fn () => $service->commit($course, 'video', $preview['rows'], (string) Str::uuid()))->toThrow(ValidationException::class);
    $service->commit($course, 'video', $preview['rows'], (string) Str::uuid(), true);
    expect($course->modules()->count())->toBe(1);
    expect($course->contents()->count())->toBe(3);
});
test('replaying the same confirmed batch does not import twice', function (): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $rows = [['title' => 'Apresentação', 'module_title' => null]];
    $token = (string) Str::uuid();
    $service->commit($course, 'video', $rows, $token);
    $service->commit($course, 'video', $rows, $token);
    expect($course->contents()->count())->toBe(1);
});
test('a batch with invalid data rolls back all contents and modules', function (): void {
    [$course] = managedCourse();
    expect(fn () => app(ContentImport::class)->commit($course, 'video', [['title' => 'Válida', 'module_title' => 'Módulo'], ['title' => '', 'module_title' => 'Módulo']], (string) Str::uuid()))->toThrow(ValidationException::class);
    expect($course->contents()->count())->toBe(0);
    expect($course->modules()->count())->toBe(0);
});
test('another school cannot import into an unauthorized course', function (): void {
    $user = User::factory()->create();
    $course = Course::factory()->create();
    $this->actingAs($user);
    expect(fn () => app(ContentImport::class)->preview($course, 'video', 'Aula'))->toThrow(AuthorizationException::class);
});
