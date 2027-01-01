<?php

use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Factories\Sequence;

test('the school page links only its published courses and its own student login', function (): void {
    $school = School::factory()->create(['name' => 'Escola Horizonte', 'slug' => 'escola-horizonte']);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'title' => 'Pães & massas']);
    Content::factory()->for($course)->freeVideo()->create();
    Content::factory()->for($course)->create(['type' => 'video']);
    Course::factory()->for($school)->create(['title' => 'Em preparação']);
    Course::factory()->for($school)->create(['status' => 'archived', 'title' => 'Turma antiga']);
    Course::factory()->for($school)->create(['status' => 'published', 'licensing_import_pending' => true, 'title' => 'Em importação']);
    Course::factory()->create(['status' => 'published', 'title' => 'Outra escola']);

    $this->get('/escola-horizonte')->assertOk()
        ->assertSeeText([$school->name, $course->title, '1 aula'])
        ->assertSee(route('student.login', $school->slug))
        ->assertSee(route('public.course', [$school->slug, $course->slug]))
        ->assertDontSeeText(['Em preparação', 'Turma antiga', 'Em importação', 'Outra escola'])
        ->assertCookieMissing('eduflow_session');
});

test('an empty school still offers the student login', function (): void {
    $school = School::factory()->create();

    $this->get(route('public.school', $school->slug))->assertOk()
        ->assertSeeText('Nenhum curso disponível no momento')
        ->assertSee(route('student.login', $school->slug));
});

test('the public catalog preserves the course search across pages', function (): void {
    $school = School::factory()->create();
    Course::factory()->for($school)->count(13)->sequence(fn (Sequence $sequence): array => [
        'title' => sprintf('Pintura %02d', 13 - $sequence->index),
    ])->create(['status' => 'published']);
    Course::factory()->for($school)->create(['status' => 'published', 'title' => 'Aquarela']);
    $url = route('public.school', ['school' => $school->slug, 'q' => 'pintura']);

    $this->get($url)->assertOk()->assertSeeTextInOrder(['Pintura 01', 'Pintura 12'])
        ->assertDontSeeText(['Aquarela', 'Pintura 13'])->assertSee($url.'&page=2');
    $this->get($url.'&page=2')->assertOk()->assertSeeText('Pintura 13')
        ->assertDontSeeText(['Aquarela', 'Pintura 12']);
    $this->get($url.'&page=3')->assertOk()->assertSeeText('Voltar à primeira página')
        ->assertSee($url.'&page=1');
});

test('an unsuccessful search escapes user input and links back to the catalog', function (): void {
    $school = School::factory()->create();
    $search = '<script>alert(1)</script>';

    $this->get(route('public.school', ['school' => $school->slug, 'q' => $search]))->assertOk()
        ->assertSeeText(['Nenhum curso encontrado', 'Ver todos os cursos'])
        ->assertSee($search)->assertDontSee($search, false);
});

test('unavailable school pages return 404', function (): void {
    $school = School::factory()->create(['status' => 'inactive']);

    $this->get(route('public.school', $school->slug))->assertNotFound();
    $this->get(route('public.school', 'escola-inexistente'))->assertNotFound();
});

test('a partner without automated delivery needs confirmed support to share the school page', function (): void {
    $school = School::factory()->create(['partner_since' => now(), 'whatsapp' => '5511999991234']);
    $url = route('public.school', $school->slug);

    $this->get($url)->assertNotFound();
    $this->get(route('student.login', $school->slug))->assertOk();
    $school->forceFill(['whatsapp_verified_at' => now()])->save();
    $this->get($url)->assertOk()->assertSee('https://wa.me/5511999991234');
});

test('a school can display courses without credits but commercial blocks hide affected courses', function (): void {
    $school = School::factory()->create(['partner_since' => now(), 'integrations_access' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'title' => 'Primeiros socorros']);
    $offer = LicensingOffer::factory()->create(['catalog_status' => 'available']);
    $license = SchoolLicense::factory()->for($offer, 'offer')->create(['licensee_school_id' => $school->id]);
    CourseLicense::factory()->for($course)->for($license)->create();
    $url = route('public.school', $school->slug);

    $this->get($url)->assertOk()->assertSeeText($course->title);
    $license->forceFill(['restriction' => 'commercial'])->save();
    $this->get($url)->assertOk()->assertDontSeeText($course->title);
    $license->forceFill(['restriction' => null, 'state' => 'suspended'])->save();
    $this->get($url)->assertOk()->assertDontSeeText($course->title);
    $license->forceFill(['state' => 'active'])->save();
    $offer->forceFill(['catalog_status' => 'commercial'])->save();
    $this->get($url)->assertOk()->assertDontSeeText($course->title);
});

test('the school certificate card keeps its icon, hours and course link when the preview is unavailable', function (bool $missing): void {
    fakeSchoolStorage();
    $school = configureSchoolCertificate(School::factory()->create());
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create(['certificate_hours' => 40]);
    if ($missing) {
        schoolMediaDisk($school)->delete($school->certificate_template_front_path);
    }

    $response = $this->get(route('public.school', $school->slug))->assertOk()->assertSeeText('Certificado de 40 horas');
    $card = HTMLDocument::createFromString($response->getContent())->querySelector('#certificado a');
    expect($card->getAttribute('href'))->toBe(route('public.course', [$school->slug, $course->slug, 'certificados']))
        ->and($card->querySelector('[x-data="courseImage"] svg'))->not->toBeNull();
    $image = $card->querySelector('img');
    expect($image->getAttribute('src'))->toBe(route('public.asset', [$school->slug, $course->slug, 'certificate', $plan->id]))
        ->and($image->getAttribute('x-on:error'))->toBe('imageFailed()')
        ->and($image->getAttribute('x-on:load'))->toBe('imageLoaded()');

    $preview = $this->get($image->getAttribute('src'));
    if ($missing) {
        $preview->assertStatus(503);
    } else {
        $preview->assertOk()->assertHeader('Content-Type', 'image/png');
    }
})->with(['available' => false, 'missing file' => true]);

test('the school landing page keeps its identity and shows the selected photo, highlights and voluntary prices', function (): void {
    $school = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    $course = Course::factory()->for($school)->create(['status' => 'published', 'title' => 'Atendimento ao cliente']);
    Plan::factory()->for($course)->active()->create(['price_cents' => 4990]);
    Content::factory()->for($course)->freeVideo()->create();
    $url = route('public.school', $school->slug);

    $this->get($url)->assertOk()->assertSee(asset('escola-estudos.webp'))
        ->assertSeeText(['Conheça nosso curso', 'Ver aula grátis', 'Como começar a estudar'])
        ->assertSee('class="whatsapp-button"', false)->assertDontSee('R$ 49,90')
        ->assertDontSee('type="search"', false);

    $school->update([
        'school_page' => [
            'title' => 'Estude <aqui>', 'description' => 'Conheça nossa escola.',
            'banner' => 'biblioteca', 'featured_course_ids' => [$course->id],
            'show_prices' => true, 'show_whatsapp' => false,
            'highlights' => [['title' => 'Aulas práticas', 'description' => 'Aprenda com exercícios.']],
        ],
        'faq' => [['question' => 'Como tirar dúvidas?', 'answer' => 'Procure o suporte da escola.']],
    ]);

    $this->get($url)->assertOk()->assertSee(asset('escola-biblioteca.webp'))
        ->assertSeeTextInOrder(['Estude <aqui>', 'Conheça nossa escola.', 'Aulas práticas', 'Aprenda com exercícios.', 'Em destaque', 'R$ 49,90', 'Como tirar dúvidas?'])
        ->assertDontSee('Estude <aqui>', false)->assertDontSee('class="whatsapp-button"', false)
        ->assertSee('https://wa.me/5511999991234');
});

test('the school shares a branded image with no session and only while the school is public', function (): void {
    $school = School::factory()->create(['name' => 'Instituto de Educação e Desenvolvimento Profissional']);
    $image = route('public.school.image', $school->slug);

    $this->get(route('public.school', $school->slug))->assertSee('property="og:image" content="'.$image, false);
    $body = $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
        ->assertCookieMissing('eduflow_session')->getContent();

    expect(getimagesizefromstring($body))->toMatchArray([0 => 1200, 1 => 630, 'mime' => 'image/jpeg']);
    $school->update(['school_page' => ['banner' => 'celular']]);
    expect($this->get($image)->assertOk()->getContent())->not->toBe($body);
    $school->update(['status' => 'inactive']);
    $this->get($image)->assertNotFound();
});
