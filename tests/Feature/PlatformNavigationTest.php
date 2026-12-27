<?php

use App\Filament\Pages\GlobalCreditSales;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Pages\PartnerSettings;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\Pages\ListSchools;
use App\Filament\Resources\Schools\SchoolResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerCatalog;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use App\Services\SchoolWallet;
use Dom\HTMLDocument;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true]);
    setAdminPanel();
});

function platformSchool(bool $producer = true): School
{
    $official = School::factory()->create(['licensing_producer_enabled' => $producer]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    test()->actingAs(User::factory()->create(['is_superadmin' => true]));

    return $official;
}

test('the platform starts on licensing and the school view keeps the existing student operation', function (): void {
    $official = platformSchool();
    School::factory()->create();
    $course = Course::factory()->for($official)->create();

    $this->get('/admin')->assertOk()->assertSeeText(['Plataforma', 'Minha escola', 'Cursos modelo', 'Escolas parceiras', 'Pacotes de créditos', 'Administradores', $course->title])
        ->assertDontSeeText(['Leads e alunos', 'Certificados emitidos', 'Cursos da escola', 'Escola em operação']);
    $this->post(route('admin.context'), ['mode' => 'school', 'school_id' => $official->id])->assertRedirect('/admin');
    $this->get('/admin')->assertOk()->assertSeeText(['Cursos da escola', 'Leads e alunos', 'Certificados emitidos'])
        ->assertDontSeeText(['Pacotes de créditos', 'Escolas parceiras', 'Administradores', 'Licenciados']);
    expect(UserResource::canGloballySearch())->toBeFalse();
    expect(SchoolResource::canGloballySearch())->toBeFalse();
    $this->post(route('admin.context'), ['mode' => 'platform', 'school_id' => $official->id])->assertRedirect('/admin');
    $this->get('/admin')->assertOk()->assertSeeText('Cursos modelo');
    expect(UserResource::canGloballySearch())->toBeTrue();
});

test('a missing producer permission explains how to unlock packages without granting access', function (): void {
    $official = platformSchool(false);

    $this->get('/admin')->assertOk()->assertSeeText(['Pacotes de créditos', 'Habilitar escola como produtora'])
        ->assertSee(SchoolResource::getUrl('edit', ['record' => $official]))->assertDontSee(GlobalCreditSales::getUrl());
    $this->get(GlobalCreditSales::getUrl())->assertForbidden();
    config(['eduflow.licensing.enabled' => false]);
    $this->get('/admin')->assertOk()->assertSeeText('EDUFLOW_LICENSING_ENABLED')->assertDontSeeText('Habilitar escola como produtora');
});

test('the model editor sidebar provides a direct licensing destination and a way back', function (): void {
    $official = platformSchool();
    $course = Course::factory()->for($official)->create();
    $url = CourseResource::getUrl('licensing', ['record' => $course]);

    $response = $this->get($url)->assertOk();
    $sidebar = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelector('.fi-sidebar-nav');
    expect(trim($sidebar->querySelector('a[aria-current="page"]')?->textContent ?? ''))->toBe('Licenciamento')
        ->and($sidebar->textContent)->toContain('Voltar aos cursos', 'Apostilas', 'Videoaulas');
});

test('support is explicit and returns to the official context without changing the actor', function (): void {
    $official = platformSchool();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $actor = auth()->user();

    $this->get(PartnerSettings::getUrl(['section' => 'schools', 'school' => $partner->id]))->assertOk()
        ->assertSeeText('Entrar em suporte')->assertDontSeeText('Como as escolas podem entrar?');
    $this->get(GlobalCreditSales::getUrl())->assertOk();
    $this->post(route('admin.context'), ['mode' => 'support', 'school_id' => $partner->id])->assertRedirect('/admin');
    $this->get(PartnerDashboard::getUrl())->assertOk()->assertSeeText(['Suporte', $partner->name, 'Voltar à plataforma'])
        ->assertDontSeeText(['Administradores', 'Cursos modelo']);
    $this->get(GlobalCreditSales::getUrl())->assertForbidden();
    $this->post(route('admin.context'), ['mode' => 'platform', 'school_id' => $official->id])->assertRedirect('/admin');
    $this->get(GlobalCreditSales::getUrl())->assertOk();
    $this->assertAuthenticatedAs($actor);
});

test('view switching rejects a mismatched school and cannot promote an administrator', function (): void {
    $official = platformSchool();
    $other = School::factory()->create();
    $this->post(route('admin.context'), ['mode' => 'platform', 'school_id' => $other->id])->assertForbidden();
    $this->post(route('admin.context'), ['mode' => 'support', 'school_id' => $official->id])->assertForbidden();
    $this->actingAs(User::factory()->hasAttached($other)->create())
        ->post(route('admin.context'), ['mode' => 'platform', 'school_id' => $official->id])->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSeeText(['Plataforma', 'Entrar em suporte']);
});

test('a model in the catalog can stay in draft for students until the school view is selected', function (): void {
    $official = platformSchool();
    $course = Course::factory()->for($official)->create(['status' => 'draft']);
    Content::factory()->for($course)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $edit = CourseResource::getUrl('edit', ['record' => $course]);

    $this->get(CourseResource::getUrl())->assertOk()->assertSeeText(['Na vitrine', 'Rascunho', 'Criar curso modelo']);
    $this->get($edit)->assertOk()->assertSeeText('Licenciamento')->assertDontSeeText('Publicar para alunos');
    $this->get(CourseResource::getUrl('licensing', ['record' => $course]))->assertOk()->assertSeeText('Gerenciar pacotes de créditos');
    $this->post(route('admin.context'), ['mode' => 'school', 'school_id' => $official->id])->assertRedirect('/admin');
    $this->get($edit)->assertOk()->assertSeeText('Publicar para alunos')->assertDontSeeText('Vitrine e créditos');
    expect($course->fresh()->status)->toBe('draft');
});

test('the partner detail menu scopes imported courses and statements to the selected recipient', function (): void {
    $official = platformSchool();
    [$school, $other] = School::factory()->count(2)->create();
    $offer = app(LicensingOfferWriter::class)->save(Course::factory()->for($official)->create(), ['headline' => 'Origem', 'selection_mode' => 'all']);
    foreach ([$school, $other] as $index => $partner) {
        app(SchoolWallet::class)->enroll($partner);
        $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'licensee_school_id' => $partner->id]);
        $course = Course::factory()->for($partner)->create(['title' => 'Importado pela escola '.$index]);
        CourseLicense::factory()->for($license)->for($course)->create();
        app(SchoolWallet::class)->adjust($partner->id, 31 + $index, null, fake()->uuid(), 'Cortesia', 0);
    }

    $this->get(PartnerSettings::getUrl(['section' => 'schools']))->assertOk()->assertSeeText([$school->name, $other->name]);
    $this->get(PartnerSettings::getUrl(['section' => 'courses', 'school' => $school->id]))->assertOk()
        ->assertSeeText(['Voltar às parceiras', 'Extrato de créditos', 'Importado pela escola 0'])->assertDontSeeText('Importado pela escola 1');
    $this->get(PartnerSettings::getUrl(['section' => 'history', 'school' => $school->id]))->assertOk()->assertSeeText('+31')->assertDontSeeText('+32');
    $this->get(PartnerSettings::getUrl(['section' => 'invites', 'school' => $school->id]))->assertOk()->assertSeeText('Convidar responsável');
    $this->get(PartnerSettings::getUrl(['section' => 'history', 'school' => $official->id]))->assertNotFound();
    expect(app(SchoolContext::class)->current()->is($official))->toBeTrue();
});

test('school listing opens support only for another school', function (): void {
    $official = platformSchool();
    $school = School::factory()->create();
    Livewire::test(ListSchools::class)->assertTableActionHidden('support', $official)
        ->callTableAction('support', $school)->assertRedirect('/admin');

    expect(app(SchoolContext::class)->current()->is($school))->toBeTrue();
});

test('an unconfigured platform explains the missing official school without guessing its identity', function (): void {
    School::factory()->count(2)->create();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))->get('/admin')->assertOk()
        ->assertSeeText('A escola oficial ainda não foi definida')->assertDontSeeText('Criar curso modelo');
    expect(app(SchoolContext::class)->current())->toBeNull();
});
