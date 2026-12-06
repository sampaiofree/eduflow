<?php

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function presentationUrl(Course $course, string $tab = 'aulas', ?int $content = null): string
{
    return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $tab, 'content' => $content]);
}

function presentationDocument(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);

    return new DOMXPath($document);
}

test('the saved model controls the public course URL and explicit models still open with checkout', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Content::factory()->for($course)->freeVideo()->create();
    $plan = Plan::factory()->for($course)->active()->create();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path, 'description' => 'Descrição pública do curso']);
    $course->school->update(['whatsapp' => '5511999999999']);
    app(CoursePublishing::class)->publish($course);
    $homeUrl = route('public.course', ['school' => $course->school->slug, 'course' => $course->slug]);
    $lessonsUrl = presentationUrl($course);
    $plansUrl = presentationUrl($course, 'planos');

    $this->get($lessonsUrl)->assertOk()->assertSee('course-hero-image', false);

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['default_home_variant' => 'minimalista'])
        ->call('save')
        ->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'default_home_variant' => 'minimalista']);

    $previewUrl = route('preview.course', ['course' => $course, 'tab' => 'planos', 'inicio' => 'comercial']);
    $this->get($previewUrl)->assertOk()
        ->assertDontSee('course-hero-image', false)
        ->assertSee('Compra desabilitada na prévia')
        ->assertDontSee($plan->checkout_url, false);

    auth()->logout();
    $this->get($homeUrl)->assertRedirect($lessonsUrl);
    $this->get($lessonsUrl)->assertOk()->assertDontSee('course-hero-image', false)->assertDontSee('course-hero-card', false)->assertDontSee('<header', false)->assertSee($course->title);
    $this->get($lessonsUrl.'?inicio=outro')->assertOk()->assertDontSee('course-hero-image', false);
    $this->get($homeUrl.'?inicio%5B%5D=comercial')->assertRedirect($lessonsUrl);

    foreach (['comercial', 'minimalista'] as $variant) {
        $query = '?inicio='.$variant;
        $this->get($homeUrl.$query)->assertRedirect($lessonsUrl.$query);
        $lessons = $this->get($lessonsUrl.$query)->assertOk()->assertSee('href="'.$plansUrl.$query.'"', false);
        expect(str_contains($lessons->getContent(), 'course-hero-image'))->toBe($variant === 'comercial');

        $response = $this->get($plansUrl.$query)->assertOk()
            ->assertDontSee('course-hero-image', false)
            ->assertSee('href="'.route('public.checkout', [$course->school->slug, $course->slug, $plan->id]).'"', false);

        $xpath = presentationDocument($response->getContent());
        expect($xpath->query('//main//h1')->length)->toBe(1);
        expect($xpath->query('//main//h1')->item(0)?->textContent)->toBe('Escolha o plano para você');
        expect($xpath->query('//main')->item(0)->textContent)->toContain($plan->name)
            ->not->toContain($course->title)
            ->not->toContain($course->description);
        expect($xpath->query('//main//a[contains(@aria-label, "pelo WhatsApp")]')->item(0)?->getAttribute('href'))->toBe('https://wa.me/5511999999999');
    }
});

test('the course editor rejects an unsupported public model', function (): void {
    [$course] = managedCourse();
    setAdminPanel();

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['default_home_variant' => 'outro'])
        ->call('save')
        ->assertHasFormErrors(['default_home_variant' => 'in']);

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'default_home_variant' => null]);
});

test('the course editor discourages browser autofill and preserves Meta settings when the token is blank', function (?string $pixelId, ?string $accessToken): void {
    [$course] = managedCourse();
    $course->update(['meta_pixel_id' => $pixelId, 'meta_access_token' => $accessToken]);
    setAdminPanel();

    $form = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->assertSchemaStateSet(['meta_pixel_id' => $pixelId, 'meta_access_token' => null])
        ->assertDontSee('saved-course-token');
    $inputs = presentationDocument($form->html());

    expect($inputs->query('//input[contains(@id, "meta_pixel_id")]')->item(0)?->getAttribute('autocomplete'))->toBe('off');
    expect($inputs->query('//input[contains(@id, "meta_access_token")]')->item(0)?->getAttribute('autocomplete'))->toBe('new-password');

    $form->fillForm(['description' => 'Dados atualizados'])->call('save')->assertHasNoFormErrors();

    expect($course->fresh()->meta_access_token)->toBe($accessToken);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'meta_pixel_id' => $pixelId, 'description' => 'Dados atualizados']);
})->with([
    'unconfigured tracking' => [null, null],
    'saved tracking settings' => ['123456789', 'saved-course-token'],
]);

test('the course editor can override the school plans and later inherit them again', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $course->school->update(['default_plan_variant' => 'compactos']);
    $plan = Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $url = presentationUrl($course, 'planos');

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['default_plan_variant' => 'completos', 'default_certificate_variant' => 'lado-a-lado'])
        ->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'default_plan_variant' => 'completos', 'default_certificate_variant' => 'lado-a-lado']);
    $this->get($url.'?planos=compactos')->assertOk()->assertDontSee('Ver benefícios');

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['default_plan_variant' => null])->call('save')->assertHasNoFormErrors();
    $this->get($url)->assertOk()->assertSee('Ver benefícios')->assertSee('href="'.route('public.checkout', [$course->school->slug, $course->slug, $plan->id]).'"', false);

    $previewUrl = route('preview.course', ['course' => $course, 'tab' => 'planos']);
    $this->get($previewUrl)->assertOk()->assertSee('Ver benefícios')->assertDontSee($plan->checkout_url, false);
    $this->get($previewUrl.'?planos=completos')->assertOk()->assertDontSee('Ver benefícios');
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'default_plan_variant' => null]);
});

test('the minimal home uses the school logo above the title and falls back to the name', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    $course->school->update(['default_home_variant' => 'minimalista']);
    app(CoursePublishing::class)->publish($course);
    $url = presentationUrl($course);
    $this->get($url)->assertOk()->assertSeeInOrder([$course->school->name, $course->title])->assertDontSee('assets.example.test', false);

    $path = 'schools/'.$course->school_id.'/brand/logo.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->school->update(['logo_path' => $path]);
    $logoUrl = cdnUrl($path);

    $response = $this->get($url)->assertOk();
    $xpath = presentationDocument($response->getContent());
    $logo = $xpath->query('//main//h1/parent::div/preceding-sibling::div//img')->item(0);
    expect($logo?->getAttribute('src'))->toBe($logoUrl)
        ->and($logo?->getAttribute('alt'))->toBe($course->school->name);
    schoolMediaDisk($course)->assertExists($path);
    $this->get($url.'?inicio=comercial')->assertOk()->assertDontSee($logoUrl, false);
});

test('course creation saves optional commercial bar texts', function (): void {
    [$existing] = managedCourse();
    setAdminPanel();
    Livewire::test(CreateCourse::class)->fillForm([
        'title' => 'Novo curso', 'slug' => 'novo-curso',
        'bar_headline' => 'Comece sua carreira', 'bar_button_text' => 'Conhecer opções',
    ])->call('create')->assertHasNoFormErrors();

    $this->assertDatabaseHas('courses', ['school_id' => $existing->school_id, 'slug' => 'novo-curso', 'bar_headline' => 'Comece sua carreira', 'bar_button_text' => 'Conhecer opções']);
});

test('the course editor trims texts and clearing them restores public defaults', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    Content::factory()->for($course)->freeVideo()->create();
    Plan::factory()->for($course)->active()->create(['price_cents' => 990]);
    app(CoursePublishing::class)->publish($course);

    Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm([
        'bar_headline' => '  Comece hoje  ', 'bar_button_text' => '  Quero aprender  ',
    ])->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'bar_headline' => 'Comece hoje', 'bar_button_text' => 'Quero aprender']);
    $this->get(presentationUrl($course))->assertOk()->assertSee('Comece hoje')->assertSee('Quero aprender');

    Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm([
        'bar_headline' => '   ', 'bar_button_text' => '',
    ])->call('save')->assertHasNoFormErrors();
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'bar_headline' => null, 'bar_button_text' => null]);
    $this->get(presentationUrl($course))->assertOk()->assertSee('Invista no seu futuro')->assertSee('Ver planos')->assertSee('R$ 9,90');
});

test('the editor rejects bar texts above their limits without changing the course', function (): void {
    [$course] = managedCourse();
    setAdminPanel();
    Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm([
        'bar_headline' => str_repeat('á', 81), 'bar_button_text' => str_repeat('á', 33),
    ])->call('save')->assertHasFormErrors(['bar_headline' => 'max', 'bar_button_text' => 'max']);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'bar_headline' => null, 'bar_button_text' => null]);
});

test('commercial texts accept the exact character limits and survive course duplication', function (): void {
    [$course] = managedCourse();
    $headline = str_repeat('á', 80);
    $button = str_repeat('ç', 32);
    app(CourseRecordWriter::class)->updateCourse($course, ['bar_headline' => $headline, 'bar_button_text' => $button]);
    $copy = app(CourseDuplication::class)->duplicate($course);
    $this->assertDatabaseHas('courses', ['id' => $copy->id, 'bar_headline' => $headline, 'bar_button_text' => $button, 'status' => 'draft']);
});

test('non form writes also validate commercial text length and type', function (string $field, mixed $value, string $rule): void {
    [$course] = managedCourse();
    try {
        app(CourseRecordWriter::class)->updateCourse($course, [$field => $value]);
        $this->fail('Invalid commercial text was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors()[$field])->toBe([trans('validation.'.$rule, ['attribute' => $field === 'bar_headline' ? 'chamada acima do preço' : 'texto do botão', 'max' => $field === 'bar_headline' ? 80 : 32])]);
    }
    $this->assertDatabaseHas('courses', ['id' => $course->id, $field => null]);
})->with([
    'headline length' => ['bar_headline', str_repeat('a', 81), 'max.string'],
    'button length' => ['bar_button_text', str_repeat('a', 33), 'max.string'],
    'headline type' => ['bar_headline', ['invalid'], 'string'],
    'button type' => ['bar_button_text', ['invalid'], 'string'],
]);

test('another school administrator cannot change commercial texts', function (): void {
    [$course] = managedCourse();
    $this->actingAs(User::factory()->create());
    expect(fn () => app(CourseRecordWriter::class)->updateCourse($course, ['bar_headline' => 'Alterado']))->toThrow(AuthorizationException::class);
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'bar_headline' => null]);
});

test('the bar escapes custom text and keeps selected price and the plans destination', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    Plan::factory()->for($course)->active()->create(['price_cents' => 990, 'sort_order' => 1]);
    $selected = Plan::factory()->for($course)->active()->create(['name' => 'Nome interno do plano', 'price_cents' => 2490, 'sort_order' => 2]);
    $course->update(['bar_plan_id' => $selected->id, 'bar_headline' => '<script>alert(1)</script>', 'bar_button_text' => '<b>Quero aprender</b>']);
    app(CoursePublishing::class)->publish($course);
    $response = $this->get(presentationUrl($course))->assertOk()
        ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('<b>Quero aprender</b>')->assertDontSee('<b>Quero aprender</b>', false);
    $xpath = presentationDocument($response->getContent());
    $bar = $xpath->query('//aside[@aria-label="Oferta do curso"]')->item(0);
    expect($bar->textContent)->toContain('R$ 24,90')->not->toContain('Nome interno do plano');
    expect($xpath->query('.//a', $bar)->item(0)->getAttribute('href'))->toBe(presentationUrl($course, 'planos'));

    app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $selected);
    $this->get(presentationUrl($course))->assertOk()->assertSee('R$ 9,90')->assertDontSee('R$ 24,90');
    $this->get(presentationUrl($course, 'planos'))->assertOk()->assertDontSee('aria-label="Oferta do curso"', false);
});

test('the bar is absent without active plans and remains available in both readers', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $video = Content::factory()->for($course)->freeVideo()->create();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    app(CoursePublishing::class)->publish($course);
    $this->get(presentationUrl($course))->assertOk()->assertDontSee('aria-label="Oferta do curso"', false);
    Plan::factory()->for($course)->active()->create();
    $this->get(presentationUrl($course, 'aulas', $video->id))->assertOk()->assertSee('Invista no seu futuro')->assertDontSee('class="bottom-navigation"', false);
    $this->get(presentationUrl($course, 'apostilas', $pdf->id))->assertOk()->assertSee('Invista no seu futuro')->assertDontSee('class="bottom-navigation"', false);
});

test('the commercial banner has a card with the course details and WhatsApp support', function (string $tab, string $contentState, bool $preview): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['whatsapp' => '5511999999999']);
    Content::factory()->for($course)->{$contentState}()->create();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path, 'description' => 'Descrição pública do curso']);
    $url = $preview
        ? route('preview.course', ['course' => $course, 'tab' => $tab, 'inicio' => 'comercial'])
        : presentationUrl($course, $tab).'?inicio=comercial';
    $assetUrl = cdnUrl($path);
    if (! $preview) {
        app(CoursePublishing::class)->publish($course);
    }

    $response = $this->get($url)->assertOk()->assertDontSee('<header', false);
    $xpath = presentationDocument($response->getContent());
    $card = '//main/div[contains(@class, "course-hero-card")]';

    $cover = $xpath->query('//main/preceding-sibling::div[1][contains(@class, "course-hero-frame")]//img')->item(0);
    expect(strtok($cover?->getAttribute('src') ?? '', '?'))->toBe($assetUrl);
    expect($cover?->getAttribute('fetchpriority'))->toBe('high');
    expect($xpath->query('//h1')->length)->toBe(1);
    expect($xpath->query($card.'//h1')->item(0)?->textContent)->toBe($course->title);
    expect($xpath->query($card)->item(0)?->textContent)->toContain($course->description)->not->toContain($course->school->name);
    expect($xpath->query($card.'//a[contains(@aria-label, "pelo WhatsApp")]')->item(0)?->getAttribute('href'))->toBe('https://wa.me/5511999999999');
    expect($xpath->query($card.'//p[span[@id="course-description"]]//button[@aria-controls="course-description"]')->item(0)?->textContent)->toBe('Ler mais');
    expect($xpath->query('//nav[@aria-label="Seções do curso"]')->length)->toBe(1);
})->with([
    'public lessons' => ['aulas', 'freeVideo', false],
    'public handouts' => ['apostilas', 'freePdf', false],
    'preview lessons' => ['aulas', 'freeVideo', true],
    'preview handouts' => ['apostilas', 'freePdf', true],
]);

test('a commercial course without a cover starts with its title and omits unconfigured support', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(presentationUrl($course).'?inicio=comercial')->assertOk()
        ->assertDontSee('course-hero-image', false)->assertDontSee('course-hero-card', false)->assertDontSee('<header', false)->assertDontSee('pelo WhatsApp');

    $xpath = presentationDocument($response->getContent());
    expect($xpath->query('//main//h1')->item(0)?->textContent)->toBe($course->title);
    expect($xpath->query('//main')->item(0)?->textContent)->not->toContain($course->school->name);
});

test('the public cover shares one immutable CDN URL across course sections', function (): void {
    $this->freezeTime();
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->freePdf()->create();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    $disk = schoolMediaDisk($course);
    $disk->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path]);
    app(CoursePublishing::class)->publish($course);

    $coverUrl = function (string $tab) use ($course): string {
        $html = $this->get(presentationUrl($course, $tab).'?inicio=comercial')->assertOk()->getContent();

        return presentationDocument($html)->evaluate('string(//img[@class="course-hero-image"]/@src)');
    };
    $url = $coverUrl('aulas');
    expect($coverUrl('apostilas'))->toBe($url);
    $apostilas = presentationDocument($this->get(presentationUrl($course, 'apostilas').'?inicio=comercial')->assertOk()->getContent());
    expect($apostilas->query('//section[@data-list-tab="apostilas" and not(@hidden)]'))->toHaveCount(1)
        ->and($apostilas->query('//section[@data-list-tab="aulas" and @hidden]'))->toHaveCount(1);
    expect($url)->toBe(cdnUrl($path));
    $this->get(route('preview.course', ['course' => $course, 'tab' => 'aulas']).'?inicio=comercial')->assertSee($url, false);

    $newPath = str_replace('banner.png', 'new-banner.png', $path);
    $disk->copy($path, $newPath);
    $course->update(['cover_path' => $newPath]);
    expect($coverUrl('aulas'))->toBe(cdnUrl($newPath))->not->toBe($url);
    $disk->assertExists([$path, $newPath]);

    app(CoursePublishing::class)->changeStatus($course->fresh(), 'draft');
    $this->get(presentationUrl($course, 'aulas'))->assertNotFound();
    $disk->assertExists($newPath);
});

test('rendering a course cover requires no storage request', function (): void {
    $storage = fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path]);
    app(CoursePublishing::class)->publish($course);
    $unavailable = Mockery::mock(FilesystemAdapter::class);
    $storage->replaceDisk($storage->requireSettings($course->school_id), $unavailable);

    $this->get(presentationUrl($course, 'aulas').'?inicio=comercial')->assertOk()->assertSee(cdnUrl($path), false);
});

test('the video player returns to its course section without displaying the cover', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $item = Content::factory()->for($course)->freeVideo()->create();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path]);
    app(CoursePublishing::class)->publish($course);

    $response = $this->get(presentationUrl($course, 'aulas', $item->id).'?inicio=comercial')->assertOk()
        ->assertDontSee('course-hero-image', false)->assertSee($item->title);

    $xpath = presentationDocument($response->getContent());
    expect($xpath->query('//header//a[@aria-label="Voltar à lista"]')->item(0)?->getAttribute('href'))
        ->toBe(presentationUrl($course, 'aulas').'?inicio=comercial');
});

test('the PDF reader shows only the fixed commercial footer when an offer exists', function (bool $preview): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $pdf = Content::factory()->for($course)->freePdf()->create();
    app(CoursePublishing::class)->publish($course);
    $url = $preview
        ? route('preview.course', ['course' => $course, 'tab' => 'apostilas', 'content' => $pdf->id])
        : presentationUrl($course, 'apostilas', $pdf->id);

    $this->get($url)->assertOk()->assertSee($pdf->title)->assertDontSee(['site-header', 'Voltar à lista', 'course-hero-image', 'Oferta do curso'], false);
    Plan::factory()->for($course)->active()->create();

    $response = $this->get($url)->assertOk()->assertSee($pdf->title)->assertDontSee(['site-header', 'Voltar à lista', 'course-hero-image', 'bottom-navigation'], false);
    expect(presentationDocument($response->getContent())->query('//div[@class="site-footer"]/aside[@aria-label="Oferta do curso"]/div/a'))->toHaveCount(1);
})->with(['public' => false, 'preview' => true]);

test('the course editor previews the saved CDN cover and restricts its editor', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/banner.png';
    schoolMediaDisk($course)->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path]);
    setAdminPanel();

    $editor = Livewire::test(EditCourse::class, ['record' => $course->id]);
    $field = $editor->instance()->getSchemaComponent('form.cover_path');
    $files = $field->getUploadedFiles();
    $file = array_values($files)[0];
    $url = cdnUrl($path);
    $thumbnail = presentationDocument($editor->html())->query('//img[@alt="Capa salva do curso"]')->item(0);

    expect($thumbnail?->getAttribute('src'))->toBe($url);
    expect($field->isPreviewable())->toBeTrue()
        ->and($file['url'])->toBe($url)
        ->and($file['type'])->toBe('image/png');
    schoolMediaDisk($course)->assertExists($path);

    $otherAdmin = User::factory()->create();
    $otherAdmin->schools()->attach(School::factory()->create());
    $this->actingAs($otherAdmin)->get(CourseResource::getUrl('edit', ['record' => $course]))->assertNotFound();
    auth()->logout();
    $this->get(CourseResource::getUrl('edit', ['record' => $course]))->assertRedirect();
});

test('the course editor replaces and removes the cover', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    setAdminPanel();
    $image = file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png'));

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->assertDontSee('alt="Capa salva do curso"', false)
        ->fillForm(['cover_path' => UploadedFile::fake()->createWithContent('capa.png', $image)])
        ->call('save')->assertHasNoFormErrors()
        ->assertSee('alt="Capa salva do curso"', false);

    $firstPath = $course->fresh()->cover_path;
    schoolMediaDisk($course)->assertExists($firstPath);
    $firstVariants = $course->fresh()->cover_variants['files'];
    expect(array_column($firstVariants, 'width'))->toBe([480, 960]);
    schoolMediaDisk($course)->assertExists(array_column($firstVariants, 'path'));
    expect($firstPath)->toBe($firstVariants[1]['path']);
    expect(schoolMediaDisk($course)->allFiles('schools/'.$course->school_id.'/courses/'.$course->id.'/covers'))->toHaveCount(2);

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['cover_path' => null])
        ->fillForm(['cover_path' => [UploadedFile::fake()->createWithContent('nova-capa.png', $image)]])
        ->call('save')->assertHasNoFormErrors();

    $newPath = $course->fresh()->cover_path;
    expect($newPath)->not->toBe($firstPath);
    expect(array_column($course->fresh()->cover_variants['files'], 'path'))->not->toBe(array_column($firstVariants, 'path'));
    schoolMediaDisk($course)->assertExists($newPath);

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['cover_path' => null])
        ->call('save')->assertHasNoFormErrors()
        ->assertDontSee('alt="Capa salva do curso"', false);

    expect($course->fresh()->cover_path)->toBeNull();
    expect($course->fresh()->cover_variants)->toBeNull();
});

test('existing covers are optimized once and rendered with responsive CDN URLs', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Content::factory()->for($course)->freeVideo()->create();
    $disk = schoolMediaDisk($course);
    $path = 'schools/'.$course->school_id.'/courses/'.$course->id.'/covers/existing.png';
    $disk->put($path, file_get_contents(database_path('seeders/fixtures/auxiliar-administrativo/cover.png')));
    $course->update(['cover_path' => $path]);
    app(CoursePublishing::class)->publish($course);

    $this->artisan('eduflow:optimize-covers', ['--course' => $course->id])->assertSuccessful();
    $variants = $course->fresh()->cover_variants['files'];
    expect(array_column($variants, 'width'))->toBe([480, 960]);
    foreach ($variants as $variant) {
        $image = getimagesizefromstring($disk->get($variant['path']));
        expect($image[0])->toBe($variant['width'])->and($image['mime'])->toBe('image/webp');
        expect($disk->size($variant['path']))->toBeLessThan($disk->size($path));
    }
    $this->artisan('eduflow:optimize-covers', ['--course' => $course->id])->assertSuccessful();
    expect($course->fresh()->cover_variants['files'])->toBe($variants);

    $html = $this->get(presentationUrl($course).'?inicio=comercial')->assertOk()->getContent();
    $document = presentationDocument($html);
    $sources = explode(', ', $document->evaluate('string(//picture/source/@srcset)'));
    expect($sources)->toHaveCount(2);
    [$smallUrl, $descriptor] = explode(' ', $sources[0]);
    expect($descriptor)->toBe('480w');
    expect($smallUrl)->toBe(cdnUrl($variants[0]['path']));
    $fallback = $document->evaluate('string(//picture/img/@src)');
    expect($fallback)->toBe(cdnUrl($course->fresh()->cover_path));

    app(CoursePublishing::class)->changeStatus($course->fresh(), 'draft');
    $this->get(presentationUrl($course))->assertNotFound();
    $disk->assertExists($variants[0]['path']);
});
