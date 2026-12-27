<?php

use App\Models\Certificate;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Plan;
use App\Services\CourseData;
use App\Services\CourseFiles;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

function attachPlanContent(Plan $plan, Content $content): void
{
    $plan->contents()->attach($content, ['school_id' => $plan->school_id, 'course_id' => $plan->course_id]);
}

test('plan totals combine published free contents and explicitly linked paid contents once', function (string $type): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $basic = Plan::factory()->for($course)->active()->create();
    $complete = Plan::factory()->for($course)->active()->create(['price_cents' => 9700]);
    $publishedFactory = $type === 'pdf' ? Content::factory()->for($course)->freeVisual() : Content::factory()->for($course)->freeVideo();
    $public = $publishedFactory->create();
    if ($type === 'pdf') {
        ContentPage::factory()->for($public, 'content')->count(2)->create();
    }
    $publishedFactory->create(['access_level' => 'registered']);
    $paid = $publishedFactory->create(['access_level' => 'paid']);
    $extra = $publishedFactory->create(['access_level' => 'paid']);
    $draft = Content::factory()->for($course)->create(['type' => $type]);
    $publishedFactory->create(['access_level' => 'paid']);
    Content::factory()->for($course)->create(['type' => $type, 'access_level' => 'registered']);
    foreach ([$public, $paid, $draft] as $content) {
        attachPlanContent($basic, $content);
    }
    foreach ([$paid, $extra, $draft] as $content) {
        attachPlanContent($complete, $content);
    }

    $data = app(CourseData::class)->get($course, preview: true);

    expect($data['planContentTotals'][$basic->id][$type])->toBe(3);
    expect($data['planContentTotals'][$complete->id][$type])->toBe(4);
    $otherType = $type === 'video' ? 'pdf' : 'video';
    expect($data['planContentTotals'][$basic->id][$otherType])->toBe(0);
})->with(['video', 'pdf']);

test('the presentation and plan totals exclude legacy free PDFs and retain paid materials delivered elsewhere', function (): void {
    $course = Course::factory()->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $legacy = Content::factory()->for($course)->count(2)->sequence(['access_level' => 'public'], ['access_level' => 'registered'])->create();
    Content::whereKey($legacy->modelKeys())->update(['status' => 'published', 'material_format' => 'pdf']);
    Content::factory()->for($course)->create([
        'status' => 'published', 'access_level' => 'registered', 'material_format' => 'external',
        'external_material_url' => 'https://example.test/apostila',
    ]);
    $paid = Content::factory()->for($course)->create(['status' => 'published', 'access_level' => 'paid']);
    attachPlanContent($plan, $paid);

    $data = app(CourseData::class)->get($course);

    expect($data['planContentTotals'][$plan->id]['pdf'])->toBe(2);
    $this->get(route('public.course', [$course->school->slug, $course->slug]))->assertOk()
        ->assertSeeText('2 apostilas no curso')->assertDontSeeText('4 apostilas no curso');
});

test('totals exclude foreign contents and invalid pivot ownership', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $otherCourse = Course::factory()->create(['school_id' => $course->school_id]);
    $foreignCourse = Content::factory()->for($otherCourse)->freeVideo()->create(['access_level' => 'paid']);
    $foreignSchool = Content::factory()->freeVideo()->create(['access_level' => 'paid']);
    Content::factory()->for($otherCourse)->freeVideo()->create();
    Content::factory()->freeVideo()->create();
    $paid = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    foreach ([$foreignCourse, $foreignSchool] as $content) {
        attachPlanContent($plan, $content);
    }
    $plan->contents()->attach($paid, ['school_id' => $foreignSchool->school_id, 'course_id' => $otherCourse->id]);

    $data = app(CourseData::class)->get($course);

    expect($data['planContentTotals'][$plan->id])->toBe(['video' => 0, 'pdf' => 0]);
});

test('totals reflect publishing access level and plan link changes on the next request', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $content = Content::factory()->for($course)->freeVideo()->create(['status' => 'draft']);
    $data = app(CourseData::class);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(0);
    $content->update(['status' => 'published']);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(1);
    $content->update(['access_level' => 'paid']);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(0);
    attachPlanContent($plan, $content);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(1);
    $plan->contents()->detach($content);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(0);
    attachPlanContent($plan, $content);
    $content->update(['status' => 'draft']);
    expect($data->get($course)['planContentTotals'][$plan->id]['video'])->toBe(0);
});

test('more plans do not add queries to prepare content totals', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    Content::factory()->for($course)->freeVideo()->create();
    $course->load('school');
    DB::enableQueryLog();
    try {
        app(CourseData::class)->get($course);
        $before = count(DB::getQueryLog());
        Plan::factory()->for($course)->active()->count(5)->create();
        DB::flushQueryLog();
        $data = app(CourseData::class)->get($course);
        expect(count(DB::getQueryLog()))->toBe($before);
        expect($data['planContentTotals'])->toHaveCount(6);
    } finally {
        DB::disableQueryLog();
    }
});

test('plan layouts display totals certificates and a single recommended badge', function (string $variant): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published', 'default_plan_variant' => $variant]);
    $recommended = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'price_cents' => 4990]);
    $basic = Plan::factory()->for($course)->active()->create(['name' => 'Básico']);
    $course->update(['recommended_plan_id' => $recommended->id]);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->create(['type' => 'video']);
    $imagePath = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $certificates = Certificate::factory()->for($course)->state(['model_image_path' => $imagePath, 'requirements' => 'Concluir o curso.'])->createMany([
        ['title' => 'Auxiliar Administrativo', 'hours' => 40, 'status' => 'published'],
        ['title' => 'Informática', 'hours' => 200, 'status' => 'published'],
        ['title' => 'Certificado em rascunho', 'hours' => 400],
    ]);
    foreach ($certificates as $certificate) {
        $recommended->certificates()->attach($certificate, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    }

    $response = $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']))
        ->assertOk()->assertSeeText(['200h', 'Sem certificado', 'R$ 49,90'])
        ->assertDontSee(['Certificado de 40 horas', 'Certificado de 200 horas', 'Informática'])
        ->assertDontSee('Certificado em rascunho')
        ->assertDontSee('Os totais de videoaulas e apostilas incluem conteúdos gratuitos')
        ->assertSee(route('public.checkout', ['school' => $course->school->slug, 'course' => $course->slug, 'plan' => $recommended->id]), false);
    $document = HTMLDocument::createFromString($response->getContent());
    $card = $document->querySelector('#plano-'.$recommended->id);
    expect(trim($card->querySelector('[data-plan-content-type="video"]')->textContent))->toBe('1');
    expect(trim($card->querySelector('[data-plan-content-type="pdf"]')->textContent))->toBe('0');
    expect(trim($card->querySelector('[data-plan-content-type="certificate"]')->textContent))->toBe('200h');
    expect($card->querySelectorAll('dl > div'))->toHaveCount(3);
    expect(substr_count($response->getContent(), 'Recomendado'))->toBe(1);
    expect($document->querySelector('#plano-'.$basic->id)->textContent)->toContain('Sem certificado');

    $this->get(route('preview.course', ['course' => $course, 'tab' => 'planos']))
        ->assertOk()
        ->assertViewHas('planContentTotals', fn (array $totals): bool => $totals[$recommended->id] === ['video' => 1, 'pdf' => 0])
        ->assertDontSee($recommended->checkout_url, false);
})->with(['completos', 'compactos']);
