<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;

function courseUrl(Course $course, ?string $tab = null, ?int $content = null): string
{
    return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $tab, 'content' => $content]);
}
function assetUrl(Course $course, string $kind, int $id = 0): string
{
    return route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug, 'kind' => $kind, 'id' => $id]);
}

test('unpublished courses and inactive schools are not exposed', function (): void {
    $course = Course::factory()->create();
    $this->get(courseUrl($course))->assertNotFound();
    $course->update(['status' => 'published']);
    $course->school->update(['status' => 'inactive']);
    $this->get(courseUrl($course))->assertNotFound();
});
test('a plan only course opens the first eligible section without a visitor login', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $this->get(courseUrl($course))->assertRedirect(courseUrl($course, 'planos'));
    $this->get(courseUrl($course, 'planos'))->assertOk()->assertSee($plan->name)->assertSee($plan->checkout_url)->assertDontSee('site-login')->assertDontSee('commercial-bar', false);
    $this->get(courseUrl($course, 'aulas'))->assertRedirect(courseUrl($course, 'planos'));
});
test('school branding is rendered from the course owner and user text is escaped', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['name' => 'Escola <script>alert(1)</script>', 'primary_color' => '#123456']);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $this->get(courseUrl($course, 'planos'))->assertOk()->assertSee('Escola <script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)->assertSee('--school-primary: #123456', false);
});
test('a free PDF opens in the reader without download controls and is served inline', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create(['title' => 'Apostila de teste']);
    app(CoursePublishing::class)->publish($course);

    $publicReader = courseUrl($course, 'apostilas', $pdf->id);
    $previewReader = route('preview.course', ['course' => $course, 'tab' => 'apostilas', 'content' => $pdf->id]);
    foreach ([$publicReader, $previewReader] as $readerUrl) {
        $this->get($readerUrl)->assertOk()
            ->assertSee('pdfReader', false)
            ->assertSee('Tentar novamente')
            ->assertSee('Ative o JavaScript para usar o leitor.')
            ->assertDontSee([$pdf->pdf_path, '<nav class="bottom-navigation"', 'data-lucide="download"', 'download=1', 'Baixar PDF', 'baixe o PDF'], false);
    }

    $pdfUrl = assetUrl($course, 'pdf', $pdf->id);
    $inlineDisposition = http_build_query(['ResponseContentDisposition' => 'inline; filename=apostila-de-teste.pdf']);
    $this->get($pdfUrl, ['Range' => 'bytes=0-7'])
        ->assertRedirectContains($inlineDisposition)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get($pdfUrl.'?download=1')->assertRedirectContains($inlineDisposition);
    $this->getJson($pdfUrl.'?download=1')->assertOk()
        ->assertJsonStructure(['url', 'expiresIn', 'filename'])
        ->assertJsonPath('url', fn (string $url): bool => str_contains($url, $inlineDisposition));
});
test('unpublishing immediately withdraws the PDF and the public page', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    app(CoursePublishing::class)->publish($course);
    app(CoursePublishing::class)->changeStatus($course->fresh(), 'draft');
    $this->get(assetUrl($course, 'pdf', $pdf->id))->assertNotFound();
    $this->get(courseUrl($course, 'apostilas'))->assertNotFound();
});
test('premium items lead to plans and cannot expose media', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    $item = Content::factory()->for($course)->create(['status' => 'published']);
    app(CoursePublishing::class)->publish($course);
    $this->get(courseUrl($course, 'apostilas'))->assertOk()->assertSee('Disponível nos planos')->assertSee(courseUrl($course, 'planos'));
    $this->get(courseUrl($course, 'apostilas', $item->id))->assertRedirect(courseUrl($course, 'planos'));
    $this->get(assetUrl($course, 'pdf', $item->id))->assertNotFound();
});
test('converting a free PDF to premium removes public file access', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    app(CoursePublishing::class)->publish($course);
    app(CourseRecordWriter::class)->save($course, Content::class, ['is_free' => false], $pdf);
    expect($pdf->fresh()->pdf_path)->toBeNull();
    $this->get(assetUrl($course, 'pdf', $pdf->id))->assertNotFound();
});
test('the free video player includes other lessons and hides bottom navigation', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $video = Content::factory()->for($course)->freeVideo()->create();
    app(CoursePublishing::class)->publish($course);

    $this->get(courseUrl($course, 'aulas', $video->id))
        ->assertOk()
        ->assertSee('data-youtube-lesson-player', false)
        ->assertSee('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false)
        ->assertSee('Você está nesta aula')
        ->assertDontSee('<nav class="bottom-navigation"', false);
});
test('the free Vimeo lesson uses the native embed', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $video = Content::factory()->for($course)->freeVideo()->create(['video_url' => 'https://vimeo.com/123456/abc123']);
    app(CoursePublishing::class)->publish($course);

    $this->get(courseUrl($course, 'aulas', $video->id))
        ->assertOk()
        ->assertSee('src="https://player.vimeo.com/video/123456?dnt=1&amp;h=abc123"', false)
        ->assertDontSee('data-youtube-lesson-player', false);
});
test('the admin preview uses the YouTube player for a free lesson on a draft course', function (): void {
    [$course] = managedCourse();
    $video = Content::factory()->for($course)->freeVideo()->create();

    $this->get(route('preview.course', ['course' => $course, 'tab' => 'aulas', 'content' => $video->id]))
        ->assertOk()
        ->assertSee('data-youtube-lesson-player', false)
        ->assertSee('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false);
});
test('an asset from another course cannot be accessed through the current course', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $other = Content::factory()->freePdf()->create();
    $this->get(assetUrl($course, 'pdf', $other->id))->assertNotFound();
});
test('only authorized administrators can preview drafts and checkout links stay disabled', function (): void {
    [$course,$admin] = managedCourse();
    $course->school->update(['meta_pixel_id' => '123456789']);
    $plan = Plan::factory()->for($course)->active()->create();
    $this->get(route('preview.course', ['course' => $course, 'tab' => 'planos']))->assertOk()->assertSee('Compra desabilitada na prévia')->assertDontSee($plan->checkout_url, false)->assertDontSee('name="meta-pixel-id"', false)->assertDontSee('data-meta-pixel-plan-id', false);
    $otherAdmin = User::factory()->create();
    $otherAdmin->schools()->attach(School::factory()->create());
    $this->actingAs($otherAdmin);
    $this->get(route('preview.course', ['course' => $course, 'tab' => 'planos']))->assertNotFound();
});
test('a course Pixel ID does not activate the Meta Pixel when its school has no ID', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['meta_pixel_id' => '123456789']);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $this->get(courseUrl($course, 'planos'))->assertOk()->assertDontSee('name="meta-pixel-id"', false)->assertDontSee('data-meta-pixel-plan-id', false);
});

test('public course pages use only their school Meta Pixel and mark working checkout links', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['meta_pixel_id' => '123456789']);
    $course->update(['meta_pixel_id' => '333333333']);
    $plan = Plan::factory()->for($course)->active()->create(['checkout_url' => 'https://checkout.example.test/plan?offer=1#buy']);
    $unavailable = Plan::factory()->for($course)->active()->create(['checkout_url' => null]);
    app(CoursePublishing::class)->publish($course);

    $otherSchool = School::factory()->create(['meta_pixel_id' => '987654321']);
    $otherCourse = Course::factory()->for($otherSchool)->create();
    Plan::factory()->for($otherCourse)->active()->create();
    app(CoursePublishing::class)->publish($otherCourse);

    $this->get(courseUrl($course))->assertRedirect(courseUrl($course, 'planos'))->assertDontSee('name="meta-pixel-id"', false);
    $this->get(courseUrl($course, 'planos'))->assertOk()
        ->assertSee('name="meta-pixel-id" content="123456789"', false)
        ->assertSee('data-course-id="'.$course->id.'"', false)
        ->assertSee('href="'.$plan->checkout_url.'"', false)
        ->assertSee('data-meta-pixel-plan-id="'.$plan->id.'"', false)
        ->assertDontSee('data-meta-pixel-plan-id="'.$unavailable->id.'"', false)
        ->assertDontSee('333333333', false)
        ->assertDontSee('987654321', false);
    $this->get(courseUrl($otherCourse, 'planos'))->assertOk()
        ->assertSee('name="meta-pixel-id" content="987654321"', false)
        ->assertDontSee('123456789', false);
});

test('the PDF and lesson readers include the school Pixel without a course view', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['meta_pixel_id' => '123456789']);
    $pdf = Content::factory()->for($course)->freePdf()->create();
    $video = Content::factory()->for($course)->freeVideo()->create();
    app(CoursePublishing::class)->publish($course);

    foreach ([courseUrl($course, 'apostilas', $pdf->id), courseUrl($course, 'aulas', $video->id)] as $url) {
        $this->get($url)->assertOk()->assertSee('name="meta-pixel-id" content="123456789"', false)->assertDontSee('data-course-id=', false);
    }
});

test('light brand colors retain readable text and accessible derived ink', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['primary_color' => '#FFFFFF', 'cta_color' => '#FFFFFF']);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $this->get(courseUrl($course, 'planos'))->assertOk()
        ->assertSee('--school-primary: #FFFFFF', false)
        ->assertSee('--school-primary-ink: #6C6C6C', false)
        ->assertSee('--school-cta-ink: #6C6C6C', false)
        ->assertSee('--cta-foreground: #000000', false)
        ->assertSee('text-cta-ink', false);
});
