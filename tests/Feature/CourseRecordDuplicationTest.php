<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Course;
use App\Models\Plan;
use App\Models\User;
use App\Services\CourseData;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('duplicating a plan preserves its offer and certificate hours without publishing the copy', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $plan = Plan::factory()->for($course)->active()->create([
        'name' => 'Plano original', 'certificate_hours' => 80, 'subtitle' => 'Acesso completo', 'price_cents' => 9990,
        'benefits' => ['Primeiro benefício', 'Segundo benefício'], 'button_text' => 'Comprar agora',
        'highlight_text' => 'Mais escolhido', 'sort_order' => 3,
    ]);
    Plan::factory()->for($course)->create(['sort_order' => 9]);
    $course->update(['recommended_plan_id' => $plan->id, 'bar_plan_id' => $plan->id]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $original = $plan->fresh()->getAttributes();

    $table = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('duplicate', $plan, data: ['name' => 'Plano personalizado'])
        ->assertHasNoTableActionErrors()->assertNotified('Plano duplicado');

    $copy = $course->plans()->where('name', 'Plano personalizado')->sole();
    expect($copy->only(['subtitle', 'price_cents', 'benefits', 'checkout_url', 'button_text', 'delivery_info', 'highlight_text']))
        ->toBe($plan->only(['subtitle', 'price_cents', 'benefits', 'checkout_url', 'button_text', 'delivery_info', 'highlight_text']));
    expect($copy->status)->toBe('inactive')->and($copy->sort_order)->toBe(10);
    expect($copy->certificate_hours)->toBe(80);
    expect($plan->fresh()->getAttributes())->toBe($original);
    expect($course->fresh()->recommended_plan_id)->toBe($plan->id)->and($course->fresh()->bar_plan_id)->toBe($plan->id);
    expect(app(CourseData::class)->get($course)['plans']->modelKeys())->toBe([$plan->id]);
    $table->assertCanSeeTableRecords([$copy]);
});

test('changing a duplicated plan never changes the original certificate hours', function (): void {
    [$course] = managedCourse();
    $source = Plan::factory()->for($course)->active()->create(['certificate_hours' => 80]);
    $writer = app(CourseRecordWriter::class);
    $copy = $writer->duplicate($course, $source, 'Segunda oferta');

    $writer->save($course, Plan::class, ['certificate_hours' => 120], $copy);

    expect($source->refresh()->certificate_hours)->toBe(80);
    expect($copy->refresh()->certificate_hours)->toBe(120);
    expect($copy->status)->toBe('inactive');
});

test('duplicating an offer without a certificate preserves that choice', function (): void {
    [$course] = managedCourse();
    $source = Plan::factory()->for($course)->create();

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, 'Somente aulas');

    expect($copy->fresh()->certificate_hours)->toBeNull();
});

test('plans can be duplicated without configured storage', function (): void {
    fakeSchoolStorage(false);
    [$course] = managedCourse();
    $source = Plan::factory()->for($course)->create();

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, '  Cópia sem arquivos  ');

    expect($copy->name)->toBe('Cópia sem arquivos');
    expect($copy->id)->not->toBe($source->id);
    $this->assertDatabaseCount($source->getTable(), 2);
});

test('the duplication modal suggests a bounded name and cancelling creates no record', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = Plan::factory()->for($course)->create(['name' => str_repeat('á', 255)]);

    $table = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->mountTableAction('duplicate', $source)
        ->assertTableActionDataSet(['name' => str_repeat('á', 247).' (cópia)']);
    $table->unmountTableAction();

    $this->assertDatabaseCount($source->getTable(), 1);
});

test('the duplication modal validates the new name before creating records', function (string $name): void {
    [$course] = managedCourse();
    setAdminPanel();
    $source = Plan::factory()->for($course)->create();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('duplicate', $source, data: ['name' => $name])->assertHasTableActionErrors(['name']);

    $this->assertDatabaseCount($source->getTable(), 1);
})->with(['empty' => [''], 'too long' => [str_repeat('a', 256)]]);

test('direct duplication also validates the name', function (string $name): void {
    [$course] = managedCourse();
    $source = Plan::factory()->for($course)->create();

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, $name))->toThrow(ValidationException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
})->with(['blank' => ['   '], 'too long' => [str_repeat('a', 256)]]);

test('duplicating a record requires permission to manage the course', function (): void {
    [$course] = managedCourse();
    $source = Plan::factory()->for($course)->create();
    $this->actingAs(User::factory()->create());

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia'))->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
});

test('duplication refuses a source from another course or school', function (bool $sameSchool): void {
    [$course] = managedCourse();
    $otherCourse = $sameSchool ? Course::factory()->for($course->school)->create() : Course::factory()->create();
    $source = Plan::factory()->for($otherCourse)->create();

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia'))->toThrow(ModelNotFoundException::class);

    $this->assertDatabaseCount($source->getTable(), 1);
    $this->assertDatabaseMissing($source->getTable(), ['course_id' => $course->id]);
})->with(['same school' => [true], 'another school' => [false]]);

test('a missing school image does not affect plan duplication and blocks publication', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school, true);
    $source = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $disk = schoolMediaDisk($course);
    $disk->delete($school->certificate_template_back_path);

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia sem arte');

    expect($copy->certificate_hours)->toBe(40);
    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class);
    expect($course->refresh()->status)->toBe('draft');
    $disk->assertExists($school->certificate_template_front_path);
});

test('duplicating a plan makes no storage copies even for a two-sided school template', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school, true);
    $source = Plan::factory()->for($course)->create(['certificate_hours' => 80]);
    $disk = schoolMediaDisk($course);
    $before = $disk->allFiles();
    $failing = Mockery::mock($disk);
    $failing->shouldNotReceive('copy');
    $storage->replaceDisk($storage->requireSettings($course->school_id), $failing);

    $copy = app(CourseRecordWriter::class)->duplicate($course, $source, 'Cópia independente');

    expect($copy->certificate_hours)->toBe(80);
    expect($disk->allFiles())->toBe($before);
});

test('a validation failure rolls back the copied plan and preserves the school template', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 80]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $paths = schoolMediaDisk($course)->allFiles();
    $course->school->update(['status' => 'inactive']);

    expect(fn () => app(CourseRecordWriter::class)->duplicate($course, $plan, 'Cópia inválida'))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('plans', 1);
    expect($plan->refresh()->certificate_hours)->toBe(80);
    expect(schoolMediaDisk($course)->allFiles())->toBe($paths);
});
