<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('the showcase excludes plans from other courses and schools', function (bool $sameSchool): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $otherCourse = Course::factory()->create($sameSchool ? ['school_id' => $course->school_id] : []);
    $other = Plan::factory()->for($otherCourse)->active()->create(['certificate_hours' => 120]);
    app(CoursePublishing::class)->publish($course);

    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))
        ->assertOk()->assertViewHas('certificatePlans', fn ($plans): bool => $plans->modelKeys() === [$plan->id])
        ->assertSeeText('40 horas')->assertDontSeeText('120 horas');
    $this->get(route('public.asset', [$course->school->slug, $course->slug, 'certificate', $other->id]))->assertNotFound();
})->with(['another course' => true, 'another school' => false]);

test('the single showcase distinguishes plans with identical hours and highlights the recommended offer', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $first = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'price_cents' => 4990, 'certificate_hours' => 40]);
    $second = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'price_cents' => 6990, 'certificate_hours' => 40]);
    $course->update(['recommended_plan_id' => $first->id]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Profissional', 'Completo', '40 horas', 'R$ 49,90', 'R$ 69,90', 'Recomendado'])
        ->assertSee('#plano-'.$first->id, false)->assertSee('#plano-'.$second->id, false)
        ->assertDontSee('data-event="checkout_click"', false)->assertDontSee('aria-label="Oferta do curso"', false);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group]'))->toHaveCount(1);
    expect($document->querySelectorAll('[data-certificate-option]'))->toHaveCount(2);
    expect($document->querySelectorAll('[data-certificate-group] img[src]'))->toHaveCount(1);
});

test('the public showcase and preview exclude inactive plans and plans without hours', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    Plan::factory()->for($course)->active()->create(['name' => 'Disponível', 'certificate_hours' => 40]);
    Plan::factory()->for($course)->active()->create(['name' => 'Sem certificação']);
    $inactive = Plan::factory()->for($course)->active()->create(['name' => 'Oferta inativa', 'certificate_hours' => 80]);
    app(CoursePublishing::class)->publish($course);
    app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $inactive);

    foreach ([route('public.course', [$course->school->slug, $course->slug, 'certificados']), route('preview.course', [$course, 'certificados'])] as $url) {
        $this->get($url)->assertOk()->assertSeeText('Disponível')->assertDontSeeText(['Sem certificação', 'Oferta inativa', '80 horas']);
    }
});

test('standard curricula use each matching plans real published lessons with bounded queries', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'certificate_hours' => 40]);
    $complete = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'certificate_hours' => 80]);
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Rotinas reais', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$basic->id, $complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'published', 'title' => 'Gestão adicional', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'plan_ids' => [$complete->id]]);
    $writer->save($course, Content::class, ['type' => 'video', 'access_level' => 'paid', 'status' => 'draft', 'title' => 'Aula privada', 'plan_ids' => [$complete->id]]);
    $booklet = Content::factory()->for($course)->create(['type' => 'pdf', 'status' => 'published', 'access_level' => 'paid', 'title' => 'Apostila exclusiva']);
    $complete->contents()->attach($booklet, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    app(CoursePublishing::class)->publish($course);
    DB::enableQueryLog();
    DB::flushQueryLog();

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']));

    $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'content_plan') && str_contains($query['query'], 'title'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    $response->assertOk()
        ->assertViewHas('certificateCurricula', [$basic->id => 'Rotinas reais', $complete->id => "Rotinas reais\nGestão adicional"])
        ->assertSeeText(['Conteúdo programático', 'Rotinas reais', 'Gestão adicional'])
        ->assertDontSee(['Aula privada', 'Apostila exclusiva', 'https://youtu.be/dQw4w9WgXcQ']);
});

test('a plan without videos hides the curriculum and escapes its public label', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['name' => '<script>alert("grade")</script>', 'certificate_hours' => 1]);
    app(CoursePublishing::class)->publish($course);

    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['1 hora', $plan->name])->assertDontSee($plan->name, false)
        ->assertDontSeeText(['Conteúdo programático', '1 horas', 'Planos com certificado']);
});

test('certificate content events validate eligibility and preserve tracking consent', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $draft = Plan::factory()->for($course)->create(['certificate_hours' => 80]);
    $withoutHours = Plan::factory()->for($course)->active()->create();
    $video = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $plan->contents()->attach($video, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.tracking.store', [$course->school->slug, $course->slug]);
    $payload = ['session' => (string) Str::uuid(), 'event_id' => (string) Str::uuid(), 'event_type' => 'certificate_content_view', 'subject' => $plan->id];

    $this->postJson($url, $payload)->assertNoContent();
    $this->assertDatabaseHas('analytics_events', ['event_type' => 'certificate_content_view', 'subject_id' => $plan->id, 'course_id' => $course->id]);
    foreach ([$draft, $withoutHours] as $invalid) {
        $this->postJson($url, array_replace($payload, ['subject' => $invalid->id, 'event_id' => (string) Str::uuid()]))->assertUnprocessable();
    }
    $course->school->update(['tracking_requires_consent' => true]);
    $this->postJson($url, array_replace($payload, ['event_id' => (string) Str::uuid()]))->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 1);
});

test('edits to plan hours refresh both the showcase and its generated sample', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    app(CoursePublishing::class)->publish($course);
    $url = route('public.asset', [$course->school->slug, $course->slug, 'certificate', $plan->id]);
    $original = $this->get($url)->assertOk()->assertHeader('ETag');
    setAdminPanel();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction('edit', $plan, data: ['certificate_hours' => 80])->assertHasNoTableActionErrors();

    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))
        ->assertOk()->assertSeeText('80 horas')->assertDontSeeText('40 horas');
    $new = $this->get($url, ['If-None-Match' => $original->headers->get('ETag')])->assertOk();
    expect($new->headers->get('ETag'))->not->toBe($original->headers->get('ETag'));
    expect($new->getContent())->not->toBe($original->getContent());
});

test('duplicating a course preserves each plans hours without creating new artwork', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school, true);
    $first = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    Plan::factory()->for($course)->active()->create(['certificate_hours' => 120]);
    $paths = schoolMediaDisk($course)->allFiles();

    $copy = app(CourseDuplication::class)->duplicate($course);

    expect($copy->plans()->orderBy('certificate_hours')->pluck('certificate_hours')->all())->toBe([40, 120]);
    expect($copy->plans()->whereKey($first->id)->exists())->toBeFalse();
    expect(schoolMediaDisk($course)->allFiles())->toBe($paths);
});

test('the showcase keeps certified plans in administrative order', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $first = Plan::factory()->for($course)->active()->create(['sort_order' => 2, 'certificate_hours' => 120]);
    $second = Plan::factory()->for($course)->active()->create(['sort_order' => 1, 'certificate_hours' => 40]);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);

    $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertViewHas('certificatePlans', fn ($plans): bool => $plans->modelKeys() === [$second->id, $first->id])
        ->assertSeeTextInOrder(['40 horas', '120 horas']);
});

test('different hour choices share one showcase and link only to their own plan', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'certificate_hours' => 20, 'sort_order' => 1]);
    $complete = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'certificate_hours' => 120, 'sort_order' => 2]);
    $course->update(['recommended_plan_id' => $complete->id]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(route('public.course', [$course->school->slug, $course->slug, 'certificados']))->assertOk()
        ->assertSeeText(['Planos com certificado', '20 horas', '120 horas']);
    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group]'))->toHaveCount(1);
    expect($document->querySelectorAll('[data-certificate-option]'))->toHaveCount(2);
    foreach ([$basic, $complete] as $plan) {
        $option = $document->querySelector('[data-certificate-option="'.$plan->id.'"]');
        expect($option->querySelector('a')->getAttribute('href'))->toEndWith('?certificado='.$plan->id.'#plano-'.$plan->id);
    }
});
