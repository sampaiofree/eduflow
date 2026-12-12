<?php

use App\Models\Certificate;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseData;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

test('a certificate can belong to multiple plans and highlights matching offers', function (string $planLayout): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $coverPath = app(CourseFiles::class)->store(UploadedFile::fake()->image('capa.png'), $course, 'covers');
    $course->update([
        'title' => 'Curso de Gestão',
        'description' => 'Descrição pública do curso de gestão.',
        'cover_path' => $coverPath,
        'default_home_variant' => 'comercial',
    ]);
    $one = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'sort_order' => 1]);
    $two = Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'sort_order' => 2]);
    $three = Plan::factory()->for($course)->active()->create(['name' => 'Básico', 'sort_order' => 3]);
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $certificate = app(CourseRecordWriter::class)->save($course, Certificate::class, ['title' => 'Formação Administrativa', 'hours' => 40, 'model_image_path' => $path, 'description' => 'Certificado digital', 'requirements' => 'Concluir a formação externa.', 'status' => 'published', 'plan_ids' => [$one->id, $two->id]]);
    $course->school->update([
        'name' => 'Escola Modelo',
        'whatsapp' => '5511999999999',
        'default_plan_variant' => $planLayout,
    ]);
    app(CoursePublishing::class)->publish($course);
    $routeParameters = ['school' => $course->school->slug, 'course' => $course->slug];
    $plansUrl = route('public.course', $routeParameters + ['tab' => 'planos', 'certificado' => $certificate->id]);

    $publicCertificates = $this->get(route('public.course', $routeParameters + ['tab' => 'certificados']))->assertOk()
        ->assertSee('href="'.e($plansUrl.'#plano-'.$one->id).'"', false)
        ->assertSee('data-certificate-layout="unico"', false)
        ->assertSee('aria-label="Seções do curso"', false)
        ->assertDontSee('aria-label="Oferta do curso"', false);

    $response = $this->get($plansUrl);
    $response->assertOk()->assertSee('Formação Administrativa')->assertSee('Profissional')->assertSee('Completo')->assertSee('Básico')->assertSee('Inclui o certificado selecionado');
    expect(substr_count($response->getContent(), 'data-matching-plan'))->toBe(2);

    $alternateLayout = 'lado-a-lado';
    $previewUrl = route('preview.course', ['course' => $course, 'tab' => 'certificados', 'certificados' => $alternateLayout]);
    $previewPlansUrl = route('preview.course', ['course' => $course, 'tab' => 'planos', 'inicio' => 'comercial', 'planos' => $planLayout, 'certificado' => $certificate->id]);
    $previewCertificates = $this->get($previewUrl)->assertOk()
        ->assertSee('data-certificate-layout="unico"', false)
        ->assertSee('href="'.e($previewPlansUrl.'#plano-'.$one->id).'"', false);

    foreach ([$publicCertificates, $previewCertificates] as $certificates) {
        $certificates->assertSeeText(['Formação Administrativa', '40 horas'])
            ->assertSee('alt="Modelo ilustrativo de Formação Administrativa"', false)
            ->assertDontSee('course-hero-image', false)
            ->assertDontSee('aria-label="Imagem anterior"', false)
            ->assertSeeText('Concluir a formação externa.')
            ->assertDontSeeText(['Certificado digital', 'Ver todos os planos', 'Ver conteúdo do certificado'])
            ->assertDontSeeText(['Modelo ilustrativo ·', 'Como obter'])
            ->assertDontSeeText($course->description);

        $document = new DOMDocument;
        $document->loadHTML($certificates->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//h1'))->toHaveCount(1);
        expect($xpath->query('//h1')->item(0)->textContent)->toBe('Escolha o seu certificado');
        expect($xpath->query('//main//h1[@id="section-title"]')->item(0)->textContent)->toBe('Escolha o seu certificado');
        expect($xpath->query('//main')->item(0)->textContent)
            ->toContain($course->title)
            ->not->toContain('Escola Modelo');
        $headingClass = $xpath->evaluate('string(//main//*[@id="section-title"]/../@class)');
        expect(str_contains($headingClass, 'bg-brand/7'))->toBe($planLayout === 'compactos');
        expect($xpath->evaluate('string(//a[contains(@aria-label, "pelo WhatsApp")]/@href)'))->toBe('https://wa.me/5511999999999');
    }

    foreach (['certificados', 'planos'] as $tab) {
        $minimalUrl = route('public.course', $routeParameters + ['tab' => $tab, 'inicio' => 'minimalista']);
        $this->get($minimalUrl)->assertOk()->assertDontSee('course-hero-image', false)->assertDontSeeText($course->description);
    }

    $this->get($previewPlansUrl)->assertOk()->assertSee('Inclui o certificado selecionado')->assertDontSee($one->checkout_url, false);
    $publicCertificates->assertDontSeeText(['Certificados · Grade', 'Certificados · Lado a lado']);
})->with([
    'certificate grid and full plans' => ['completos'],
    'side-by-side certificates and compact plans' => ['compactos'],
]);

test('compact plans show their certificates with benefits collapsed', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['default_plan_variant' => 'compactos']);
    $combined = Plan::factory()->for($course)->active()->create(['benefits' => ['Materiais complementares']]);
    $certificateOnly = Plan::factory()->for($course)->active()->create(['benefits' => []]);
    $withoutCertificate = Plan::factory()->for($course)->active()->create(['benefits' => [], 'subtitle' => 'Acesso às aulas']);
    $files = app(CourseFiles::class);
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Certificate::class, [
        'title' => 'Formação Administrativa', 'hours' => 40, 'requirements' => 'Concluir o curso.', 'status' => 'published',
        'model_image_path' => $files->store(UploadedFile::fake()->image('administracao.png'), $course, 'certificates'),
        'plan_ids' => [$combined->id, $certificateOnly->id],
    ]);
    $writer->save($course, Certificate::class, [
        'title' => 'Informática', 'hours' => 20, 'requirements' => 'Concluir o curso.', 'status' => 'published',
        'model_image_path' => $files->store(UploadedFile::fake()->image('informatica.png'), $course, 'certificates'),
        'plan_ids' => [$combined->id],
    ]);
    app(CoursePublishing::class)->publish($course);

    $publicUrl = route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']);
    $previewUrl = route('preview.course', ['course' => $course, 'tab' => 'planos']);
    foreach ([$publicUrl, $previewUrl] as $url) {
        $response = $this->get($url)->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $combinedCard = '//article[@id="plano-'.$combined->id.'"]';
        $certificateOnlyCard = '//article[@id="plano-'.$certificateOnly->id.'"]';
        $withoutCertificateCard = '//article[@id="plano-'.$withoutCertificate->id.'"]';

        expect($xpath->evaluate('normalize-space('.$combinedCard.'//dd[@data-plan-content-type="certificate"])'))->toBe('40h');
        expect($xpath->query($combinedCard.'//dd[@data-plan-content-type="certificate"][ancestor::details]'))->toHaveCount(0);
        expect($xpath->query($combinedCard.'//details[not(@open)]//li'))->toHaveCount(1);
        expect($xpath->evaluate('normalize-space('.$combinedCard.'//details//li)'))->toBe('Materiais complementares');
        expect($xpath->evaluate('normalize-space('.$certificateOnlyCard.'//dd[@data-plan-content-type="certificate"])'))->toBe('40h');
        expect($xpath->query($certificateOnlyCard.'//details'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//ul'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//details'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//p[normalize-space(.)="Acesso às aulas"]'))->toHaveCount(1);
    }
});

test('the public showcase offers every certificate image in a carousel', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $images = collect(['Frente', 'Verso', null])->map(fn (?string $label): array => [
        'path' => app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates'),
        'label' => $label,
    ])->all();
    $certificate = app(CourseRecordWriter::class)->save($course, Certificate::class, [
        'title' => 'Formação', 'hours' => 40, 'model_images' => $images, 'requirements' => 'Concluir o curso.',
        'status' => 'published', 'plan_ids' => [$plan->id],
    ]);
    app(CoursePublishing::class)->publish($course);
    $publicParameters = ['school' => $course->school->slug, 'course' => $course->slug];
    $previewParameters = ['course' => $course];

    foreach (['public' => $publicParameters, 'preview' => $previewParameters] as $scope => $parameters) {
        $secondImageUrl = route($scope.'.asset', $parameters + ['kind' => 'certificate', 'id' => $certificate->id, 'imagem' => 2]);
        $response = $this->get(route($scope.'.course', $parameters + ['tab' => 'certificados']))->assertOk()
            ->assertSee('alt="Frente de Formação"', false)
            ->assertSee(['aria-roledescription="carrossel"', e($secondImageUrl)], false)
            ->assertDontSee(['aria-label="Exibir Frente"', 'aria-label="Exibir Verso"'], false)
            ->assertDontSee(['aria-label="Imagem anterior"', 'aria-label="Próxima imagem"', 'Imagem 1 de 3'], false)
            ->assertDontSeeText('Modelo ilustrativo do certificado');
        $document = HTMLDocument::createFromString($response->getContent());
        expect($document->querySelectorAll('img[data-full][loading="eager"][fetchpriority="high"]'))->toHaveCount(1);
        expect($document->querySelectorAll('img[data-full][loading="lazy"]'))->toHaveCount(2);
        expect($document->querySelectorAll('[aria-roledescription="carrossel"] img'))->toHaveCount(3);
        expect($document->querySelectorAll('[aria-roledescription="carrossel"] [x-show*="activeImage"]'))->toHaveCount(0);
    }

    $this->get(route('preview.course', $previewParameters + ['tab' => 'certificados', 'certificados' => 'lado-a-lado']))->assertOk()
        ->assertSee('alt="Frente de Formação"', false)
        ->assertSee(['imagem=2', 'Verso'], false)
        ->assertDontSee('aria-label="Próxima imagem"', false);
});

test('additional certificate images use the same access rules as the cover', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $files = app(CourseFiles::class);
    $front = $files->store(UploadedFile::fake()->image('frente.png'), $course, 'certificates');
    $back = $files->store(UploadedFile::fake()->image('verso.png'), $course, 'certificates');
    $certificate = app(CourseRecordWriter::class)->save($course, Certificate::class, [
        'title' => 'Formação', 'hours' => 40, 'model_images' => [['path' => $front], ['path' => $back]],
        'requirements' => 'Concluir o curso.', 'status' => 'published', 'plan_ids' => [$plan->id],
    ]);
    app(CoursePublishing::class)->publish($course);
    $assetParameters = ['kind' => 'certificate', 'id' => $certificate->id];
    $publicParameters = ['school' => $course->school->slug, 'course' => $course->slug] + $assetParameters;
    $previewBack = route('preview.asset', ['course' => $course, 'imagem' => 2] + $assetParameters);

    $disk = schoolMediaDisk($course);
    $this->get(route('public.asset', $publicParameters))->assertRedirect($disk->temporaryUrl($front, now()->addMinutes(10), ['ResponseCacheControl' => 'private, no-store']));
    $publicBack = route('public.asset', $publicParameters + ['imagem' => 2]);
    $this->get($publicBack)->assertRedirect($disk->temporaryUrl($back, now()->addMinutes(10), ['ResponseCacheControl' => 'private, no-store']));
    foreach ([0, 3, [2], 'invalid'] as $position) {
        $this->get(route('public.asset', $publicParameters + ['imagem' => $position]))->assertNotFound();
    }

    $origin = 'https://media.example.test';
    $course->school->storageSetting()->update(['public_url' => $origin]);
    $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'certificados']))
        ->assertOk()->assertSee(['src="'.$origin.'/'.$front.'"', 'data-full="'.$origin.'/'.$front.'"'], false)
        ->assertSee('data-full="'.$origin.'/'.$back.'"', false);

    $certificate->update(['status' => 'draft']);
    $this->get($publicBack)->assertNotFound();
    $this->get($previewBack)->assertRedirect();
    $outsideAdmin = User::factory()->create();
    $outsideAdmin->schools()->attach(School::factory()->create());
    $this->actingAs($outsideAdmin)->get($previewBack)->assertNotFound();
});

test('a published certificate cannot lose its last image', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $writer = app(CourseRecordWriter::class);
    $certificate = $writer->save($course, Certificate::class, [
        'title' => 'Formação', 'hours' => 40, 'model_image_path' => $path, 'requirements' => 'Concluir o curso.',
        'status' => 'published', 'plan_ids' => [$plan->id],
    ]);

    expect(fn () => $writer->save($course, Certificate::class, ['model_images' => []], $certificate))
        ->toThrow(ValidationException::class, 'Informe pelo menos uma imagem');
    expect($certificate->fresh()->model_image_path)->toBe($path);
});
test('deactivating the last associated plan hides the certificate while other offers remain', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    Plan::factory()->for($course)->active()->create();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    $certificate = app(CourseRecordWriter::class)->save($course, Certificate::class, ['title' => 'Certificação', 'hours' => 40, 'model_image_path' => $path, 'requirements' => 'Concluir o curso.', 'status' => 'published', 'plan_ids' => [$plan->id]]);
    app(CoursePublishing::class)->publish($course);
    app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $plan);
    $data = app(CourseData::class)->get($course->fresh());
    expect($data['certificates'])->toHaveCount(0);
    expect($data['tabs'])->not->toHaveKey('certificados');
    $this->get(route('preview.course', ['course' => $course, 'tab' => 'certificados']))->assertOk()
        ->assertSee('>Certificados</h1>', false)
        ->assertSeeText('Vincule um certificado a um plano ativo para conferir este layout.')
        ->assertDontSeeText('Quero meu certificado');
    $this->get(route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug, 'kind' => 'certificate', 'id' => $certificate->id]))->assertNotFound();
});
test('a certificate cannot be published without an active associated plan', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    expect(fn () => app(CourseRecordWriter::class)->save($course, Certificate::class, ['title' => 'Certificação', 'hours' => 40, 'model_image_path' => $path, 'requirements' => 'Concluir o curso.', 'status' => 'published', 'plan_ids' => []]))->toThrow(ValidationException::class);
    expect($course->certificates()->count())->toBe(0);
});
test('a certificate only offer uses the same plans and link flow', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Certificado Digital', 'benefits' => []]);
    $path = app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates');
    app(CourseRecordWriter::class)->save($course, Certificate::class, ['title' => 'Formação gratuita', 'hours' => 40, 'model_image_path' => $path, 'requirements' => 'Concluir a formação gratuita.', 'status' => 'published', 'plan_ids' => [$plan->id]]);
    app(CoursePublishing::class)->publish($course);
    $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']))->assertOk()->assertSee('Certificado Digital')->assertSee(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]));
    $this->get(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]))->assertRedirect($plan->checkout_url);
});

test('certificate images stay in their gallery without a global image queue or draft certificates', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $writer = app(CourseRecordWriter::class);
    $data = [
        'title' => 'Modelo público',
        'hours' => 40,
        'model_images' => [['path' => UploadedFile::fake()->image('modelo.png', 1400, 1000)]],
        'requirements' => 'Concluir o curso.',
        'status' => 'published',
        'plan_ids' => [$plan->id],
    ];
    $public = $writer->save($course, Certificate::class, $data);
    $draft = $writer->save($course, Certificate::class, array_replace($data, [
        'title' => 'Modelo privado',
        'status' => 'draft',
        'model_images' => [['path' => UploadedFile::fake()->image('privado.png', 1400, 1000)]],
    ]));
    app(CoursePublishing::class)->publish($course);
    $params = ['school' => $course->school->slug, 'course' => $course->slug];
    $plans = $this->get(route('public.course', $params + ['tab' => 'planos']))->assertOk();
    $gallery = $this->get(route('public.course', $params + ['tab' => 'certificados']))->assertOk();

    expect(HTMLDocument::createFromString($plans->getContent())->querySelector('body')->hasAttribute('data-course-images'))->toBeFalse();
    $slides = HTMLDocument::createFromString($gallery->getContent())->querySelector('img[data-full]');
    $thumbnail = $slides->getAttribute('src');
    $full = $slides->getAttribute('data-full');
    $plans->assertDontSee([$thumbnail, $full], false);
    $gallery->assertDontSeeText($draft->title);
    expect($thumbnail)->toContain('/certificate/'.$public->id.'?tamanho=miniatura');
    $this->get($thumbnail)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, private');
    $this->get($full)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get(str_replace('/certificate/'.$public->id.'?', '/certificate/'.$draft->id.'?', $thumbnail))->assertNotFound();
    $public->update(['status' => 'draft']);
    $this->get($thumbnail)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
});
