<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\CertificatesRelationManager;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseData;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\MediaUnavailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

dataset('duplicatable course records', [
    'plan' => [Plan::class, PlansRelationManager::class, 'name'],
    'certificate' => [Certificate::class, CertificatesRelationManager::class, 'title'],
]);

test('duplicating a plan preserves its offer and certificates without publishing the copy', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $certificates = Certificate::factory()->for($course)->count(2)->create();
    $plan = Plan::factory()->for($course)->active()->create([
        'name' => 'Plano original', 'subtitle' => 'Acesso completo', 'price_cents' => 9990,
        'benefits' => ['Primeiro benefício', 'Segundo benefício'], 'button_text' => 'Comprar agora',
        'highlight_text' => 'Mais escolhido', 'sort_order' => 3,
    ]);
    Plan::factory()->for($course)->create(['sort_order' => 9]);
    $plan->certificates()->attach($certificates->modelKeys(), ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $course->update(['recommended_plan_id' => $plan->id, 'bar_plan_id' => $plan->id]);
    app(CoursePublishing::class)->publish($course);
    $original = $plan->fresh()->getAttributes();

    $table = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('duplicate', $plan, data: ['name' => 'Plano personalizado'])
        ->assertHasNoTableActionErrors()->assertNotified('Plano duplicado');

    $copy = $course->plans()->where('name', 'Plano personalizado')->sole();
    expect($copy->only(['subtitle', 'price_cents', 'benefits', 'checkout_url', 'button_text', 'delivery_info', 'highlight_text']))
        ->toBe($plan->only(['subtitle', 'price_cents', 'benefits', 'checkout_url', 'button_text', 'delivery_info', 'highlight_text']));
    expect($copy->status)->toBe('inactive')->and($copy->sort_order)->toBe(10);
    expect($copy->certificates()->pluck('certificates.id')->all())->toBe($certificates->modelKeys());
    foreach ($certificates as $certificate) {
        $this->assertDatabaseHas('certificate_plan', ['plan_id' => $copy->id, 'certificate_id' => $certificate->id, 'course_id' => $course->id, 'school_id' => $course->school_id]);
    }
    expect($plan->fresh()->getAttributes())->toBe($original);
    expect($course->fresh()->recommended_plan_id)->toBe($plan->id)->and($course->fresh()->bar_plan_id)->toBe($plan->id);
    expect(app(CourseData::class)->get($course)['plans']->modelKeys())->toBe([$plan->id]);
    $table->assertCanSeeTableRecords([$copy]);
});

test('duplicating a certificate keeps every image label thumbnail and plan in a separate draft', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $files = app(CourseFiles::class);
    $images = [];
    foreach (range(1, Certificate::MAX_MODEL_IMAGES) as $number) {
        $optimized = $files->withUploads($course, fn (callable $store, callable $optimize): array => $optimize(UploadedFile::fake()->image($number.'.png', $number === 1 ? 1800 : 32, $number === 1 ? 1200 : 32), 'certificates'));
        $images[] = ['path' => $optimized['path'], 'thumbnail' => $optimized['thumbnail'], 'label' => 'Imagem '.$number];
    }
    $plans = collect([Plan::factory()->for($course)->active()->create(), Plan::factory()->for($course)->create()]);
    $certificate = Certificate::factory()->for($course)->create([
        'title' => 'Certificação original', 'hours' => 80, 'description' => 'Descrição completa',
        'requirements' => 'Concluir o curso e a avaliação.', 'model_images' => $images, 'sort_order' => 4,
    ]);
    Certificate::factory()->for($course)->create(['sort_order' => 8]);
    app(CourseRecordWriter::class)->save($course, Certificate::class, ['plan_ids' => $plans->pluck('id')->all(), 'status' => 'published'], $certificate);
    app(CoursePublishing::class)->publish($course);
    $original = $certificate->fresh()->getAttributes();

    $table = Livewire::test(CertificatesRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('duplicate', $certificate, data: ['title' => 'Nova certificação'])
        ->assertHasNoTableActionErrors()->assertNotified('Certificado duplicado');

    $copy = $course->certificates()->where('title', 'Nova certificação')->sole();
    expect($copy->only(['hours', 'description', 'requirements']))->toBe($certificate->only(['hours', 'description', 'requirements']));
    expect($copy->status)->toBe('draft')->and($copy->sort_order)->toBe(9);
    expect($copy->plans()->pluck('plans.id')->all())->toBe($plans->pluck('id')->all());
    expect(array_column($copy->modelImages(), 'label'))->toBe(array_column($images, 'label'));
    expect($copy->model_image_path)->toBe($copy->modelImages()[0]['path']);
    $disk = schoolMediaDisk($course);
    foreach ($copy->modelImages() as $index => $image) {
        expect($image['path'])->not->toBe($images[$index]['path']);
        expect($image['thumbnail'])->not->toBe($images[$index]['thumbnail']);
        expect($disk->get($image['path']))->toBe($disk->get($images[$index]['path']));
        expect($disk->get($image['thumbnail']))->toBe($disk->get($images[$index]['thumbnail']));
    }
    expect($copy->modelImages()[0]['thumbnail'])->not->toBe($copy->modelImages()[0]['path']);
    expect($copy->modelImages()[1]['thumbnail'])->toBe($copy->modelImages()[1]['path']);
    expect($certificate->fresh()->getAttributes())->toBe($original);
    expect(app(CourseData::class)->get($course)['certificates']->modelKeys())->toBe([$certificate->id]);
    expect(app(CourseData::class)->get($course)['plans']->first()->certificates->modelKeys())->toBe([$certificate->id]);
    $table->assertCanSeeTableRecords([$copy]);
    app(CourseRecordWriter::class)->save($course, Certificate::class, ['hours' => 120], $copy);
    expect($certificate->fresh()->hours)->toBe(80);
    $disk->assertExists(array_column($images, 'path'));
});

test('duplication supports certificates with a legacy image', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $source = Certificate::factory()->for($course)->create(['model_image_path' => $path]);

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia antiga');

    expect($copy->modelImages())->toHaveCount(1);
    expect($copy->model_image_path)->toBe($copy->modelImages()[0]['path'])->not->toBe($path);
    expect(schoolMediaDisk($course)->get($copy->model_image_path))->toBe(schoolMediaDisk($course)->get($path));
    expect($source->fresh()->model_images)->toBeNull()->and($source->fresh()->model_image_path)->toBe($path);
});

test('plans and image-free certificates can be duplicated without configured storage', function (string $class, string $manager, string $field): void {
    fakeSchoolStorage(false);
    [$course] = managedCourse();
    $source = $class::factory()->for($course)->create();

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, '  Cópia sem arquivos  ');

    expect($copy->$field)->toBe('Cópia sem arquivos');
    expect($copy->id)->not->toBe($source->id);
    $this->assertDatabaseCount($source->getTable(), 2);
})->with('duplicatable course records');

test('the duplication modal suggests a bounded name and cancelling creates no record', function (string $class, string $manager, string $field): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = $class::factory()->for($course)->create([$field => str_repeat('á', 255)]);

    $table = Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('duplicate', $source)
        ->assertTableActionDataSet([$field => str_repeat('á', 247).' (cópia)']);
    $table->unmountTableAction();

    $this->assertDatabaseCount($source->getTable(), 1);
})->with('duplicatable course records');

test('the duplication modal validates the new name before creating records', function (string $class, string $manager, string $field, string $name): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = $class::factory()->for($course)->create();

    Livewire::test($manager, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('duplicate', $source, data: [$field => $name])->assertHasTableActionErrors([$field]);

    $this->assertDatabaseCount($source->getTable(), 1);
})->with('duplicatable course records')->with(['empty' => [''], 'too long' => [str_repeat('a', 256)]]);

test('direct duplication also validates the name', function (string $class, string $manager, string $field, string $name): void {
    [$course] = managedCourse();
    $source = $class::factory()->for($course)->create();

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, $name))->toThrow(ValidationException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
})->with('duplicatable course records')->with(['blank' => ['   '], 'too long' => [str_repeat('a', 256)]]);

test('duplicating a record requires permission to manage the course', function (string $class, string $manager, string $field): void {
    [$course] = managedCourse();
    $source = $class::factory()->for($course)->create();
    $this->actingAs(User::factory()->create());

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia'))->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
})->with('duplicatable course records');

test('duplication refuses a source from another course or school', function (string $class, string $manager, string $field, bool $sameSchool): void {
    [$course] = managedCourse();
    $otherCourse = $sameSchool ? Course::factory()->for($course->school)->create() : Course::factory()->create();
    $source = $class::factory()->for($otherCourse)->create();

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia'))->toThrow(ModelNotFoundException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
    $this->assertDatabaseMissing($source->getTable(), ['course_id' => $course->id]);
})->with('duplicatable course records')->with(['same school' => [true], 'another school' => [false]]);

test('a missing certificate image cleans files already copied and leaves the source intact', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $files = app(CourseFiles::class);
    $first = $files->store(UploadedFile::fake()->image('frente.png'), $course, 'certificates');
    $second = $files->store(UploadedFile::fake()->image('verso.png'), $course, 'certificates');
    $source = Certificate::factory()->for($course)->create(['model_images' => [['path' => $first], ['path' => $second]]]);
    $disk = schoolMediaDisk($course);
    $disk->delete($second);

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia incompleta'))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('certificates', 1);
    expect($source->fresh()->modelImages())->toBe([['path' => $first], ['path' => $second]]);
    expect($disk->allFiles())->toBe([$first]);
});

test('a failed copy removes its partial object and reports the storage error', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $source = Certificate::factory()->for($course)->create(['model_image_path' => $path]);
    $disk = schoolMediaDisk($course);
    $failing = Mockery::mock($disk);
    $failing->shouldReceive('copy')->once()->andReturnUsing(function (string $from, string $to) use ($disk): bool {
        $disk->put($to, 'partial');

        return false;
    });
    $storage->replaceDisk($storage->requireSettings($course->school_id), $failing);

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia interrompida'))
        ->toThrow(ValidationException::class, MediaUnavailable::MESSAGE);

    $this->assertDatabaseCount('certificates', 1);
    expect($disk->allFiles())->toBe([$path]);
});

test('a validation failure after saving rolls back the copy its links and its files', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $source = Certificate::factory()->for($course)->create(['model_image_path' => $path]);
    $source->plans()->attach($plan->id, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    $course->school->update(['status' => 'inactive']);

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia inválida'))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('certificates', 1);
    $this->assertDatabaseCount('certificate_plan', 1);
    expect(schoolMediaDisk($course)->allFiles())->toBe([$path]);
});
