<?php

use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CertificateTemplateResolver;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\SchoolCertificateTemplateSettings;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

test('each certified plan highlights only its own offer', function (string $planLayout): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $coverPath = app(CourseFiles::class)->store(UploadedFile::fake()->image('capa.png'), $course, 'covers');
    $course->update([
        'title' => 'Curso de Gestão',
        'description' => 'Descrição pública do curso de gestão.',
        'cover_path' => $coverPath,
        'plans_layout' => $planLayout,
    ]);
    $one = Plan::factory()->for($course)->active()->create(['name' => 'Profissional', 'sort_order' => 1, 'certificate_hours' => 40]);
    Plan::factory()->for($course)->active()->create(['name' => 'Completo', 'sort_order' => 2, 'certificate_hours' => 80]);
    Plan::factory()->for($course)->active()->create(['name' => 'Básico', 'sort_order' => 3]);
    configureSchoolCertificate($course->school);
    $course->school->update([
        'name' => 'Escola Modelo',
        'whatsapp' => '5511999999999',
    ]);
    app(CoursePublishing::class)->publish($course);
    $routeParameters = ['school' => $course->school->slug, 'course' => $course->slug];
    $plansUrl = route('public.course', $routeParameters + ['tab' => 'planos', 'certificado' => $one->id]);

    $publicCertificates = $this->get(route('public.course', $routeParameters + ['tab' => 'certificados']))->assertOk()
        ->assertSee('href="'.e($plansUrl.'#plano-'.$one->id).'"', false)
        ->assertSee('data-certificate-layout="unico"', false)
        ->assertSee('aria-label="Seções do curso"', false)
        ->assertDontSee('aria-label="Oferta do curso"', false);

    $response = $this->get($plansUrl);
    $response->assertOk()->assertSee('Destacamos o plano')->assertSee('Profissional')->assertSee('Completo')->assertSee('Básico')->assertSee('Inclui o certificado selecionado');
    expect(substr_count($response->getContent(), 'data-matching-plan'))->toBe(1);

    $previewUrl = route('preview.course', ['course' => $course, 'tab' => 'certificados']);
    $previewPlansUrl = route('preview.course', ['course' => $course, 'tab' => 'planos', 'certificado' => $one->id]);
    $previewCertificates = $this->get($previewUrl)->assertOk()
        ->assertSee('data-certificate-layout="unico"', false)
        ->assertSee('href="'.e($previewPlansUrl.'#plano-'.$one->id).'"', false);

    foreach ([$publicCertificates, $previewCertificates] as $certificates) {
        $certificates->assertSeeText(['40 horas', '80 horas'])
            ->assertSee('alt="Modelo do certificado"', false)
            ->assertDontSee('course-hero-image', false)
            ->assertDontSee('aria-label="Imagem anterior"', false)
            ->assertSeeText('Cada aluno recebe um certificado por curso.')
            ->assertDontSeeText(['Certificado digital', 'Ver todos os planos', 'Ver conteúdo do certificado'])
            ->assertDontSeeText(['Modelo ilustrativo ·', 'Como obter'])
            ->assertDontSeeText($course->description);

        $document = new DOMDocument;
        $document->loadHTML($certificates->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//h1'))->toHaveCount(1);
        expect($xpath->query('//h1')->item(0)->textContent)->toBe('Conheça seu certificado');
        expect($xpath->query('//main//h1[@id="section-title"]')->item(0)->textContent)->toBe('Conheça seu certificado');
        expect($xpath->query('//main')->item(0)->textContent)
            ->toContain($course->title)
            ->not->toContain('Escola Modelo');
        expect($xpath->evaluate('string(//a[contains(@aria-label, "pelo WhatsApp")]/@href)'))->toBe('https://wa.me/5511999999999');
    }

    foreach (['certificados', 'planos'] as $tab) {
        $minimalUrl = route('public.course', $routeParameters + ['tab' => $tab, 'inicio' => 'minimalista']);
        $this->get($minimalUrl)->assertOk()->assertDontSee('course-hero-image', false)->assertDontSeeText($course->description);
    }

    $this->get($previewPlansUrl)->assertOk()->assertSee('Inclui o certificado selecionado')->assertDontSee($one->checkout_url, false);
    $publicCertificates->assertDontSeeText(['Certificados · Grade', 'Certificados · Lado a lado']);
})->with([
    'vertical plans' => ['vertical'],
    'carousel plans' => ['carousel'],
]);

test('certificate hours remain visible alongside the plan benefits', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['default_plan_variant' => 'compactos']);
    $combined = Plan::factory()->for($course)->active()->create(['benefits' => ['Materiais complementares']]);
    $certificateOnly = Plan::factory()->for($course)->active()->create(['benefits' => []]);
    $withoutCertificate = Plan::factory()->for($course)->active()->create(['benefits' => [], 'subtitle' => 'Acesso às aulas']);
    $combined->update(['certificate_hours' => 40]);
    $certificateOnly->update(['certificate_hours' => 40]);
    configureSchoolCertificate($course->school);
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
        expect($xpath->evaluate('normalize-space('.$combinedCard.'//li)'))->toBe('Materiais complementares');
        expect($xpath->evaluate('normalize-space('.$certificateOnlyCard.'//dd[@data-plan-content-type="certificate"])'))->toBe('40h');
        expect($xpath->query($certificateOnlyCard.'//details'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//ul'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//details'))->toHaveCount(0);
        expect($xpath->query($withoutCertificateCard.'//p[normalize-space(.)="Acesso às aulas"]'))->toHaveCount(1);
    }
});

test('public and administrative previews offer the front and back of the same school model', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school, true);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    app(CoursePublishing::class)->publish($course);

    foreach (['public' => ['school' => $school->slug, 'course' => $course->slug], 'preview' => ['course' => $course]] as $scope => $parameters) {
        $page = $this->get(route($scope.'.course', $parameters + ['tab' => 'certificados']))->assertOk()
            ->assertSeeText(['Frente', 'Verso', 'Verificação por QR Code'])
            ->assertDontSee([$school->certificate_template_front_path, $school->certificate_template_back_path], false);
        $document = HTMLDocument::createFromString($page->getContent());
        expect($document->querySelectorAll('[aria-label="Lado do certificado"] button'))->toHaveCount(2);
        foreach (['front', 'back'] as $side) {
            $url = route($scope.'.asset', $parameters + ['kind' => 'certificate', 'id' => $plan->id, 'side' => $side]);
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeaderMissing('Location');
        }
    }
});

test('certificate images are rendered for eligible plans only and private previews require authorization', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school, true);
    $school->storageSetting()->update(['public_url' => 'https://media.example.test']);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    app(CoursePublishing::class)->publish($course);
    $publicUrl = route('public.asset', [$school->slug, $course->slug, 'certificate', $plan->id]);
    $previewUrl = route('preview.asset', [$course, 'certificate', $plan->id]);

    $this->get($publicUrl.'?side=back')->assertOk()->assertHeaderMissing('Location');
    $this->get($previewUrl.'?side=back')->assertOk();
    foreach (['0', 'invalid', 'back%2Ffront'] as $invalid) {
        $this->get($publicUrl.'?side='.$invalid)->assertNotFound();
    }
    $outsideAdmin = User::factory()->hasAttached(School::factory()->create())->create();
    $this->actingAs($outsideAdmin)->get($previewUrl)->assertNotFound();
    $plan->update(['certificate_hours' => null]);
    $this->get($publicUrl)->assertNotFound();
});

test('a published course cannot lose its school template even with no certificate plan', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);
    $revision = app(CertificateTemplateResolver::class)->school($school)->revision();
    $original = $school->certificate_template_front_path;

    expect(fn () => app(SchoolCertificateTemplateSettings::class)->save($school, ['template_front_path' => null], $revision))
        ->toThrow(ValidationException::class);
    expect($school->refresh()->certificate_template_front_path)->toBe($original);
});

test('deactivating the last certified plan hides the public tab and its generated sample', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    Plan::factory()->for($course)->active()->create();
    app(CoursePublishing::class)->publish($course);

    app(CourseRecordWriter::class)->save($course, Plan::class, ['status' => 'inactive'], $plan);

    $this->get(route('preview.course', [$course, 'certificados']))->assertOk()
        ->assertSeeText('Informe a carga horária do certificado em um plano ativo para conferir esta página.');
    $this->get(route('public.course', [$course->school->slug, $course->slug, 'planos']))->assertOk()
        ->assertDontSee('data-course-tab="certificados"', false);
    $this->get(route('public.asset', [$course->school->slug, $course->slug, 'certificate', $plan->id]))->assertNotFound();
});

test('a certified plan cannot publish a course with an incomplete school model', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $school = configureSchoolCertificate($course->school);
    $school->certificate_layout_map = [];
    $school->save();

    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class, 'Configure o modelo de certificado');
    expect($course->refresh()->status)->toBe('draft');
});
test('a certificate only offer uses the same plans and link flow', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Certificado Digital', 'benefits' => []]);
    $plan->update(['certificate_hours' => 40]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $this->get(route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => 'planos']))->assertOk()->assertSee('Certificado Digital')->assertSee(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]));
    $this->get(route('public.checkout', [$course->school->slug, $course->slug, $plan->id]))->assertRedirect($plan->checkout_url);
});

test('single-sided previews load one model and never expose the school files or inactive offers', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $school = configureSchoolCertificate($course->school);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    $inactive = Plan::factory()->for($course)->create(['certificate_hours' => 120]);
    app(CoursePublishing::class)->publish($course);
    $asset = route('public.asset', [$school->slug, $course->slug, 'certificate', $plan->id]);

    $response = $this->get(route('public.course', [$school->slug, $course->slug, 'certificados']))
        ->assertOk()->assertSee($asset.'?side=front')->assertDontSeeText(['120 horas', 'Verso'])
        ->assertDontSee([$school->certificate_template_front_path, 'data-certificate-option="'.$inactive->id.'"'], false);

    $document = HTMLDocument::createFromString($response->getContent());
    expect($document->querySelectorAll('[data-certificate-group] img[src]'))->toHaveCount(1);
    expect($document->querySelectorAll('[data-certificate-group] [aria-label="Lado do certificado"]'))->toHaveCount(0);
    $this->get($asset.'?side=back')->assertNotFound();
});
