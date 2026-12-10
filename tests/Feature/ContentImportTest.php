<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use App\Models\User;
use App\Services\ContentImport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

test('video imports preserve links and individual access in a mixed batch', function (): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $preview = $service->preview($course, 'video', "Apresentação\n# Fundamentos\n- Aula | Parte 1 | https://youtu.be/dQw4w9WgXcQ\nAula 2 | https://vimeo.com/123456/abc123");

    expect($preview['errors'])->toBeEmpty();
    expect($preview['rows'][0])->toMatchArray(['video_url' => null, 'access_level' => 'paid']);
    expect($preview['rows'][1])->toMatchArray(['title' => 'Aula | Parte 1', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'access_level' => 'public']);
    $preview['rows'][2]['access_level'] = 'registered';

    expect($service->commit($course, 'video', $preview['rows'], (string) Str::uuid()))->toBe(3);
    $contents = $course->contents()->orderBy('sort_order')->get();
    expect($contents->pluck('access_level')->all())->toBe(['paid', 'public', 'registered']);
    expect($contents->pluck('video_url')->all())->toBe([null, 'https://youtu.be/dQw4w9WgXcQ', 'https://vimeo.com/123456/abc123']);
    expect($contents->pluck('status')->unique()->all())->toBe(['draft']);
    expect($contents[1]->module->title)->toBe('Fundamentos');
});

test('video preview reports the line of an invalid URL or missing title', function (string $line, string $message): void {
    [$course] = managedCourse();

    $preview = app(ContentImport::class)->preview($course, 'video', "Apresentação\n".$line);

    expect($preview['errors'])->toContain($message);
    expect($course->contents()->count())->toBe(0);
})->with([
    ['Aula |', 'URL de vídeo inválida na linha 2. Use uma URL HTTPS do YouTube ou Vimeo após |.'],
    ['Aula | http://youtu.be/dQw4w9WgXcQ', 'URL de vídeo inválida na linha 2. Use uma URL HTTPS do YouTube ou Vimeo após |.'],
    ['Aula | https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', 'URL de vídeo inválida na linha 2. Use uma URL HTTPS do YouTube ou Vimeo após |.'],
    ['| https://youtu.be/dQw4w9WgXcQ', 'Título inválido na linha 2.'],
]);

test('confirmation revalidates video links and access before writing a batch', function (array $changes, string $field, ?string $message): void {
    [$course] = managedCourse();
    $rows = [array_replace(['title' => 'Aula', 'module_title' => 'Fundamentos', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'access_level' => 'public'], $changes)];

    try {
        app(ContentImport::class)->commit($course, 'video', $rows, (string) Str::uuid());
        $this->fail('A importação deveria recusar os dados inválidos.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
        if ($message !== null) {
            expect($exception->errors()[$field])->toContain($message);
        }
    }

    expect($course->contents()->count())->toBe(0);
    expect($course->modules()->count())->toBe(0);
})->with([
    [['video_url' => 'https://example.com/video'], 'rows.0.video_url', 'Use uma URL HTTPS válida do YouTube ou Vimeo.'],
    [['access_level' => 'unknown'], 'rows.0.access_level', null],
]);

test('video imports are idempotent and reject changes to links access or description for a used token', function (array $changes): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $rows = [['title' => 'Aula', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'access_level' => 'public']];
    $token = (string) Str::uuid();
    $service->commit($course, 'video', $rows, $token);

    expect($service->commit($course, 'video', $rows, $token))->toBe(1);
    expect(fn () => $service->commit($course, 'video', [array_replace($rows[0], $changes)], $token))->toThrow(HttpException::class);
    expect($course->contents()->count())->toBe(1);
    expect($course->contents()->first()->access_level)->toBe('public');
})->with([
    [['video_url' => 'https://vimeo.com/123456']],
    [['access_level' => 'registered']],
    [['description' => 'Uma descrição diferente.']],
]);

test('PDF titles keep separators and ignore video fields during import', function (): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $preview = $service->preview($course, 'pdf', "# Fundamentos\nApostila | Exercícios");
    $preview['rows'][0] += ['video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'access_level' => 'public'];

    expect($preview['errors'])->toBeEmpty();
    $service->commit($course, 'pdf', $preview['rows'], (string) Str::uuid());

    $content = $course->contents()->first();
    expect($content->title)->toBe('Apostila | Exercícios');
    expect($content->video_url)->toBeNull();
    expect($content->access_level)->toBe('paid');
});

test('text imports attach optional descriptions to the preceding item without adding titles', function (string $type): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $title = $type === 'video' ? 'Introdução | https://youtu.be/dQw4w9WgXcQ' : 'Introdução';
    $preview = $service->preview($course, $type, $title."\nDescrição: Conceitos básicos.\n\nDescrição: Aplicações práticas.\n# Revisão\nExercícios\nDescrição: Pratique o conteúdo.\nSem descrição\nDescrição: ");

    expect($preview['errors'])->toBeEmpty();
    expect($preview['rows'])->toHaveCount(3);
    expect(array_column($preview['rows'], 'description'))->toBe(["Conceitos básicos.\nAplicações práticas.", 'Pratique o conteúdo.', null]);
    $service->commit($course, $type, $preview['rows'], (string) Str::uuid());

    $contents = $course->contents()->orderBy('sort_order')->get();
    expect($contents->pluck('description')->all())->toBe(["Conceitos básicos.\nAplicações práticas.", 'Pratique o conteúdo.', null]);
    expect($contents->pluck('title')->all())->toBe(['Introdução', 'Exercícios', 'Sem descrição']);
})->with(['video', 'pdf']);

test('descriptions require a valid item in the current module', function (string $text, int $lineNumber): void {
    [$course] = managedCourse();

    $preview = app(ContentImport::class)->preview($course, 'video', $text);

    expect($preview['errors'])->toContain('Descrição sem conteúdo anterior na linha '.$lineNumber.'.');
    expect(array_filter(array_column($preview['rows'], 'description')))->toBeEmpty();
})->with([
    ["Descrição: Sem aula\nIntrodução", 1],
    ["Introdução\n# Outro módulo\nDescrição: Sem aula\nExercícios", 3],
    ["Introdução\nAula inválida | https://example.com/video\nDescrição: Sem aula", 3],
]);

test('description preview enforces the total character limit across description lines', function (): void {
    [$course] = managedCourse();
    $service = app(ContentImport::class);
    $text = "Introdução\nDescrição: ".str_repeat('á', 10000);

    $valid = $service->preview($course, 'video', $text);
    $invalid = $service->preview($course, 'video', $text."\nDescrição: mais texto");

    expect($valid['errors'])->toBeEmpty();
    expect($valid['rows'][0]['description'])->toBe(str_repeat('á', 10000));
    expect($invalid['errors'])->toContain('Descrição inválida na linha 3. Use até 10000 caracteres.');
});

test('confirmation rejects oversized descriptions before creating contents or modules', function (): void {
    [$course] = managedCourse();

    expect(fn () => app(ContentImport::class)->commit($course, 'video', [['title' => 'Introdução', 'module_title' => 'Fundamentos', 'description' => str_repeat('a', 10001)]], (string) Str::uuid()))
        ->toThrow(ValidationException::class);

    expect($course->contents()->count())->toBe(0);
    expect($course->modules()->count())->toBe(0);
});

test('a valid paid video can be imported as a draft for later plan mapping', function (): void {
    [$course] = managedCourse();
    $url = 'https://youtu.be/dQw4w9WgXcQ';
    app(ContentImport::class)->commit($course, 'video', [
        ['title' => 'Aula paga', 'video_url' => $url, 'access_level' => 'paid'],
    ], (string) Str::uuid());

    $lesson = $course->contents()->sole();
    expect($lesson->access_level)->toBe('paid')->and($lesson->video_url)->toBe($url)
        ->and($lesson->status)->toBe('draft');
});
