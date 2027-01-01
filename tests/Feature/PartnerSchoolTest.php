<?php

use App\Filament\Pages\MyLicenses;
use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerCredits;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Pages\PartnerPayments;
use App\Filament\Pages\PartnerSalesPage;
use App\Filament\Pages\PartnerSettings;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ManageLicensing;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Filament\Resources\Schools\Pages\ManageCertificateTemplate;
use App\Filament\Resources\Schools\Pages\ManageIntegrations;
use App\Filament\Resources\Schools\SchoolResource;
use App\Jobs\CopyLicensedCourse;
use App\Jobs\PrepareCatalogPages;
use App\Jobs\SendEnrollmentNotice;
use App\Jobs\SendLicensingClaim;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\Module;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\CatalogMaterials;
use App\Services\CertificateMedia;
use App\Services\CourseDuplication;
use App\Services\CourseFiles;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\CreditLedger;
use App\Services\EnrollmentWriter;
use App\Services\LicenseActivation;
use App\Services\LicenseBalance;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\PageTextDefaults;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\PartnerRevisions;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolStorage;
use App\Services\SchoolWallet;
use Dom\HTMLDocument;
use Filament\Actions\CreateAction;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\Constraints\SeeInOrder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Illuminate\Support\defer;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.enrollments_enabled' => true, 'eduflow.licensing.pilot_emails' => null]);
    setAdminPanel();
});

function partnerOfficial(): array
{
    $official = School::factory()->create([
        'licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now(),
        'chait_enabled' => true, 'chait_verified_at' => now(), 'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('c', 64),
    ]);
    $root = User::factory()->create(['is_superadmin' => true]);
    test()->actingAs($root)->withSession(['school_context_id' => $official->id]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);

    return [$official, $root];
}

function partnerCatalogPlan(Course $course, ?Content $content = null): void
{
    $content ??= Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $plan = Plan::factory()->for($course)->active()->create();
    $plan->contents()->attach($content, ['school_id' => $course->school_id, 'course_id' => $course->id]);
}

function preparePartnerCourseForPublication(School $partner, Course $course): void
{
    $partner->update(['whatsapp' => '5511999991234']);
    $partner->forceFill(['whatsapp_verified_at' => now()])->save();
    configureSchoolCertificate($partner);
    $course->update(['cover_design' => ['version' => 1, 'palette' => 'orange', 'icon' => 'briefcase', 'category' => 'Carreira']]);
    $course->plans()->sole()->update(['status' => 'active', 'checkout_mode' => 'manual']);
}

function partnerCodeDelivery(School $official, string $recipient, int $emails = 1, int $messages = 1): stdClass
{
    $codes = (object) ['email' => [], 'whatsapp' => []];
    $connections = test()->mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->times($emails)->andReturnUsing(function (School $sender, string $email, string $subject, string $body, string $html) use ($codes, $official, $recipient): void {
        expect($official->is($sender))->toBeTrue();
        expect($email)->toBe($recipient);
        expect($body)->not->toContain('SenhaParceira123', '/confirmar/');
        preg_match('/Seu código: ([0-9]{6})/', $body, $matches);
        expect($html)->toContain($matches[1]);
        $codes->email[] = $matches[1];
    });
    $connections->shouldReceive('sendChait')->times($messages)->andReturnUsing(function (School $sender, array $payload) use ($codes, $official): array {
        expect($official->is($sender))->toBeTrue();
        expect($payload)->toMatchArray(['event' => 'school.registration_code', 'whatsapp' => '5511999991234', 'expires_in_minutes' => 10]);
        expect($payload['code'])->toMatch('/^[0-9]{6}$/');
        $codes->whatsapp[] = $payload['code'];

        return ['status' => 'accepted'];
    });

    return $codes;
}

test('a school with a course imports the complete official template without spending its welcome credits', function (): void {
    [$official] = partnerOfficial();
    config(['eduflow.licensing.sales_enabled' => true]);
    Livewire::test(CreateCourse::class)->fillForm(['title' => 'Gestão de projetos', 'slug' => 'gestao-de-projetos'])
        ->call('create')->assertHasNoFormErrors();
    $course = $official->courses()->sole();
    $course->update(['description' => 'Planeje e acompanhe projetos.', 'presentation_description' => null, 'presentation_benefits' => null]);
    $plan = Plan::factory()->for($course)->active()->create();
    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class])
        ->callTableAction(CreateAction::class, data: [
            'title' => 'Planejamento', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'access_level' => 'paid', 'status' => 'published', 'plan_ids' => [$plan->id],
        ])->assertHasNoTableActionErrors();

    $page = Livewire::test(ManageLicensing::class, ['record' => $course->id])->call('save')->assertHasNoErrors();
    $page->callAction('catalog', data: ['status' => 'available', 'template' => true])->assertHasNoActionErrors();
    $offer = LicensingOffer::where('source_course_id', $course->id)->sole();
    expect($offer->catalog_status)->toBe('available');
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();
    $page->callAction('package', data: ['label' => 'Pacote de teste', 'quantity' => 3, 'is_free' => true, 'enabled' => true])
        ->assertHasNoActionErrors()->callAction('publish')->assertHasNoActionErrors()
        ->assertSee('Página publicada')->assertSee('Copiar link');
    config(['eduflow.licensing.sales_enabled' => false]);
    Livewire::test(ManageLicensing::class, ['record' => $course->id])
        ->assertSee('Página indisponível')->assertDontSee('Copiar link')->assertSee('Disponível no catálogo');
    config(['eduflow.licensing.sales_enabled' => true]);
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')
        ->set('options.welcome', 'automatic')->set('options.quantity', 10)->call('configure')->assertHasNoErrors();
    auth()->logout();
    $this->get(route('licensing.show', $offer->public_key))->assertOk()->assertSee('3 créditos');
    $codes = partnerCodeDelivery($official, 'bia@example.test', messages: 2);
    $this->post(route('partner.store'), [
        'name' => 'Bia', 'email' => 'bia@example.test', 'password' => 'EscolaSegura123', 'school_name' => 'Escola Horizonte', 'whatsapp' => '(11) 99999-1234',
    ])->assertRedirectToRoute('partner.check');
    $this->post(route('partner.verify'), ['code' => $codes->email[0]])->assertRedirectToRoute('partner.check');
    $this->post(route('partner.verify'), ['code' => $codes->whatsapp[0]])->assertRedirect(PartnerCatalogPage::getUrl());
    $partner = auth()->user()->schools()->sole();
    expect($partner->faq)->toBe(PageTextDefaults::FAQ)
        ->and($partner->school_page['testimonials'])->toBe(PageTextDefaults::TESTIMONIALS);
    $existing = Course::factory()->for($partner)->create();
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(0);
    $credits = Livewire::test(PartnerCredits::class)->assertSeeText('Confirmar WhatsApp de suporte')
        ->assertDontSeeText('Resgatar créditos')
        ->callAction('supportWhatsapp', ['whatsapp' => '(11) 99999-1234'])->assertActionMounted('confirmSupportWhatsapp');
    $credits->fillForm(['code' => $codes->whatsapp[1]])->callMountedAction()->assertHasNoActionErrors()
        ->assertSeeText('Resgatar créditos')
        ->set('document', '52998224725')->call('redeem', false)->assertHasNoErrors();
    $this->assertDatabaseCount('welcome_credit_contacts', 2);

    Livewire::test(PartnerCatalogPage::class)->assertSee($course->title)
        ->set('selection', [$offer->id])->call('reviewSelection')->assertSee('Curso completo')
        ->assertDontSee('Somente conteúdo')->assertDontSee('Opções avançadas')
        ->call('backToCatalog')->assertSet('selection', [$offer->id])
        ->assertSeeText('Adicionar à escola')->call('add')->assertHasNoErrors();

    $draft = $partner->courses()->whereKeyNot($existing)->sole();
    expect($draft->status)->toBe('draft')
        ->and($draft->description)->toBe('Planeje e acompanhe projetos.')
        ->and($draft->presentation_description)->toBeNull()
        ->and($draft->presentation_benefits)->toBe(PageTextDefaults::BENEFITS)
        ->and($draft->presentation_testimonials)->toBe(PageTextDefaults::TESTIMONIALS);
    expect($draft->contents()->sole()->title)->toBe('Planejamento');
    $copy = $draft->plans()->sole();
    expect($copy->name)->toBe($plan->name)
        ->and($copy->price_cents)->toBe($plan->price_cents)
        ->and($copy->checkout_url)->toBeNull()
        ->and($copy->status)->toBe('active')
        ->and($copy->checkout_mode)->toBe('manual');
    Livewire::test(EditCourse::class, ['record' => $draft->id])->assertOk()
        ->assertActionHidden('duplicate')->assertActionVisible('certificateTemplate');
    $plansUrl = CourseResource::plansUrl($draft);
    $this->get(PartnerSalesPage::getUrl(['course' => $draft->id]))->assertOk()
        ->assertSee('Editar planos')->assertSee($plansUrl)->assertDontSee('Configurar modelo');
    $this->get($plansUrl)->assertOk()->assertSee('Planos');
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(10);
    $this->assertDatabaseCount('licensing_orders', 0);
});

test('saving partner settings preserves welcome credits and drops the obsolete email limit', function (): void {
    partnerOfficial();
    DB::table('platform_settings')->where('id', 1)->update([
        'partner_options' => '{"welcome":"automatic","quantity":5,"validity":10,"email_limit":60}',
    ]);

    Livewire::withQueryParams(['section' => 'settings'])->test(PartnerSettings::class)
        ->assertDontSeeText('E-mails por escola por minuto')
        ->set('options.quota', 200)->call('configure')->assertHasNoErrors();

    expect(app(PartnerPlatform::class)->options())
        ->toMatchArray(['welcome' => 'automatic', 'quantity' => 5, 'validity' => 10, 'quota' => 200])
        ->not->toHaveKey('email_limit');
});

test('local signup can open the catalog without a sender or a confirmation email', function (): void {
    [$official] = partnerOfficial();
    $official->forceFill(['smtp_enabled' => false])->save();
    $this->app->instance('env', 'local');
    config(['eduflow.licensing.auto_confirm_registration' => true]);
    $this->mock(SchoolIntegrationConnections::class)->shouldNotReceive('sendEmail');
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors()
        ->assertSee('Copiar link de cadastro');
    auth()->logout();
    $this->get(route('filament.admin.auth.login'))->assertOk()->assertSee('Criar minha escola grátis');
    $this->get(route('partner.create'))->assertOk()
        ->assertDontSee('O envio de confirmações está temporariamente indisponível.')
        ->assertDontSee('name="whatsapp"', false)
        ->assertSee('Confirmação automática');
    $data = ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Escola Ana'];
    $this->post(route('partner.store'), ['_token' => csrf_token()] + $data)->assertRedirect(PartnerCatalogPage::getUrl())
        ->assertSessionMissing('partner_request');
    $user = User::where('email', $data['email'])->sole();
    $this->assertAuthenticatedAs($user);
    $school = $user->schools()->sole();
    expect($school->name)->toBe($data['school_name'])
        ->and(session('school_context_id'))->toBe($school->id)
        ->and($user->email_verified_at)->not->toBeNull();
    $this->get(PartnerCatalogPage::getUrl())->assertOk()
        ->assertSeeText(['Quais cursos você quer vender?', 'Adicionar à escola'])
        ->assertDontSeeText(['Continuar', 'Saldo da escola', 'Informar CPF ou CNPJ', 'Opções avançadas', 'Voltar ao início', 'Escolher cursos'])
        ->assertDontSee('fi-sidebar-nav')->assertDontSee('fi-topbar-ctn');
    $this->get(route('filament.admin.pages.dashboard'))->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(PartnerDashboard::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(CourseResource::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(PartnerSalesPage::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(PartnerCredits::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(MyLicenses::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    auth()->logout();
    $this->post(route('partner.store'), ['_token' => csrf_token()] + $data)->assertSessionHasErrors('email');
    $this->assertDatabaseCount('schools', 2);
    $this->assertDatabaseCount('partner_registrations', 1);
});

test('an unavailable sender is reported before storing a school registration', function (string $environment, bool $autoConfirm): void {
    [$official] = partnerOfficial();
    $this->app->instance('env', $environment);
    config(['eduflow.licensing.auto_confirm_registration' => $autoConfirm]);
    $official->forceFill(['smtp_enabled' => false])->save();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')
        ->assertSee('Configure e teste o e-mail da escola oficial')->assertDontSee('Copiar link de cadastro');

    auth()->logout();
    $this->get(route('filament.admin.auth.login'))->assertOk()->assertDontSee('Criar minha escola grátis');
    $this->get(route('partner.create'))->assertOk()->assertSee('O envio de confirmações está temporariamente indisponível.');
    $this->post(route('partner.store'), [
        '_token' => csrf_token(),
        'name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Escola Ana',
    ])->assertSessionHasErrors('email')->assertSessionMissing('partner_request');
    $this->assertDatabaseCount('partner_registrations', 0);
})->with(['local disabled' => ['local', false], 'production ignores flag' => ['production', true]]);

test('the public form creates one isolated school after verification and honours mode changes', function (): void {
    [$official,$root] = partnerOfficial();
    Livewire::test(PartnerSettings::class)->assertOk()
        ->assertDontSee('Copiar link de cadastro')
        ->set('options.mode', 'public')->call('configure')->assertHasNoErrors()
        ->assertSee('Copiar link de cadastro')
        ->assertSeeHtml('value="'.route('partner.create').'"');
    auth()->logout();
    $this->get('/admin/login')->assertOk()->assertSee('Criar minha escola grátis');
    $this->get(route('partner.create'))->assertOk()->assertSee('Crie sua escola grátis')
        ->assertSeeText(['Escolha os cursos', 'Os planos já vêm ativos com matrícula manual', 'Confirme o WhatsApp da escola'])
        ->assertDontSeeText('Personalize sua escola');
    $codes = partnerCodeDelivery($official, 'ana@example.test', emails: 2, messages: 2);
    $input = ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Admin', 'is_superadmin' => true, 'whatsapp' => '(11) 99999-1234'];
    $this->post(route('partner.store'), $input)->assertRedirectToRoute('partner.check');
    $this->get(route('partner.check'))->assertOk()->assertSee('Confira seu e-mail')->assertDontSee($input['email'])
        ->assertSeeText(['Confirmar e-mail e continuar', 'Reenviar código por e-mail', 'Não recebeu o código?'])
        ->assertSee('autocomplete="one-time-code"', false);
    $this->assertDatabaseCount('schools', 1);
    $this->assertDatabaseCount('users', 1);
    $this->travel(31)->minutes();
    $this->get(route('partner.check'))->assertOk()->assertSee('Peça um novo código')
        ->assertSeeText('Reenviar código por e-mail')->assertDontSee('name="code"', false);
    $this->post(route('partner.verify'), ['code' => $codes->email[0]])->assertSessionHasErrors('code');
    $this->post(route('partner.resend'))->assertRedirectToRoute('partner.check');
    $this->post(route('partner.verify'), ['code' => $codes->email[0]])->assertSessionHasErrors('code');
    expect($codes->whatsapp)->toBeEmpty();
    $this->post(route('partner.verify'), ['code' => $codes->email[1]])->assertRedirectToRoute('partner.check');
    $this->get(route('partner.check'))->assertOk()->assertSee('Confirme seu WhatsApp')->assertSee('1234')->assertDontSee('5511999991234')
        ->assertSeeText(['E-mail confirmado', 'Confirmar e escolher cursos']);
    $this->assertDatabaseCount('schools', 1);
    $this->assertDatabaseCount('users', 1);
    $this->post(route('partner.verify'), ['code' => $codes->email[1]])->assertSessionHasErrors('code');
    $this->post(route('partner.resend'))->assertRedirectToRoute('partner.check');
    $this->post(route('partner.verify'), ['code' => $codes->whatsapp[0]])->assertSessionHasErrors('code');
    $this->post(route('partner.verify'), ['code' => $codes->whatsapp[1]])->assertRedirect(PartnerCatalogPage::getUrl())->assertSessionMissing('partner_request');
    $this->post(route('partner.verify'), ['code' => $codes->whatsapp[1]])->assertNotFound();
    expect(auth()->user()->whatsapp)->toBe('5511999991234');
    expect(auth()->user()->whatsapp_verified_at)->not->toBeNull();
    $this->assertDatabaseHas('schools', ['slug' => 'admin-2', 'operating_mode' => 'licensed', 'licensing_producer_enabled' => false]);
    $this->assertDatabaseCount('school_user', 1);
    $this->assertDatabaseCount('school_credit_units', 0);
    expect(auth()->user()->is_superadmin)->toBeFalse();
    $this->get(PartnerCatalogPage::getUrl())->assertOk()->assertSee('Nenhum curso disponível');
    $this->get(PartnerSettings::getUrl())->assertForbidden();
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    Livewire::test(PartnerSettings::class)->set('options.mode', 'admin')->call('configure')->assertHasNoErrors();
    auth()->logout();
    $this->get('/admin/login')->assertOk()->assertDontSee('Criar minha escola grátis');
    $this->get(route('partner.create'))->assertNotFound();
    $this->post(route('partner.store'), $input)->assertNotFound();
});

test('public signup requires a tested Chait webhook on the official school', function (): void {
    [$official] = partnerOfficial();
    $official->forceFill(['chait_verified_at' => null])->save();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')
        ->assertSee('ative e teste o Chait da escola oficial')->assertDontSee('Copiar link de cadastro');
    auth()->logout();

    $this->get(route('partner.create'))->assertOk()->assertSee('O envio de confirmações está temporariamente indisponível.');
    $this->post(route('partner.store'))->assertSessionHasErrors('email');
    $this->assertDatabaseCount('partner_registrations', 0);
});

test('public signup validates the phone before sending either code', function (): void {
    [$official] = partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    auth()->logout();
    partnerCodeDelivery($official, 'ana@example.test', emails: 0, messages: 0);
    $data = ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Escola Ana'];

    $this->post(route('partner.store'), $data)->assertSessionHasErrors(['whatsapp' => 'Informe seu WhatsApp com DDD.']);
    $this->post(route('partner.store'), $data + ['whatsapp' => '123'])->assertSessionHasErrors(['whatsapp' => 'Informe um WhatsApp válido com DDD.']);
    $this->withCookie(session()->getName(), session()->getId())->get(route('partner.create'))
        ->assertOk()->assertSee('aria-describedby="whatsapp-error"', false)
        ->assertSeeText('Informe um WhatsApp válido com DDD.')->assertSee($data['school_name'])->assertDontSee($data['password']);
    $this->assertDatabaseCount('partner_registrations', 0);
});

test('a failed email delivery leaves no pending school or stored password', function (): void {
    partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    auth()->logout();
    $connections = $this->mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andThrow(new RuntimeException);
    $connections->shouldNotReceive('sendChait');

    $this->post(route('partner.store'), [
        'name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Escola Ana', 'whatsapp' => '11999991234',
    ])->assertSessionHasErrors(['code' => 'Não conseguimos enviar o código por e-mail. Tente novamente.'])->assertSessionMissing('partner_request');
    $this->assertDatabaseCount('partner_registrations', 0);
    $this->assertDatabaseCount('schools', 1);
});

test('five mistakes lock the email code and resends are limited per address', function (): void {
    [$official] = partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    auth()->logout();
    $codes = partnerCodeDelivery($official, 'ana@example.test', emails: 3, messages: 0);
    $this->post(route('partner.store'), [
        'name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'SenhaParceira123', 'school_name' => 'Escola Ana', 'whatsapp' => '11999991234',
    ])->assertRedirectToRoute('partner.check');
    $wrong = $codes->email[0] === '000000' ? '000001' : '000000';

    $this->post(route('partner.verify'), ['code' => 'abcd'])->assertSessionHasErrors(['code' => 'Digite os seis dígitos do código.']);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('partner.verify'), ['code' => $wrong, 'email_verified_at' => now()])->assertSessionHasErrors('code');
    }
    $this->post(route('partner.verify'), ['code' => $codes->email[0]])->assertSessionHasErrors(['code' => 'Este código não é mais válido. Solicite outro.']);
    $this->post(route('partner.resend'))->assertRedirectToRoute('partner.check');
    $this->post(route('partner.resend'))->assertRedirectToRoute('partner.check');
    $this->post(route('partner.resend'))->assertSessionHasErrors(['code' => 'Limite de envios atingido. Aguarde 15 minutos para pedir outro código.']);
    $this->assertDatabaseHas('partner_registrations', ['email_verified_at' => null, 'used_at' => null]);
    $this->assertDatabaseCount('users', 1);
});

test('a rejected WhatsApp delivery keeps the verified email and lets the same owner retry', function (): void {
    [$official] = partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    $owner = User::factory()->unverified()->create();
    $connections = $this->mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andReturnUsing(function (School $school, string $email, string $subject, string $body) use (&$code, $owner): void {
        expect($email)->toBe($owner->email);
        preg_match('/Seu código: ([0-9]{6})/', $body, $matches);
        $code = $matches[1];
    });
    $deliveries = [];
    $connections->shouldReceive('sendChait')->twice()->andReturnUsing(function (School $school, array $payload) use (&$deliveries): array {
        $deliveries[] = $payload;

        return ['status' => count($deliveries) === 1 ? 'attention' : 'accepted'];
    });
    $this->actingAs($owner)->post(route('partner.store'), ['school_name' => 'Escola Ana', 'whatsapp' => '11999991234', 'email' => 'other@example.test'])
        ->assertRedirectToRoute('partner.check');
    $this->from(route('partner.check'))->post(route('partner.verify'), ['code' => $code])
        ->assertRedirectToRoute('partner.check')->assertSessionHasErrors(['code' => 'Não conseguimos enviar o código por WhatsApp. Tente novamente.']);
    $this->get(route('partner.check'))->assertOk()->assertSee('E-mail confirmado')->assertSee('Reenviar código por WhatsApp');
    $this->post(route('partner.verify'), ['code' => $deliveries[0]['code']])->assertSessionHasErrors('code');
    $this->assertDatabaseCount('schools', 1);
    $this->actingAs(User::factory()->create())->post(route('partner.resend'))->assertForbidden();
    $this->actingAs($owner)->post(route('partner.resend'))->assertRedirectToRoute('partner.check');
    expect($deliveries[0]['event_id'])->not->toBe($deliveries[1]['event_id']);
    $this->post(route('partner.verify'), ['code' => $deliveries[1]['code'], 'whatsapp' => '11999998888'])->assertRedirect(PartnerCatalogPage::getUrl());
    expect($owner->refresh()->whatsapp)->toBe('5511999991234');
    expect($owner->email_verified_at)->not->toBeNull();
    $this->assertDatabaseCount('schools', 2);
});

test('the partner sidebar separates school records, catalog imports, finances and settings', function (): void {
    partnerOfficial();
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    Course::factory()->for($school)->create();
    $user = User::factory()->hasAttached($school)->create();

    $response = $this->actingAs($user)->withSession(['school_context_id' => $school->id])
        ->get(PartnerCatalogPage::getUrl())->assertOk();

    $response->assertDontSee('Opções avançadas');
    $this->get(CourseResource::getUrl())->assertOk()->assertDontSee('Criar curso licenciado')->assertDontSee('Ver cursos disponíveis');
    $this->get(CourseResource::getUrl('create'))->assertForbidden();
    $this->get(SchoolResource::getUrl('edit', ['record' => $school]))->assertOk()->assertSee('Modelo padrão de certificado')->assertDontSee('Cloudflare R2');
    $this->get(SchoolResource::getUrl('certificate-template', ['record' => $school]))->assertOk()->assertSee('Salvar modelo');
    $this->get(SchoolResource::getUrl('storage', ['record' => $school]))->assertForbidden();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $groups = [];
    foreach ($document->querySelectorAll('.fi-sidebar-nav [data-group-label]') as $group) {
        foreach ($group->querySelectorAll('a') as $link) {
            $groups[$group->getAttribute('data-group-label')][] = trim($link->textContent);
        }
    }

    expect($groups)->toBe([
        '' => ['Início'],
        'Minha escola' => ['Meus cursos', 'Alunos e matrículas', 'Certificados emitidos'],
        'Catálogo EduFlow' => ['Importar cursos'],
        'Financeiro' => ['Créditos'],
        'Configurações da escola' => ['Dados da escola', 'Modelo de certificado'],
    ]);
    expect(trim($document->querySelector('.fi-sidebar-nav a[aria-current="page"]')->textContent))->toBe('Importar cursos');
});

test('the platform grants and revokes all integration settings per licensed school including open pages', function (): void {
    [$official, $root] = partnerOfficial();
    $school = School::factory()->create();
    $other = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    $course = Course::factory()->for($school)->create();
    Plan::factory()->for($course)->create(['checkout_mode' => 'external']);
    $webhook = EnrollmentWebhook::factory()->for($school)->create();
    $user = User::factory()->hasAttached($school)->create();
    $routes = [
        SchoolResource::getUrl('integrations', ['record' => $school]),
        SchoolResource::getUrl('webhooks', ['record' => $school]),
        SchoolResource::getUrl('webhook', ['record' => $school, 'webhook' => $webhook]),
        PartnerPayments::getUrl(),
    ];

    $this->get(SchoolResource::getUrl('integrations', ['record' => $official]))->assertOk();
    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    $this->get(PartnerSettings::getUrl(['section' => 'schools']))->assertForbidden();
    $this->get(PartnerSalesPage::getUrl(['course' => $course->id]))->assertOk()
        ->assertDontSee(PartnerPayments::getUrl())->assertDontSeeText('Falta vincular uma oferta');
    foreach ($routes as $url) {
        $this->get($url)->assertForbidden();
    }
    expect($user->can('grantIntegrationAccess', $school))->toBeFalse();

    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $list = Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)
        ->assertSee('Liberar integrações')->assertDontSee('Revogar integrações')
        ->call('setIntegrationAccess', $school->id, true)->assertSee('Revogar integrações');
    expect($school->refresh()->integrations_access)->toBeTrue()
        ->and($other->refresh()->integrations_access)->toBeFalse();

    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    foreach ($routes as $url) {
        $this->get($url)->assertOk();
    }
    $sales = Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)
        ->assertOk()->assertSee(PartnerPayments::getUrl())->assertSeeText('Vincular oferta');
    $settings = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->assertSee('E-mail (SMTP)')->assertSee('Webhook do Chait');
    $payments = Livewire::test(PartnerPayments::class);

    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $list->call('setIntegrationAccess', $school->id, false)->assertDontSee('Revogar integrações');
    expect($school->refresh()->integrations_access)->toBeFalse();
    $list->call('setIntegrationAccess', $official->id, true)->assertForbidden();

    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    $settings->call('saveChait')->assertForbidden();
    $payments->call('connect')->assertForbidden();
    $sales->call('$refresh')->assertDontSee(PartnerPayments::getUrl())->assertDontSeeText('Falta vincular uma oferta');
    expect($school->enrollmentWebhooks()->count())->toBe(1);
});

test('a catalog course opens for manual enrollment automatically with no checkout or publication step', function (bool $review): void {
    fakeSchoolStorage(false);
    [$official, $root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official);
    $source = Course::factory()->for($official)->create();
    partnerCatalogPlan($source);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $partner = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($partner);
    $owner = User::factory()->hasAttached($partner)->create(['whatsapp' => '5511999995678', 'whatsapp_verified_at' => now()]);
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);

    $catalog = Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $course = $partner->courses()->sole();
    $catalog->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    $plan = $course->plans()->sole();
    expect($course->status)->toBe('published')
        ->and($course->first_published_at)->not->toBeNull()
        ->and($plan->status)->toBe('active')
        ->and($plan->checkout_mode)->toBe('manual')
        ->and($plan->checkout_url)->toBeNull()
        ->and($plan->pix_code)->toBeNull();
    $plansUrl = route('public.course', [$partner->slug, $course->slug, 'planos']);
    $this->get($plansUrl)->assertOk()->assertSeeText('Novas matrículas temporariamente indisponíveis.')
        ->assertDontSeeText(['Solicitar matrícula pelo WhatsApp', 'Combine o pagamento pelo WhatsApp']);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $wallet->adjust($partner->id, 1, null, (string) Str::uuid(), 'Teste de matrícula manual');
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);
    $this->get($plansUrl)->assertOk()->assertDontSeeText('Novas matrículas temporariamente indisponíveis.')
        ->assertSeeText(['Solicitar matrícula pelo WhatsApp', 'Combine o pagamento pelo WhatsApp'])
        ->assertSee('https://wa.me/5511999991234?text='.rawurlencode("Olá! Quero me matricular no curso {$course->title} com o plano {$plan->name}. Como faço?"), false);
    $this->get(route('preview.course', [$course, 'planos']))->assertOk()->assertSeeText('Solicitar matrícula pelo WhatsApp')
        ->assertDontSee('https://wa.me/5511999991234?text='.rawurlencode('Olá! Quero me matricular'), false);
    if ($review) {
        app(CoursePublishing::class)->changeStatus($course, 'draft');
        $plan->update(['status' => 'inactive']);
    }
    $open = fn () => Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class);
    $page = $open()->assertSeeText(['Link externo', 'Pix Copia e Cola', 'Matrícula manual'])
        ->set("rows.$plan->id.price", '69,90')
        ->set("rows.$plan->id.url", 'https://checkout.example.test/anterior')
        ->set("rows.$plan->id.pix_code", 'código anterior')
        ->set("rows.$plan->id.checkout_mode", 'manual')
        ->assertDontSeeHtml('id="payment-url-'.$plan->id.'"')->assertDontSeeHtml('id="pix-code-'.$plan->id.'"')
        ->assertSeeText(['Matricular aluno', '+5511999991234']);

    if ($review) {
        $page->call('save')->assertHasNoErrors()->assertSeeText('Matrícula manual pela escola')
            ->assertDontSeeText('Fora da venda')->assertSet("rows.$plan->id.url", null)->assertSet("rows.$plan->id.pix_code", null);
        expect($plan->fresh()->status)->toBe('inactive');
        $this->get(PartnerDashboard::getUrl())->assertOk()->assertSeeText('Revisar e publicar')
            ->assertDontSeeText(['Configurar pagamento', 'Configurar planos']);
        $page = $open()->assertSet("rows.$plan->id.checkout_mode", 'manual')->assertSet("rows.$plan->id.price", '69,90');
        $page->call('publish')->assertHasNoErrors()->assertRedirect(PartnerDashboard::getUrl());
    } else {
        $page->call('save', true)->assertHasNoErrors()->assertRedirect(PartnerDashboard::getUrl());
    }
    expect($course->refresh()->status)->toBe('published')
        ->and($plan->refresh()->status)->toBe('active')
        ->and($plan->checkout_mode)->toBe('manual')
        ->and($plan->price_cents)->toBe(6990)
        ->and($plan->checkout_url)->toBeNull()
        ->and($plan->pix_code)->toBeNull()
        ->and($wallet->balance($partner->id))->toBe(1);
    $this->get(route('public.course', [$partner->slug, $course->slug, 'planos']))->assertOk()
        ->assertSeeText('Solicitar matrícula pelo WhatsApp')->assertSee('https://wa.me/5511999991234?text=')
        ->assertDontSee('data-pix-dialog', false)->assertDontSee('checkout.example.test/anterior');

    $open()->set("rows.$plan->id.checkout_mode", 'external')
        ->set("rows.$plan->id.url", 'https://checkout.example.test/novo')->call('save')->assertHasNoErrors();
    expect($plan->refresh()->checkout_mode)->toBe('external')->and($plan->checkout_url)->toBe('https://checkout.example.test/novo');
    $open()->set("rows.$plan->id.checkout_mode", 'manual')->assertSeeText('link de checkout deste plano será removido')
        ->call('save')->assertHasNoErrors();
    expect($plan->refresh()->status)->toBe('active')->and($plan->checkout_url)->toBeNull();
})->with(['automatic publication' => false, 'saved draft' => true]);

test('a partner confirms support to unlock an automatically published course and can switch to checkout', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.welcome', 'automatic')
        ->set('options.quantity', 10)->call('configure')->assertHasNoErrors();
    SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official);
    $source = Course::factory()->for($official)->create();
    partnerCatalogPlan($source);
    $original = $source->plans()->sole();
    $original->update(['certificate_hours' => 40]);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $owner = User::factory()->hasAttached($partner)->create(['whatsapp' => '5511999995678', 'whatsapp_verified_at' => now()]);
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);

    $catalog = Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $draft = $partner->courses()->sole();
    $catalog->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    $plan = $draft->plans()->sole();
    $url = 'https://checkout.example.test/curso';
    expect($draft->status)->toBe('published')->and($plan->checkout_mode)->toBe('manual');
    $public = route('public.course', [$partner->slug, $draft->slug, 'planos']);
    $this->get($public)->assertNotFound();

    Livewire::test(PlansRelationManager::class, ['ownerRecord' => $draft, 'pageClass' => EditCourse::class])
        ->assertTableActionVisible('configureSales')
        ->mountTableAction('create')->assertTableActionDataSet(['checkout_mode' => 'external', 'status' => 'inactive']);

    $codes = partnerCodeDelivery($official, '', 0);
    $sales = Livewire::withQueryParams(['course' => $draft->id])->test(PartnerSalesPage::class)
        ->assertSet("rows.$plan->id.checkout_mode", 'manual')
        ->set("rows.$plan->id.checkout_mode", 'external')
        ->assertSeeText(['Link do checkout', 'Preço no site (R$)'])->assertSet("rows.$plan->id.price", '49,90')
        ->assertSee('wire:model="rows.'.$plan->id.'.price"', false)
        ->assertDontSeeText(['Horas do certificado', 'Matrícula automática', 'Conectar plataforma', 'Webhook', 'ID do produto', 'ID da oferta'])
        ->assertSeeText(['Salvar e sair', '1 crédito por matrícula'])
        ->set("rows.$plan->id.url", 'http://checkout.example.test')->call('save')->assertHasErrors("rows.$plan->id.url")
        ->set("rows.$plan->id.url", $url)
        ->set("rows.$plan->id.price", '')->call('save')->assertHasErrors("rows.$plan->id.price")
        ->set("rows.$plan->id.price", '0,00')->call('save')->assertHasErrors("rows.$plan->id.price")
        ->set("rows.$plan->id.price", '99,999')->call('save')->assertHasErrors("rows.$plan->id.price")
        ->set("rows.$plan->id.price", '79,95')
        ->assertSee('Cadastre o WhatsApp de suporte')
        ->callAction('supportWhatsapp', ['whatsapp' => '(11) 99999-1234'])->assertActionMounted('confirmSupportWhatsapp');
    $sales->fillForm(['code' => $codes->whatsapp[0]])->callMountedAction()->assertHasNoActionErrors()
        ->assertDontSeeText(['Matrícula automática', 'Configure o envio de acesso', 'Envio de acesso configurado'])
        ->call('save', true)->assertHasNoErrors()->assertRedirect(PartnerDashboard::getUrl());
    $this->get($public)->assertOk();

    expect($draft->refresh()->status)->toBe('published')
        ->and($plan->refresh()->status)->toBe('active')
        ->and($plan->checkout_url)->toBe($url)
        ->and($plan->price_cents)->toBe(7995)
        ->and($original->fresh()->price_cents)->toBe(4990)
        ->and($plan->certificate_hours)->toBe(40)
        ->and($plan->paymentOfferMappings()->exists())->toBeFalse()
        ->and($partner->enrollmentWebhooks()->exists())->toBeFalse();

    Livewire::withQueryParams(['course' => $draft->id])->test(PartnerSalesPage::class)
        ->assertDontSeeText('Salvar e publicar')->call('publish')->assertHasErrors('reviewed')
        ->assertSet("rows.$plan->id.price", '79,95')->set("rows.$plan->id.price", '89.5')
        ->call('save')->assertHasNoErrors()->assertSeeText('Confira antes de publicar')
        ->assertSeeText('R$ 89,50')
        ->assertDontSeeText(['Configure o envio de acesso', 'Envio de acesso configurado']);
    expect($plan->refresh()->price_cents)->toBe(8950)->and($plan->checkout_url)->toBe($url);

    Livewire::test(PartnerDashboard::class)->assertSeeText(['Créditos insuficientes', 'Resgatar créditos'])
        ->set('document', '11111111111')->call('redeem', false)->assertHasErrors('document')
        ->set('document', '52998224725')->call('redeem', false)->assertHasNoErrors()
        ->assertDontSeeText(['Créditos insuficientes', 'Resgatar créditos'])
        ->assertSeeText(['Abrir página', 'Copiar link', 'Matricular aluno'])
        ->assertSee(route('public.course', [$partner->slug, $draft->slug]))
        ->mountAction('enroll')->assertSchemaStateSet(['course_id' => $draft->id, 'plan_id' => $plan->id]);
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(10);
    $this->get(PartnerCredits::getUrl())->assertOk()->assertSeeText('Voltar aos meus cursos')->assertDontSeeText('Resgatar créditos');

    $official->forceFill(['smtp_enabled' => false])->save();
    $this->get(PartnerDashboard::getUrl())->assertOk()->assertSeeText('WhatsApp de suporte')
        ->assertDontSeeText('Verificar envio');
    Queue::fake();
    $enrollment = app(EnrollmentWriter::class)->create(auth()->user(), [
        'name' => 'Aluno', 'email' => 'aluno@example.test', 'whatsapp' => '+5527999999001', 'course_id' => $draft->id,
        'plan_id' => $plan->id, 'command_id' => 'delivery-off',
    ]);
    expect($enrollment->delivery['email']['status'])->toBe('skipped')
        ->and($enrollment->delivery['chait']['status'])->toBe('skipped')
        ->and(app(SchoolWallet::class)->balance($partner->id))->toBe(9);
    Queue::assertNotPushed(SendEnrollmentNotice::class);
});

test('partners can reach all 15 catalog courses and keep selections across pages', function (bool $firstAccess): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    if (! $firstAccess) {
        Course::factory()->for($partner)->create();
    }
    $ids = [];
    foreach (range(1, 15) as $number) {
        $source = Course::factory()->for($official)->create(['title' => sprintf('Curso %02d', $number)]);
        partnerCatalogPlan($source);
        $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
        app(PartnerCatalog::class)->publish($offer, 'available', true);
        $ids[$number] = $offer->id;
    }
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $catalog = Livewire::test(PartnerCatalogPage::class)->assertOk()->assertSet('firstCourses', $firstAccess)
        ->assertSeeHtmlInOrder(['15 cursos', 'Página 1 de 2', 'Próxima', 'Curso 01', 'Curso 09'])
        ->assertDontSeeText('Curso 10')->assertSeeHtml('wire:click="nextPage"')
        ->assertDontSeeHtml('wire:click="previousPage"')->assertSeeHtml('aria-label="Ir para página 2"');

    $catalog->set('selection', [$ids[1]])->call('nextPage')
        ->assertSeeHtmlInOrder(['Página 2 de 2', 'Anterior', 'Curso 10', 'Curso 15'])
        ->assertDontSeeText('Curso 09')->assertSeeHtml('wire:click="previousPage"')->assertDontSeeHtml('wire:click="nextPage"')
        ->assertSeeText('1 curso selecionado fora desta página');

    $catalog->set('selection', [$ids[1], $ids[15]])->call('previousPage')
        ->assertSeeText(['Página 1 de 2', 'Curso 09'])->assertSet('selection', [$ids[1], $ids[15]])
        ->call('nextPage')->set('search', 'Curso 07')->assertSeeText('Curso 07')
        ->assertDontSeeHtml('wire:click="nextPage"')->assertDontSeeHtml('wire:click="previousPage"')
        ->call('clearSearch')->assertSeeText('Página 1 de 2')->assertSet('selection', [$ids[1], $ids[15]]);
})->with(['first access' => true, 'existing school' => false]);

test('a partner can choose a course inside the preview and manage selections hidden by search', function (): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $source = Course::factory()->for($official)->create(['title' => 'Finanças pessoais']);
    partnerCatalogPlan($source);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    Livewire::test(PartnerCatalogPage::class)
        ->mountAction('viewContent', ['id' => $offer->id])->assertMountedActionModalSee(['Selecionar curso'])
        ->callMountedAction()->assertSet('selection', [$offer->id])
        ->set('search', 'busca-sem-resultado')->assertSeeText(['1 curso selecionado fora desta página', $source->title, 'Limpar busca'])
        ->call('clearSearch')->assertSet('search', '')->assertSet('selection', [$offer->id])
        ->mountAction('viewContent', ['id' => $offer->id])->assertMountedActionModalSee(['Desmarcar curso'])
        ->callMountedAction()->assertSet('selection', [])
        ->set('selection', [(string) $offer->id])->set('search', 'outro curso')
        ->call('removeSelection', $offer->id)->assertSet('selection', [])->assertDontSeeText($source->title);
    $this->assertDatabaseCount('licensing_imports', 0);
});

test('the catalog opens an ordered course outline without changing the partner selection', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $course = Course::factory()->for($official)->create();
    $last = Module::factory()->for($course)->create(['type' => 'video', 'title' => 'Prática', 'sort_order' => 2]);
    $first = Module::factory()->for($course)->create(['type' => 'video', 'title' => 'Fundamentos', 'sort_order' => 1]);
    $videos = Content::factory()->for($course)->freeVideo()->count(3)->sequence(
        ['module_id' => $last->id, 'title' => 'Projeto final'],
        ['module_id' => $first->id, 'title' => 'Exemplos', 'sort_order' => 2],
        ['module_id' => $first->id, 'title' => 'Introdução', 'sort_order' => 1],
    )->create();
    $material = Content::factory()->for($course)->freeVisual()->create(['title' => 'Guia avulso']);
    Content::factory()->for($course)->freeVideo()->create(['title' => 'Aula fora da oferta']);
    $offer = app(LicensingOfferWriter::class)->save($course, [
        'headline' => $course->title, 'selection_mode' => 'selected', 'content_ids' => [...$videos->modelKeys(), $material->id],
    ]);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $page = Livewire::test(PartnerCatalogPage::class)->assertOk()->assertSee('3 aulas · 1 apostila')->assertDontSee('Projeto final')
        ->set('selection', [$offer->id])->mountAction('viewContent', ['id' => $offer->id])
        ->assertActionMounted('viewContent')
        ->assertMountedActionModalSee([route('partner.preview', [$offer, $videos->first()]), route('partner.preview', [$offer, $material])])
        ->assertMountedActionModalDontSee(['Aula fora da oferta', $videos->first()->video_url, 'Selecionar curso', 'Desmarcar curso']);
    $this->assertThat(
        ['Conteúdo do curso', 'Aulas', 'Fundamentos', 'Introdução', 'Exemplos', 'Prática', 'Projeto final', 'Apostilas', 'Guia avulso'],
        new SeeInOrder($page->getMountedActionModalHtml()),
    );
    $page->unmountAction()->assertSet('selection', [$offer->id])
        ->assertSee('Em preparação')->assertDontSee('id="offer-'.$offer->id.'"', false)
        ->call('reviewSelection')->assertHasErrors('selection')->assertSet('review', []);
    $this->assertDatabaseCount('licensing_imports', 0);
});

test('a partner previews catalog lessons before and after importing without buying access', function (string $level, string $url, string $embed): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $course = Course::factory()->for($official)->create();
    $lesson = Content::factory()->for($course)->freeVideo()->create(['access_level' => $level, 'video_url' => $url]);
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    $preview = route('partner.preview', [$offer, $lesson]);
    $this->get($preview)->assertNotFound();
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $this->get($preview)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('src="'.$embed.'"', false)->assertDontSee(['data-course-tracking', 'meta-pixel-id', 'data-register'], false);
    $this->assertDatabaseCount('licensing_imports', 0);
    $this->assertDatabaseCount('school_licenses', 0);
    $catalog->add($partner->id, $offer->id, $offer->refresh()->revision, false);
    $this->get($preview)->assertOk()->assertSee($embed);
    $this->assertDatabaseCount('licensing_imports', 1);
    $this->assertDatabaseCount('school_credit_uses', 0);
    $this->assertDatabaseCount('enrollments', 0);
})->with([
    'premium YouTube' => ['paid', 'https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    'public Vimeo' => ['public', 'https://vimeo.com/123456789', 'https://player.vimeo.com/video/123456789?dnt=1'],
]);

test('a premium catalog booklet serves only its own versioned pages and rechecks access on every request', function (): void {
    fakeSchoolStorage(false);
    [$official, $root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create(['public_url' => 'https://media.example.test']);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $user = User::factory()->hasAttached($partner)->create();
    $course = Course::factory()->for($official)->create();
    $booklet = Content::factory()->for($course)->create(['access_level' => 'paid', 'material_format' => 'images']);
    $last = ContentPage::factory()->for($booklet)->create(['sort_order' => 2]);
    $first = ContentPage::factory()->for($booklet)->create(['sort_order' => 1]);
    $first->update(['reading_path' => str_replace('.webp', '-reading.webp', $first->image_path)]);
    $disk = schoolMediaDisk($course);
    $disk->copy($first->image_path, $first->reading_path);
    $booklet->update(['status' => 'published']);
    $other = Content::factory()->for($course)->freeVisual()->create();
    $offer = app(LicensingOfferWriter::class)->save($course, [
        'headline' => $course->title, 'selection_mode' => 'selected', 'content_ids' => [$booklet->id],
    ]);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    $reader = route('partner.preview', [$offer, $booklet]);
    $page = route('partner.preview.page', [$offer, $booklet, $first, 'v' => $booklet->file_version]);
    $reading = $page.'&tamanho=leitura';
    $next = route('partner.preview.page', [$offer, $booklet, $last, 'v' => $booklet->file_version]);
    auth()->logout();
    $this->get($reader)->assertRedirect(route('filament.admin.auth.login'));
    $this->get($page)->assertRedirect(route('filament.admin.auth.login'));
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);

    $response = $this->get($reader)->assertOk()->assertSee('imageReader')->assertSee('Aumentar zoom')
        ->assertDontSee(['media.example.test', $first->image_path, 'data-bar-url', 'data-course-tracking'], false);
    expect($response->viewData('materialReader')['pages']->all())->toBe([['url' => $reading, 'detailUrl' => $page], ['url' => $next]]);
    $this->get($reading)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertStreamedContent($disk->get($first->reading_path));
    $this->get($page)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertStreamedContent($disk->get($first->image_path));
    $this->get($next)->assertOk()->assertStreamedContent($disk->get($last->image_path));
    $disk->delete($first->reading_path);
    $this->get($reading)->assertOk()->assertStreamedContent($disk->get($first->image_path));
    $this->get(route('partner.preview.page', [$offer, $booklet, $first, 'v' => $booklet->file_version + 1]))->assertNotFound();
    $this->get(route('partner.preview.page', [$offer, $booklet, $other->pages()->sole(), 'v' => $booklet->file_version]))->assertNotFound();
    $this->get(route('partner.preview', [$offer, $other]))->assertNotFound();
    $this->get(route('preview.material.page', [$course, $booklet, $first, 'v' => $booklet->file_version]))->assertNotFound();

    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $catalog->restrict($partner->id, $offer->id, 'commercial', 'Pausa');
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    $this->get($next)->assertNotFound();
    $this->get($reader)->assertNotFound();
});

test('a catalog preview rejects lessons from other courses and withdrawn items', function (): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $course = Course::factory()->for($official)->create();
    $lesson = Content::factory()->for($course)->freeVideo()->create();
    $other = Content::factory()->for(Course::factory()->for($official))->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $this->get(route('partner.preview', [$offer, $other]))->assertNotFound();
    DB::table('licensing_items')->where('offer_id', $offer->id)->update(['withdrawn_at' => now()]);
    $this->get(route('partner.preview', [$offer, $lesson]))->assertNotFound();
});

test('a partner cannot open the outline of a restricted catalog offer', function (): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $course = Course::factory()->for($official)->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    app(PartnerCatalog::class)->restrict($partner->id, $offer->id, 'partial', 'Retirada');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    Livewire::test(PartnerCatalogPage::class)->call('mountAction', 'viewContent', ['id' => $offer->id])->assertNotFound();
});

test('a local catalog import completes without a database worker and returns to the dashboard', function (): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $source = Course::factory()->for($official)->create();
    partnerCatalogPlan($source);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $this->app->instance('env', 'local');
    config(['queue.default' => 'database']);

    $page = Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])
        ->call('add')->assertHasNoErrors()->assertSee('Estamos construindo sua escola')
        ->assertDontSee('Adicionar à escola')->assertDontSee('Voltar ao catálogo')->assertDontSee('Somente conteúdo');
    defer()->invoke();

    $draft = $partner->courses()->sole();
    $this->assertDatabaseHas('licensing_imports', ['course_id' => $draft->id, 'state' => 'complete']);
    $this->assertDatabaseCount('jobs', 0);
    expect($draft->licensing_import_pending)->toBeFalse();
    $page->call('progress')->assertRedirect(PartnerDashboard::getUrl());
});

test('local catalog previews and imports private development media with the plans and protected workbook', function (): void {
    [$official] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $source = Course::factory()->for($official)->create();
    $material = Content::factory()->for($source)->create(['access_level' => 'paid', 'material_format' => 'images']);
    $page = ContentPage::factory()->for($material)->make();
    $page->save();
    $cover = app(CourseFiles::class)->prefix($source).'covers/example.webp';
    $local = Storage::fake('local');
    $root = "catalog/{$official->id}/{$settings->version}/";
    $bytes = UploadedFile::fake()->image('page.webp')->get();
    $local->put($root.$cover, $bytes);
    $local->put($root.$page->image_path, $bytes);
    $this->app->instance('env', 'local');
    $source->update(['cover_path' => $cover]);
    $material->update(['status' => 'published']);
    $plan = Plan::factory()->for($source)->active()->create();
    $plan->contents()->attach($material, ['school_id' => $official->id, 'course_id' => $source->id]);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $this->get(route('partner.cover', $offer->id))->assertOk()->assertContent($bytes);
    $this->get(route('partner.preview.page', [$offer->id, $material->id, $page->id, 'v' => $material->refresh()->file_version]))
        ->assertOk()->assertStreamedContent($bytes);
    $catalog = Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])
        ->call('add')->assertHasNoErrors()->assertSee('Estamos construindo sua escola');

    $draft = $partner->courses()->sole();
    $catalog->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    $local->assertExists($root.$draft->cover_path);
    $this->assertDatabaseHas('plans', ['course_id' => $draft->id, 'status' => 'active', 'checkout_mode' => 'manual']);
    $copy = $draft->contents()->sole();
    $this->get(route('preview.material.page', [$draft, $copy->id, $copy->pages()->sole()->id, 'v' => $copy->file_version]))
        ->assertOk()->assertContent($bytes);
    $this->app->instance('env', 'production');
    expect(app(SchoolStorage::class)->diskForPath($settings, $cover))->toBeInstanceOf(AwsS3V3Adapter::class);
});

test('catalog identifies missing media, keeps tracking other imports and retries the same drafts', function (): void {
    Queue::fake([CopyLicensedCourse::class, PrepareCatalogPages::class]);
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $disk = schoolMediaDisk($official);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $source = Course::factory()->for($official)->create();
    $material = Content::factory()->for($source)->create(['access_level' => 'paid', 'material_format' => 'images']);
    $page = ContentPage::factory()->for($material)->create();
    $material->update(['status' => 'published']);
    $bytes = $disk->get($page->image_path);
    $cover = app(CourseFiles::class)->prefix($source).'covers/test.webp';
    $disk->put($cover, $bytes);
    $source->update(['cover_path' => $cover]);
    $plan = Plan::factory()->for($source)->active()->create();
    $plan->contents()->attach($material, ['school_id' => $official->id, 'course_id' => $source->id]);
    $other = Course::factory()->for($official)->create();
    partnerCatalogPlan($other);
    $ids = [];
    foreach ([$source, $other] as $course) {
        $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
        app(PartnerCatalog::class)->publish($offer, 'available', true);
        $ids[] = $offer->id;
    }
    $materials = app(CatalogMaterials::class);
    $job = Queue::pushed(PrepareCatalogPages::class)->sole();
    $job->handle($materials);
    $disk->delete([$page->image_path, $cover]);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    Queue::assertPushed(PrepareCatalogPages::class, 1);
    $catalog = Livewire::test(PartnerCatalogPage::class)->set('selection', $ids)->call('add');
    Queue::assertPushed(CopyLicensedCourse::class, 2);
    $imports = $catalog->get('imports');
    DB::table('catalog_materials')->update(['snapshot' => null, 'revision' => null]);
    $import = app(LicenseImport::class);
    $import->run($imports[$ids[0]]);
    $catalog->call('progress')->assertSee('Estamos construindo sua escola')->assertDontSee('Voltar ao catálogo')
        ->assertSee('wire:poll.2s="progress"', false)->assertNoRedirect();
    $import->run($imports[$ids[1]]);
    $catalog->call('progress')->assertSee('Adicionado')->assertSee('Não foi possível acessar a apostila')
        ->assertSee('Tentar novamente os que falharam')->assertNoRedirect();
    $disk->put($page->image_path, $bytes);
    $job->handle($materials);
    $catalog->call('add');
    $import->run($imports[$ids[0]]);
    $catalog->call('progress')->assertSee('Não foi possível acessar a capa')->assertDontSee('Somente conteúdo');
    $disk->put($cover, $bytes);
    $catalog->call('add');
    $import->run($imports[$ids[0]]);

    $catalog->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    $this->assertDatabaseCount('licensing_imports', 2);
    expect($partner->courses()->count())->toBe(2);
    $this->assertDatabaseHas('licensing_imports', ['id' => $imports[$ids[0]], 'state' => 'complete', 'failure_code' => null]);
});

test('reopening the first selection waits for the entire batch even after one course is ready', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official);
    $partner = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    app(SchoolWallet::class)->enroll($partner);
    $ids = [];
    foreach (Course::factory()->for($official)->count(2)->create() as $course) {
        partnerCatalogPlan($course);
        partnerCatalogPlan($course);
        $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
        app(PartnerCatalog::class)->publish($offer, 'available', true);
        $ids[] = $offer->id;
    }
    $admin = User::factory()->hasAttached($partner)->create();
    $this->actingAs($admin)->withSession(['school_context_id' => $partner->id]);
    Queue::fake([CopyLicensedCourse::class]);

    $imports = Livewire::test(PartnerCatalogPage::class)->set('selection', $ids)->call('add')->get('imports');
    app(LicenseImport::class)->run($imports[$ids[0]]);
    $this->get(PartnerDashboard::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $page = Livewire::test(PartnerCatalogPage::class)->assertSee('Estamos construindo sua escola')
        ->assertSee('Cursos adicionados · 1 de 2')
        ->assertDontSee('Selecionar')->assertDontSee('Voltar ao catálogo')->call('progress')->assertNoRedirect();

    auth()->logout();
    app(LicenseImport::class)->run($imports[$ids[1]]);
    $this->actingAs($admin)->withSession(['school_context_id' => $partner->id]);
    expect($partner->courses()->publiclyVisible()->count())->toBe(2);
    expect(Plan::where('school_id', $partner->id)->where('status', 'active')->where('checkout_mode', 'manual')
        ->whereNull('checkout_url')->whereNull('pix_code')->count())->toBe(4);
    $page->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    $this->get(PartnerSalesPage::getUrl())->assertOk()->assertSeeText('Configurar meus cursos')->assertSee('fi-sidebar-nav');
    Queue::assertPushed(CopyLicensedCourse::class, 2);
});

test('the production catalog keeps one pending job for repeated requests until a worker runs', function (): void {
    [$official] = partnerOfficial();
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $this->app->instance('env', 'production');
    config(['queue.default' => 'database']);

    $id = $catalog->add($partner->id, $offer->id, $offer->refresh()->revision, false);
    $repeat = $catalog->add($partner->id, $offer->id, $offer->revision, false);
    defer()->invoke();

    expect($repeat)->toBe($id);
    $this->assertDatabaseHas('licensing_imports', ['id' => $id, 'state' => 'pending']);
    $this->assertDatabaseCount('jobs', 1);
    $this->get(PartnerDashboard::getUrl())->assertRedirect(PartnerCatalogPage::getUrl());
    $this->get(PartnerCatalogPage::getUrl())->assertOk()->assertSeeText('Estamos construindo sua escola')
        ->assertDontSee('fi-sidebar-nav')->assertDontSeeText(['Selecionar', 'Adicionar à escola', 'Voltar ao catálogo']);
});

test('a partner imports two drafts at zero, publishes one and consumes ten to nine to eight exactly once', function (): void {
    fakeSchoolStorage(false);
    [$official,$root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $wallet = app(SchoolWallet::class);
    $partner = School::factory()->create(['name' => 'Escola Piloto', 'whatsapp' => '5511999991234', 'whatsapp_verified_at' => now(), 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $wallet->enroll($partner);
    $user = User::factory()->hasAttached($partner)->create();
    $source = Course::factory()->for($official)->create(['title' => 'Auxiliar Administrativo']);
    $design = ['version' => 1, 'palette' => 'orange', 'icon' => 'briefcase', 'category' => 'Carreira'];
    $source->update(['cover_design' => $design]);
    $video = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    foreach (['Básico', 'Avançado'] as $name) {
        $plan = Plan::factory()->for($source)->active()->create(['name' => $name]);
        $plan->contents()->attach($video, ['school_id' => $official->id, 'course_id' => $source->id]);
    }
    $other = Course::factory()->for($official)->create(['title' => 'Informática']);
    $material = Content::factory()->for($other)->create(['access_level' => 'paid', 'material_format' => 'images']);
    ContentPage::factory()->for($material)->create();
    $material->update(['status' => 'published']);
    partnerCatalogPlan($other, $material);
    $ids = [];
    foreach ([$source, $other] as $origin) {
        $offer = app(LicensingOfferWriter::class)->save($origin, ['headline' => $origin->title, 'selection_mode' => 'all']);
        app(PartnerCatalog::class)->publish($offer, 'available', true);
        $ids[] = $offer->id;
    }
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    Livewire::test(PartnerCatalogPage::class)->assertOk()->assertSee('Auxiliar Administrativo')
        ->assertSee('data-palette="orange"', false)->assertSee('Carreira')
        ->set('selection', $ids)->call('add')->call('add')->assertHasNoErrors()
        ->assertDontSee('Curso pronto para venda')->assertDontSee('Somente conteúdo')
        ->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    expect(DB::table('licensing_imports')->pluck('state')->all())->toBe(['complete', 'complete']);
    $this->assertDatabaseCount('licensing_orders', 0);
    expect($partner->courses()->count())->toBe(2);
    $course = $partner->courses()->where('title', $source->title)->firstOrFail();
    expect($course->cover_design)->toEqual($design);
    $course->update(['cover_design' => ['palette' => 'purple'] + $design]);
    expect($source->refresh()->cover_design)->toEqual($design);
    $otherDraft = $partner->courses()->where('title', $other->title)->firstOrFail();
    expect($otherDraft->plans()->sole()->status)->toBe('active');
    expect(schoolMediaDisk($official)->allFiles('official'))->toHaveCount(1);
    expect($course->plans()->whereNull('checkout_url')->where('checkout_mode', 'manual')->where('status', 'active')->count())->toBe(2);
    expect($partner->refresh()->certificate_template_front_path)->toBeNull();
    configureSchoolCertificate($official, true);
    $basic = $course->plans()->where('name', 'Básico')->firstOrFail();
    $advanced = $course->plans()->where('name', 'Avançado')->sole();
    Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)
        ->set("rows.$basic->id.checkout_mode", 'external')
        ->set("rows.$advanced->id.checkout_mode", 'external')
        ->set("rows.$basic->id.url", 'https://checkout.example.test/pay')
        ->set("rows.$advanced->id.url", 'https://checkout.example.test/pay')
        ->call('publish')->assertHasErrors('duplicates')->assertSeeText('Conferi os links repetidos');
    expect($course->refresh()->status)->toBe('draft')
        ->and($course->plans()->whereNotNull('checkout_url')->exists())->toBeFalse();
    Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)->assertOk()
        ->set("rows.$basic->id.checkout_mode", 'external')
        ->set("rows.$advanced->id.checkout_mode", 'external')
        ->set("rows.$basic->id.url", 'https://user:pass@checkout.example.test')->call('save')->assertHasErrors(["rows.$basic->id.url"])
        ->set("rows.$basic->id.certificate_hours", 80)
        ->set("rows.$basic->id.url", 'https://checkout.example.test/pay')->call('save')->assertHasNoErrors()->call('publish')->assertHasNoErrors();
    expect($course->refresh()->status)->toBe('published');
    expect($course->plans()->where('status', 'active')->count())->toBe(1);
    expect($otherDraft->refresh()->status)->toBe('draft');
    expect($partner->refresh()->certificate_layout_map)->toEqual($official->certificate_layout_map);
    expect($partner->certificate_template_back_path)->not->toBeNull()->not->toBe($official->certificate_template_back_path);
    expect(app(SchoolStorage::class)->settings($partner->id))->toBeNull();
    $this->get(route('public.course', [$partner->slug, $course->slug]))->assertOk()->assertDontSee('checkout.example.test');
    $this->get(route('filament.admin.pages.dashboard'))->assertRedirect(PartnerDashboard::getUrl());
    $this->get(PartnerDashboard::getUrl())->assertOk()->assertSee('Início')->assertSee('Copiar link')->assertSee('Continuar configuração');
    $this->get(PartnerCredits::getUrl())->assertOk();
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $wallet->adjust($partner->id, 10, null, (string) Str::uuid(), 'Piloto');
    Livewire::withQueryParams(['section' => 'schools'])->test(PartnerSettings::class)->call('setIntegrationAccess', $partner->id, true);
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendEmail')->times(3)->withArgs(fn (School $sender, string $email, string $subject, string $text, string $html): bool => $sender->is($partner) && str_contains($html, 'Escola Piloto'));
    $writer = app(EnrollmentWriter::class);
    $manual = $writer->create($user, ['name' => 'Aluno Manual', 'email' => 'manual@example.test', 'whatsapp' => '+5527999999001', 'course_id' => $course->id, 'plan_id' => $basic->id, 'command_id' => 'manual']);
    expect($manual->refresh()->delivery['email']['status'])->toBe('accepted')
        ->and($manual->certificate_hours)->toBe(80);
    expect($wallet->balance($partner->id))->toBe(9);
    $page = Livewire::test(PartnerPayments::class)->call('connect')->assertSee('Aguardando teste');
    $hook = $partner->enrollmentWebhooks()->sole();
    $url = route('api.enrollment-webhooks.store', $hook->key);
    $payload = ['customer' => ['name' => 'Aluno Webhook', 'email' => 'hook@example.test', 'phone' => '+5527999999002'], 'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'order1'], 'items' => [['product_id' => '123', 'offer_id' => '456', 'type' => 'main'], ['product_id' => '2', 'offer_id' => '3', 'type' => 'bump']], 'links' => ['checkout' => null]];
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('test', true);
    $this->assertDatabaseCount('payment_offer_mappings', 0);
    $page->set('product', '123')->set('offer', '456')->set('plan', $basic->id)->call('link')->assertHasNoErrors()->assertSee('Teste recebido');
    $secret = Str::random(40);
    config(["eduflow.integrations.kavoo_verified_relays.$partner->id.$hook->id" => $secret]);
    $page->call('activate')->assertHasNoErrors();
    $this->postJson($url, $payload)->assertUnauthorized();
    $sign = fn (array $body): array => ['X-EduFlow-Signature' => hash_hmac('sha256', $partner->id.'.'.$hook->id.'.'.json_encode($body), $secret)];
    $pending = array_replace($payload, ['status' => ['code' => 'PIX_CREATED']]);
    $this->postJson($url, $pending, $sign($pending))->assertUnprocessable();
    foreach (['quiz', 'abandoned', 'test', 'refunded'] as $type) {
        $invalid = array_replace($payload, ['event' => $type]);
        $this->postJson($url, $invalid, $sign($invalid))->assertUnprocessable();
    }
    $this->postJson($url, $payload, $sign($payload))->assertStatus(207)->assertJsonPath('results.1.reason', 'Oferta não vinculada.');
    $this->postJson($url, $payload, $sign($payload))->assertStatus(207)->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('school_credit_uses', 2);
    expect(Enrollment::where('plan_id', $basic->id)->where('certificate_hours', 80)->count())->toBe(2);
    expect($wallet->balance($partner->id))->toBe(8);
    $advanced = $course->plans()->where('name', 'Avançado')->sole();
    Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)
        ->set("rows.$advanced->id.url", 'https://checkout.example.test/advanced')->call('save')->call('publish')->assertHasNoErrors();
    $purchase = EnrollmentWebhookPurchase::sole();
    $page->set('product', '2')->set('offer', '3')->set('plan', $advanced->id)->call('link')->assertHasNoErrors()->call('retry', $purchase->id)->assertHasNoErrors();
    expect($wallet->balance($partner->id))->toBe(7);
    $this->postJson($url, $payload, $sign($payload))->assertOk()->assertJsonPath('created', false);
    $manualPayment = array_replace($payload, ['customer' => ['name' => 'Aluno Manual', 'email' => 'manual@example.test', 'phone' => '+5527999999001'], 'transaction' => ['code' => 'manual-payment'], 'items' => [$payload['items'][0]]]);
    $this->postJson($url, $manualPayment, $sign($manualPayment))->assertJsonPath('results.0.status', 'pending');
    $page->call('$refresh')->assertSee('Conferir matrícula existente');
    $this->assertDatabaseCount('school_credit_uses', 3);
    $this->get(MyLicenses::getUrl())->assertForbidden();
    $copy = $course->contents()->sole();
    $original = $copy->only(['title', 'video_url']);
    $revision = DB::table('partner_revisions')->where('content_id', $copy->id)->value('id');
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    app(CourseRecordWriter::class)->save($source, Content::class, ['title' => 'Aula revisada', 'video_url' => 'https://www.youtube.com/watch?v=H9vcvSoHOfg'], $video);
    expect($copy->refresh()->only(['title', 'video_url']))->toBe($original);
    $this->assertDatabaseCount('licensing_imports', 2);
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    app(LicenseImport::class)->prepare($course->courseLicenses()->sole()->schoolLicense, 'manual-update', $course->id, update: true);
    expect($copy->refresh()->title)->toBe('Aula revisada');
    app(PartnerRevisions::class)->restore($course, $revision);
    expect($copy->refresh()->only(['title', 'video_url']))->toBe($original);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $lot = DB::table('school_credit_lots')->where('school_id', $partner->id)->sole();
    $wallet->reverse($partner->id, $lot->id, 'Estorno');
    $wallet->reverse($partner->id, $lot->id, 'Estorno');
    $this->assertDatabaseCount('enrollments', 3);
    expect(DB::table('school_credit_units')->where('state', 'debt')->count())->toBe(3);
    $wallet->adjust($partner->id, 4, null, (string) Str::uuid(), 'Reposição');
    expect($wallet->balance($partner->id))->toBe(1);
    expect($wallet->reconcile($partner->id))->toBeTrue();
});

test('cancelling an enrollment returns a welcome credit only when allowed at redemption', function (bool $recoverable, int $balance, string $outcome): void {
    [$official, $root] = partnerOfficial();
    $settings = Livewire::test(PartnerSettings::class)
        ->assertSet('options.policy.free', false)
        ->set('options.welcome', 'manual')->set('options.quantity', 1)->set('options.validity', 30)
        ->set('options.policy.free', $recoverable)->call('configure')->assertHasNoErrors();
    $school = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($school);
    $user = User::factory()->hasAttached($school)->create(['whatsapp' => '5511999995678', 'whatsapp_verified_at' => now()]);
    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    $credits = Livewire::test(PartnerCredits::class);
    if ($recoverable) {
        $credits->assertDontSee('Créditos de uso único');
    } else {
        $credits->assertSee('Créditos de uso único');
    }
    $credits->set('document', '52998224725')->call('redeem', true)->assertHasNoErrors();
    $license = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    $enrollment = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger = app(CreditLedger::class);
    $ledger->consume($enrollment);
    expect($wallet->balance($school->id))->toBe(0);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $settings->set('options.policy.free', ! $recoverable)->call('configure')->assertHasNoErrors();
    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);

    expect($ledger->recoveryPreview($enrollment)[0]['eligible'])->toBe($recoverable);
    app(EnrollmentWriter::class)->cancel($user, $enrollment, 'Solicitação do aluno');

    expect($enrollment->refresh()->status)->toBe('cancelled');
    expect($wallet->balance($school->id))->toBe($balance);
    $this->assertDatabaseHas('school_credit_uses', ['enrollment_id' => $enrollment->id, 'outcome' => $outcome]);
    expect($wallet->reconcile($school->id))->toBeTrue();
})->with(['single use' => [false, 0, 'retained'], 'recovery enabled' => [true, 1, 'recovered']]);

test('welcome credits require each confirmed contact even on a direct redemption request', function (string $pending, string $notice): void {
    partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.welcome', 'automatic')
        ->set('options.quantity', 5)->call('configure')->assertHasNoErrors();
    $school = School::factory()->create([
        'partner_since' => now(), 'whatsapp' => '5511999991234', 'whatsapp_verified_at' => $pending === 'support' ? null : now(),
    ]);
    $owner = User::factory()->hasAttached($school)->create([
        'email_verified_at' => $pending === 'email' ? null : now(),
        'whatsapp' => '5511999995678', 'whatsapp_verified_at' => $pending === 'personal' ? null : now(),
    ]);
    $this->actingAs($owner)->withSession(['school_context_id' => $school->id]);

    Livewire::test(PartnerCredits::class)->assertSeeText($notice)->assertDontSeeText('Resgatar créditos')
        ->set('document', '52998224725')->call('redeem', false)->assertHasErrors('document');

    $this->assertDatabaseCount('welcome_credit_contacts', 0);
    $this->assertDatabaseCount('school_credit_lots', 0);
})->with([
    'unconfirmed email' => ['email', 'Confirme no perfil seu e-mail'],
    'unconfirmed personal number' => ['personal', 'Confirme no perfil seu WhatsApp pessoal'],
    'unconfirmed support number' => ['support', 'Confirmar WhatsApp de suporte'],
]);

test('welcome contacts stay reserved after changes and cannot be reused in either WhatsApp role', function (string $email, string $personal, string $support): void {
    partnerOfficial();
    Livewire::test(PartnerSettings::class)->set('options.welcome', 'manual')
        ->set('options.quantity', 5)->call('configure')->assertHasNoErrors();
    $first = School::factory()->create(['partner_since' => now(), 'whatsapp' => '5511999991111', 'whatsapp_verified_at' => now()]);
    $owner = User::factory()->hasAttached($first)->create([
        'email' => 'first@example.test', 'whatsapp' => '5511999992222', 'whatsapp_verified_at' => now(),
    ]);
    $this->actingAs($owner)->withSession(['school_context_id' => $first->id]);
    Livewire::test(PartnerCredits::class)->set('document', '52998224725')->call('redeem', true)->assertHasNoErrors();
    $owner->forceFill(['email' => 'changed@example.test', 'whatsapp' => '5511999993333'])->save();
    $first->update(['whatsapp' => '5511999994444']);
    $second = School::factory()->create(['partner_since' => now(), 'whatsapp' => $support, 'whatsapp_verified_at' => now()]);
    $other = User::factory()->hasAttached($second)->create([
        'email' => $email, 'whatsapp' => $personal, 'whatsapp_verified_at' => now(),
    ]);
    $this->actingAs($other)->withSession(['school_context_id' => $second->id]);

    Livewire::test(PartnerCredits::class)->set('document', '04.252.011/0001-10')->call('redeem', true)
        ->assertHasErrors('document')->assertSeeText('Um dos contatos já foi utilizado');

    $this->assertDatabaseCount('welcome_credit_contacts', 3);
    $this->assertDatabaseMissing('school_credit_lots', ['school_id' => $second->id]);
})->with([
    'email regardless of case' => ['FIRST@example.test', '5511999995555', '5511999996666'],
    'personal' => ['second@example.test', '5511999992222', '5511999996666'],
    'support' => ['second@example.test', '5511999995555', '5511999991111'],
    'support as personal' => ['second@example.test', '5511999991111', '5511999996666'],
    'personal as support' => ['second@example.test', '5511999995555', '5511999992222'],
]);

test('welcome credits use a unique document across schools and modes', function (): void {
    [$official,$root] = partnerOfficial();
    $platform = app(PartnerPlatform::class);
    $wallet = app(SchoolWallet::class);
    foreach (['automatic', 'manual'] as $index => $mode) {
        $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
        $platform->configure(array_replace($platform->options(), ['welcome' => $mode, 'quantity' => 7, 'validity' => 3]));
        $school = School::factory()->create(['whatsapp' => '551199999123'.$index, 'whatsapp_verified_at' => now()]);
        $wallet->enroll($school);
        $user = User::factory()->hasAttached($school)->create(['whatsapp' => '551199999567'.$index, 'whatsapp_verified_at' => now()]);
        $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
        $page = Livewire::test(PartnerCredits::class)->set('document', '529.982.247-25')->call('redeem', $mode === 'manual');
        if ($index === 0) {
            $page->assertHasNoErrors();
            expect($wallet->balance($school->id))->toBe(7);
        } else {
            $page->assertHasErrors(['document']);
            expect($wallet->balance($school->id))->toBe(0);
        }
    }
    $this->assertDatabaseCount('school_credit_lots', 1);
    $beneficiary = DB::table('school_credit_lots')->sole()->school_id;
    $this->travel(5)->days();
    expect($wallet->reconcile($beneficiary))->toBeTrue();
    expect($wallet->balance($beneficiary))->toBe(0);
    $this->assertDatabaseHas('school_credit_entries', ['school_id' => $beneficiary, 'kind' => 'expire', 'delta' => -7]);
});

test('an invitation to a provisioned school requires the matching existing account', function (bool $local): void {
    partnerOfficial();
    if ($local) {
        $this->app->instance('env', 'local');
        config(['eduflow.licensing.auto_confirm_registration' => true]);
    }
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    $recipient = User::factory()->create();
    $other = User::factory()->create();
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $email, string $subject, string $body) use (&$token): bool {
        preg_match('~/confirmar/([a-zA-Z0-9]+)~', $body, $matches);
        $token = $matches[1];

        return true;
    });
    Livewire::test(PartnerSettings::class)->call('choose', $school->id)->set('invite', ['name' => $recipient->name, 'email' => $recipient->email])->call('sendInvite')->assertHasNoErrors();
    $this->actingAs($other)->get(route('partner.confirm', $token))->assertOk()
        ->assertSee('Sair da conta atual')->assertDontSee('Confirmar e acessar a escola');
    $this->post(route('partner.activate', $token), ['_token' => csrf_token()])->assertForbidden();
    $this->actingAs($recipient)->get(route('partner.confirm', $token))->assertOk()->assertSee('Confirmar e acessar a escola');
    $this->actingAs($recipient)->post(route('partner.activate', $token), ['_token' => csrf_token()])->assertRedirect();
    expect($recipient->schools()->sole()->is($school))->toBeTrue()
        ->and($recipient->fresh()->password)->toBe($recipient->password);
    $this->assertDatabaseCount('schools', 2);
})->with(['regular' => false, 'local automatic signup' => true]);

test('combos require full payment per origin and a commercial block preserves existing access', function (): void {
    fakeSchoolStorage(false);
    [$official,$root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $school = School::factory()->create(['integrations_access' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($school);
    $user = User::factory()->hasAttached($school)->create();
    $wallet->adjust($school->id, 1, null, (string) Str::uuid(), 'Teste');
    $catalog = app(PartnerCatalog::class);
    foreach (['Arquitetura', 'Design'] as $title) {
        $course = Course::factory()->for($official)->create(['title' => $title]);
        Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
        $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $title, 'selection_mode' => 'all']);
        $catalog->publish($offer, 'available');
        $offers[] = $offer->refresh();
    }
    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    foreach ($offers as $offer) {
        $catalog->add($school->id, $offer->id, $offer->revision, false);
    }
    $target = $school->courses()->oldest('id')->firstOrFail();
    $license = SchoolLicense::where('offer_id', $offer->id)->sole();
    app(LicenseImport::class)->prepare($license, 'combo', $target->id, confirm: true);
    expect($target->courseLicenses()->count())->toBe(2);
    $external = app(CourseRecordWriter::class)->save($target, Content::class, ['type' => 'pdf', 'title' => 'Leitura', 'access_level' => 'public', 'material_format' => 'external', 'external_material_url' => 'https://example.test/apoio', 'status' => 'published']);
    expect($external->external_material_url)->toBe('https://example.test/apoio');
    $plan = Plan::factory()->for($target)->active()->create();
    foreach ($target->contents()->where('type', 'video')->get() as $video) {
        $plan->contents()->attach($video, ['school_id' => $school->id, 'course_id' => $target->id]);
    }
    configureSchoolCertificate($school);
    app(CoursePublishing::class)->publish($target);
    $this->get(route('public.course', [$school->slug, $target->slug, 'apostilas', $external->id]))->assertOk()->assertSee('https://example.test/apoio');
    $writer = app(EnrollmentWriter::class);
    $input = ['name' => 'Ana Castro', 'email' => 'ana@example.test', 'whatsapp' => '+5527999999011', 'course_id' => $target->id, 'plan_id' => $plan->id, 'command_id' => 'combo'];
    expect(fn () => $writer->create($user, $input))->toThrow(ValidationException::class);
    expect($wallet->balance($school->id))->toBe(1);
    $this->assertDatabaseCount('school_credit_uses', 0);
    $this->assertDatabaseCount('enrollments', 0);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $wallet->adjust($school->id, 3, null, (string) Str::uuid(), 'Teste');
    $catalog->restrict($school->id, $offer->id, 'partial', 'Retirada');
    $this->actingAs($user)->withSession(['school_context_id' => $school->id]);
    $connections = $this->mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andThrow(new RuntimeException('Falha simulada'));
    $connections->shouldReceive('sendEmail')->once();
    $enrollment = $writer->create($user, $input);
    expect($enrollment->refresh()->delivery['email']['status'])->toBe('failed');
    $this->travel(2)->minutes();
    Livewire::test(PartnerDashboard::class)->assertSee('Reenviar acesso')->call('resend', $enrollment->id)->assertHasNoErrors();
    expect($enrollment->refresh()->delivery['email']['status'])->toBe('accepted');
    expect($wallet->balance($school->id))->toBe(2);
    $this->assertDatabaseCount('school_credit_uses', 2);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $catalog->restrict($school->id, $offer->id, 'commercial', 'Pausa');
    expect(app(LicenseBalance::class)->capacity($target->fresh()))->toBe(0);
    expect($enrollment->refresh()->status)->toBe('active');
});

test('verified paid packages fund only the confirmed partner wallet and refund once', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    config(['eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.paid_provider_verified' => true]);
    [$official] = partnerOfficial();
    $secret = Str::random(40);
    $official->forceFill(['licensing_payment_secret' => $secret, 'licensing_payment_account' => 'synthetic-account'])->save();
    $partner = School::factory()->create();
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($partner);
    Course::factory()->for($partner)->create();
    $buyer = User::factory()->hasAttached($partner)->create();
    $course = Course::factory()->for($official)->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create(['enabled' => true]);
    $package = LicensingPackage::factory()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
    PaymentOfferMapping::factory()->create(['school_id' => $official->id, 'plan_id' => null, 'purpose' => 'licensing', 'licensing_package_id' => $package->id, 'external_offer_id' => 'PACK']);
    $hook = EnrollmentWebhook::factory()->create(['school_id' => $official->id, 'enabled' => true, 'identification_strategy' => 'offer_only']);
    Livewire::test(PartnerSettings::class)->set('options.packages', [$package->id])->call('configure')->assertHasNoErrors();
    $this->actingAs($buyer)->withSession(['school_context_id' => $partner->id]);
    $this->get(PartnerCredits::getUrl())->assertOk()->assertSee('Comprar créditos');
    $body = ['event' => 'approved', 'event_id' => 'charge', 'transaction' => ['code' => 'sale', 'currency' => 'BRL'], 'customer' => ['name' => $buyer->name, 'email' => $buyer->email], 'items' => [['line_id' => 'one', 'offer_id' => 'PACK', 'amount_cents' => $package->price_cents]]];
    $send = function (array $payload) use ($hook, $secret) {
        $json = json_encode($payload);

        return $this->call('POST', route('api.enrollment-webhooks.store', $hook->key), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $secret)], $json);
    };
    $send($body)->assertStatus(202);
    expect($wallet->balance($partner->id))->toBe(0);
    $activation = app(LicenseActivation::class);
    $order = DB::table('licensing_orders')->sole();
    $activation->activate($activation->issue($order->id), $buyer, []);
    $activation->grantVerified($order->id);
    expect($wallet->balance($partner->id))->toBe($package->quantity);
    $this->assertDatabaseCount('license_credit_lots', 0);
    $this->assertDatabaseCount('school_credit_lots', 1);
    $body['event'] = 'refunded';
    $body['event_id'] = 'refund';
    $send($body)->assertStatus(202);
    $send($body);
    expect($wallet->balance($partner->id))->toBe(0);
    $this->assertDatabaseCount('school_credit_entries', 2);
    $this->assertDatabaseCount('enrollments', 0);
});

test('partner brand quota counts replacement images and preserves the current logo on failure', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $platform = app(PartnerPlatform::class);
    $platform->configure(array_replace($platform->options(), ['quota' => 1]));
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $upload = function (int $kb) use ($partner): void {
        app(CourseFiles::class)->withUploads($partner, function (callable $store) use ($partner, $kb): void {
            $file = UploadedFile::fake()->image('logo.png', 50, 50)->size($kb);
            $partner->refresh()->update(['logo_path' => $store($file, 'brand')]);
        });
    };
    $upload(700);
    $upload(710);
    $logo = $partner->refresh()->logo_path;
    expect(DB::table('partner_media')->where('purpose', 'brand')->sum('bytes'))->toBe(710 * 1024);
    expect(fn () => $upload(1100))->toThrow(ValidationException::class);
    expect($partner->refresh()->logo_path)->toBe($logo);
    schoolMediaDisk($official)->assertExists($logo);
    $this->get(route('student.logo', $partner->slug))->assertOk();
    SchoolStorageSetting::factory()->for($partner)->create();
    $this->get(route('student.logo', $partner->slug))->assertOk();
});

test('two schools reuse one protected revision and cannot read each other’s pages', function (): void {
    $storage = fakeSchoolStorage(false);
    [$official,$root] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    $course = Course::factory()->for($official)->create();
    $material = Content::factory()->for($course)->create(['access_level' => 'paid', 'material_format' => 'images']);
    ContentPage::factory()->for($material)->create();
    $material->update(['status' => 'published']);
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $offer->refresh();
    $disk = schoolMediaDisk($official);
    expect($disk->allFiles('official'))->toHaveCount(1);
    $unavailable = Mockery::mock(FilesystemAdapter::class);
    $unavailable->shouldNotReceive('readStream', 'put', 'fileExists');
    foreach ([0, 1] as $index) {
        $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
        $partner = School::factory()->create();
        app(SchoolWallet::class)->enroll($partner);
        $user = User::factory()->hasAttached($partner)->create();
        $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
        $storage->replaceDisk($settings, $unavailable);
        app(PartnerCatalog::class)->add($partner->id, $offer->id, $offer->revision, false);
        $storage->replaceDisk($settings, $disk);
        $draft = $partner->courses()->sole();
        expect($draft->licensing_import_pending)->toBeFalse();
        $content = $draft->contents()->sole();
        $page = $content->pages()->sole();
        $links[] = route('preview.material.page', [$draft, $content->id, $page->id, 'v' => $content->file_version]);
        $this->get($links[$index])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $pages[] = $page->id;
    }
    expect(schoolMediaDisk($official)->allFiles('official'))->toHaveCount(1);
    $this->get($links[0])->assertNotFound();
    $this->get(route('preview.material.page', [$draft, $content->id, $pages[0], 'v' => $content->file_version]))->assertNotFound();
    $duplicate = app(CourseDuplication::class)->duplicate($draft);
    $copy = $duplicate->contents()->sole();
    $this->get(route('preview.material.page', [$duplicate, $copy->id, $copy->pages()->sole()->id, 'v' => $copy->file_version]))->assertOk();
    expect(schoolMediaDisk($official)->allFiles('official'))->toHaveCount(1);
});

test('catalog preparation splits pages into batches and ignores superseded work', function (): void {
    Queue::fake([PrepareCatalogPages::class]);
    [$official] = partnerOfficial();
    fakeSchoolStorage(false);
    SchoolStorageSetting::factory()->for($official)->create();
    $course = Course::factory()->for($official)->create();
    $book = Content::factory()->for($course)->freeVisual()->create();
    foreach (range(2, 6) as $order) {
        ContentPage::factory()->for($book)->create(['sort_order' => $order]);
    }
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    Queue::assertPushed(PrepareCatalogPages::class, 2);
    $jobs = Queue::pushed(PrepareCatalogPages::class);
    $materials = app(CatalogMaterials::class);
    $jobs->first()->handle($materials);
    expect($book->pages()->whereNotNull('shared_material')->count())->toBe(5);

    app(CourseRecordWriter::class)->save($course, Content::class, ['title' => 'Versão nova'], $book);
    $jobs->last()->handle($materials);
    expect($book->pages()->whereNotNull('shared_material')->count())->toBe(5);
    $current = Queue::pushed(PrepareCatalogPages::class)->where('revision', '!=', $jobs->first()->revision);
    expect($current)->toHaveCount(2);
    foreach ($current as $job) {
        $job->handle($materials);
    }
    expect($book->pages()->whereNotNull('shared_material')->count())->toBe(6);
});

test('the catalog command resumes missing variants once and leaves existing partner revisions untouched', function (): void {
    Queue::fake([PrepareCatalogPages::class]);
    [$official, $root] = partnerOfficial();
    fakeSchoolStorage(false);
    SchoolStorageSetting::factory()->for($official)->create();
    $source = Course::factory()->for($official)->create();
    $book = Content::factory()->for($source)->freeVisual()->create(['title' => 'Primeira edição']);
    $page = $book->pages()->sole();
    $reading = app(CourseFiles::class)->prefix($source).'material-pages/reading.webp';
    $page->update(['reading_path' => $reading]);
    $disk = schoolMediaDisk($official);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    Queue::assertPushed(PrepareCatalogPages::class, 1);
    expect($page->fresh()->shared_material)->toBeNull();
    $this->artisan('eduflow:prepare-catalog-materials')->assertFailed();
    expect($page->fresh()->shared_material)->toBeNull();

    $disk->put($reading, UploadedFile::fake()->image('reading.webp', 20, 40)->get());
    $this->artisan('eduflow:prepare-catalog-materials', ['--course' => $source->id])->assertSuccessful();
    $first = $page->fresh()->shared_material;
    expect($first['hashes']['reading_path'])->not->toBe($first['hashes']['image_path']);
    $offer->refresh();
    $import = function () use ($catalog, $offer): Content {
        $partner = School::factory()->create();
        app(SchoolWallet::class)->enroll($partner);
        $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
        $catalog->add($partner->id, $offer->id, $offer->revision, false);

        return $partner->courses()->sole()->contents()->sole();
    };
    $original = $import();
    $originalPath = $original->pages()->sole()->reading_path;
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    app(CourseRecordWriter::class)->save($source, Content::class, ['title' => 'Segunda edição'], $book);
    $this->artisan('eduflow:prepare-catalog-materials')->assertSuccessful();
    expect($page->fresh()->shared_material['fingerprint'])->not->toBe($first['fingerprint']);
    $updated = $import();
    expect($original->refresh()->title)->toBe('Primeira edição');
    expect($original->pages()->sole()->reading_path)->toBe($originalPath);
    expect($updated->title)->toBe('Segunda edição');
    expect($updated->licensedCopy()->source_revision)->not->toBe($original->licensedCopy()->source_revision);
    $this->assertDatabaseCount('licensing_imports', 2);
});

test('an automatic revision queued before the pause cannot overwrite a partner course', function (): void {
    [$official] = partnerOfficial();
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available');
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $id = $catalog->add($partner->id, $offer->id, $offer->refresh()->revision, false);
    $copy = $partner->courses()->sole()->contents()->sole();
    $original = $copy->only(['title', 'video_url', 'file_version']);
    $row = (array) DB::table('licensing_imports')->find($id);
    unset($row['id']);
    $row['state'] = 'pending';
    $row['completed_at'] = null;
    $row['command_id'] = 'queued-revision';
    $row['manifest'] = Crypt::encryptString(json_encode(['previous' => $copy->licensedCopy()->source_revision, 'content' => $copy->id]));
    $queued = DB::table('licensing_imports')->insertGetId($row);

    app(LicenseImport::class)->run($queued);

    $this->assertDatabaseHas('licensing_imports', ['id' => $queued, 'state' => 'failed', 'failure_code' => 'propagation_paused']);
    expect($copy->refresh()->only(['title', 'video_url', 'file_version']))->toBe($original);
    $this->assertDatabaseCount('partner_revisions', 1);
});

test('a failed publication leaves no partial copy of the official certificate', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    $source = Course::factory()->for($official)->create();
    partnerCatalogPlan($source);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $this->actingAs(User::factory()->hasAttached($school)->create())->withSession(['school_context_id' => $school->id]);
    app(PartnerCatalog::class)->add($school->id, $offer->id, $offer->refresh()->revision, true);
    $course = $school->courses()->sole();
    configureSchoolCertificate($official, true);
    $disk = schoolMediaDisk($official);
    $files = $disk->allFiles();
    $course->plans()->sole()->update(['status' => 'inactive']);

    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->callAction('publish')->assertHasErrors('plans');

    expect($course->fresh()->status)->toBe('draft');
    expect($school->fresh()->certificate_template_front_path)->toBeNull();
    expect($disk->allFiles())->toBe($files);
});

test('a partner can customize an inherited certificate and keep it on later imports', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official, true);
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    $offers = Course::factory()->count(2)->for($official)->create()->map(function (Course $course): LicensingOffer {
        partnerCatalogPlan($course);
        $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
        app(PartnerCatalog::class)->publish($offer, 'available', true);

        return $offer->refresh();
    });
    $this->actingAs(User::factory()->hasAttached($school)->create())->withSession(['school_context_id' => $school->id]);
    $catalog = app(PartnerCatalog::class);
    $catalog->add($school->id, $offers[0]->id, $offers[0]->revision, true);
    $inherited = $school->refresh()->certificate_template_front_path;
    $map = $school->certificate_layout_map;
    $map['hours']['align'] = 'right';
    $art = UploadedFile::fake()->image('personalizado.png', 1200, 840);
    $bytes = $art->get();

    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])
        ->assertSet('ready', true)
        ->fillForm(['template_front_path' => null])
        ->fillForm(['template_front_path' => [$art], 'reviewed_template' => true, 'layout_map' => $map])
        ->call('save')->assertHasNoFormErrors()->assertNotified('Modelo pronto para uso');

    $custom = $school->refresh()->certificate_template_front_path;
    expect($custom)->not->toBe($inherited)->toStartWith('schools/'.$school->id.'/');
    expect(app(CertificateMedia::class)->read($school, $custom, 'templates'))->toBe($bytes);
    $this->get(route('preview.school-certificate.test', [$school, 'front']))->assertOk();
    $this->get(route('preview.school-certificate.test', [$official, 'front']))->assertNotFound();
    $this->get(SchoolResource::getUrl('certificate-template', ['record' => $official]))->assertNotFound();
    $catalog->add($school->id, $offers[1]->id, $offers[1]->revision, true);
    expect($school->refresh()->certificate_template_front_path)->toBe($custom);
    expect($school->certificate_layout_map)->toEqual($map);
    expect($official->fresh()->certificate_layout_map['hours']['align'])->toBe('center');
});

test('a partner keeps the current certificate when the replacement exceeds the school quota', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $platform = app(PartnerPlatform::class);
    $platform->configure(array_replace($platform->options(), ['quota' => 1]));
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    configureSchoolCertificate($school);
    $original = $school->certificate_template_front_path;
    $this->actingAs(User::factory()->hasAttached($school)->create())->withSession(['school_context_id' => $school->id]);
    $png = UploadedFile::fake()->image('frente.png', 1000, 700)->get();
    $replacement = UploadedFile::fake()->createWithContent('nova.png', str_pad($png, 1024 * 1024));

    Livewire::test(ManageCertificateTemplate::class, ['record' => $school->id])
        ->fillForm(['template_front_path' => null])
        ->fillForm(['template_front_path' => [$replacement], 'reviewed_template' => true])
        ->call('save')->assertHasFormErrors(['layout_map'])->assertSee('Limite de personalização atingido');

    expect($school->refresh()->certificate_template_front_path)->toBe($original);
    $this->get(route('preview.school-certificate.test', [$school, 'front']))->assertOk();
});

test('partner inherits both sides only when the school has no artwork and can edit plan hours independently', function (bool $ownTemplate): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $school = School::factory()->create();
    app(SchoolWallet::class)->enroll($school);
    $source = Course::factory()->for($official)->create();
    $video = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    $plan = Plan::factory()->for($source)->active()->create();
    $plan->contents()->attach($video, ['school_id' => $official->id, 'course_id' => $source->id]);
    $plan->update(['certificate_hours' => 40]);
    configureSchoolCertificate($official, true);
    if ($ownTemplate) {
        configureSchoolCertificate($school);
    }
    $originalFront = $school->certificate_template_front_path;
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin)->withSession(['school_context_id' => $school->id]);
    app(PartnerCatalog::class)->add($school->id, $offer->id, $offer->refresh()->revision, true);
    $course = $school->courses()->sole();
    $writer = app(CourseRecordWriter::class);
    $school->refresh();
    $localPlan = $course->plans()->sole();
    expect($localPlan->certificate_hours)->toBe(40);
    $writer->save($course, Plan::class, ['certificate_hours' => 80], $localPlan);
    expect($localPlan->refresh()->certificate_hours)->toBe(80)
        ->and($plan->refresh()->certificate_hours)->toBe(40);
    if ($ownTemplate) {
        expect($school->certificate_template_front_path)->toBe($originalFront)
            ->and($school->certificate_template_back_path)->toBeNull();
    } else {
        expect($school->certificate_layout_map)->toEqual($official->certificate_layout_map);
        $media = app(CertificateMedia::class);
        foreach (['front', 'back'] as $side) {
            $key = 'certificate_template_'.$side.'_path';
            expect($school->$key)->toStartWith('schools/'.$school->id.'/')
                ->and($media->read($school, $school->$key, 'templates'))->toBe($media->read($official, $official->$key, 'templates'));
        }
    }
    expect(DB::table('partner_media')->where('school_id', $school->id)->where('purpose', 'brand')->count())->toBe($ownTemplate ? 1 : 2);
})->with([true, false]);

test('the catalog blocks an unprepared workbook before creating a license or a draft and allows the superadmin to retry', function (): void {
    Queue::fake([PrepareCatalogPages::class, CopyLicensedCourse::class]);
    fakeSchoolStorage(false);
    [$official, $root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $course = Course::factory()->for($official)->create();
    $book = Content::factory()->for($course)->freeVisual()->create(['access_level' => 'paid']);
    partnerCatalogPlan($course, $book);
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    $catalog->publish($offer, 'available', true);
    $offer->refresh();
    $job = Queue::pushed(PrepareCatalogPages::class)->sole();
    Livewire::test(ManageLicensing::class, ['record' => $course->id])->assertSee('Em preparação');
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $user = User::factory()->hasAttached($partner)->create();
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    Livewire::test(PartnerCatalogPage::class)->assertSee('Em preparação')->assertDontSee('id="offer-'.$offer->id.'"', false)
        ->set('selection', [$offer->id])->call('add')->assertHasErrors('selection')->assertDontSee('wire:poll.2s="progress"', false);
    expect(fn () => $catalog->add($partner->id, $offer->id, $offer->revision, true))->toThrow(ValidationException::class);
    expect($partner->courses()->count())->toBe(0);
    $this->assertDatabaseCount('licensing_imports', 0);
    $this->assertDatabaseCount('school_licenses', 0);
    Queue::assertNotPushed(CopyLicensedCourse::class);
    $this->artisan('eduflow:prepare-catalog-materials --queue')->assertSuccessful();
    Queue::assertPushed(PrepareCatalogPages::class, 1);
    $job->failed(new RuntimeException);
    Livewire::test(PartnerCatalogPage::class)->assertSee('Temporariamente indisponível');
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    Livewire::test(ManageLicensing::class, ['record' => $course->id])->assertSee('Erro na preparação')
        ->call('retryMaterials')->assertSee('Em preparação');
    Queue::assertPushed(PrepareCatalogPages::class, 2);
    Queue::pushed(PrepareCatalogPages::class)->last()->handle(app(CatalogMaterials::class));
    $job->failed(new RuntimeException);
    Livewire::test(ManageLicensing::class, ['record' => $course->id])->assertSee('Disponível no catálogo');
    $this->actingAs($user)->withSession(['school_context_id' => $partner->id]);
    Livewire::test(PartnerCatalogPage::class)->assertSee('id="offer-'.$offer->id.'"', false);
});

test('catalog updates keep the previous complete workbook available until every new page is ready', function (): void {
    Queue::fake([PrepareCatalogPages::class]);
    fakeSchoolStorage(false);
    [$official, $root] = partnerOfficial();
    SchoolStorageSetting::factory()->for($official)->create();
    $source = Course::factory()->for($official)->create();
    $book = Content::factory()->for($source)->freeVisual()->create(['title' => 'Edição publicada', 'access_level' => 'paid']);
    partnerCatalogPlan($source, $book);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $offer->refresh();
    $materials = app(CatalogMaterials::class);
    Queue::pushed(PrepareCatalogPages::class)->sole()->handle($materials);
    foreach (range(2, 6) as $order) {
        ContentPage::factory()->for($book)->create(['sort_order' => $order]);
    }
    app(CourseRecordWriter::class)->save($source, Content::class, ['title' => 'Nova edição'], $book);
    $jobs = Queue::pushed(PrepareCatalogPages::class)->slice(1);
    expect($jobs)->toHaveCount(2);
    $jobs->last()->handle($materials);
    Livewire::test(ManageLicensing::class, ['record' => $source->id])->assertSee('última versão pronta');
    $import = function () use ($offer, $root, $official): Content {
        $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
        $partner = School::factory()->create();
        app(SchoolWallet::class)->enroll($partner);
        $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
        Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();

        return $partner->courses()->sole()->contents()->sole();
    };
    $previous = $import();
    expect($previous->title)->toBe('Edição publicada')->and($previous->pages)->toHaveCount(1);
    $jobs->first()->handle($materials);
    $current = $import();
    expect($current->title)->toBe('Nova edição')->and($current->pages)->toHaveCount(6);
    expect($previous->fresh()->pages)->toHaveCount(1);
    expect($current->licensedCopy()->source_revision)->not->toBe($previous->licensedCopy()->source_revision);
});

test('a legacy catalog with 380 prepared pages avoids individual page reads on import, publication and checkout', function (): void {
    $storage = fakeSchoolStorage(false);
    [$official, $root] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    $source = Course::factory()->for($official)->create();
    $books = Content::factory()->count(10)->for($source)->freeVisual()->create(['access_level' => 'paid']);
    Content::factory()->count(47)->for($source)->freeVideo()->create();
    foreach ($books as $book) {
        foreach (range(2, 38) as $order) {
            ContentPage::factory()->for($book)->create(['sort_order' => $order, 'width' => 32, 'height' => 32]);
        }
    }
    partnerCatalogPlan($source, $books->first());
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $this->assertDatabaseCount('catalog_materials', 10);
    DB::table('catalog_materials')->delete();
    Queue::fake([PrepareCatalogPages::class]);
    $disk = $storage->disk($settings);
    $unavailable = Mockery::mock(FilesystemAdapter::class);
    $unavailable->shouldNotReceive('readStream', 'put', 'fileExists', 'copy');
    $storage->replaceDisk($settings, $unavailable);
    $this->artisan('eduflow:prepare-catalog-materials --queue')->assertSuccessful();
    $this->assertDatabaseCount('catalog_materials', 10);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $catalog = Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $course = $partner->courses()->sole();
    $catalog->call('progress')->assertRedirect(PartnerDashboard::getUrl());
    expect($course->contents()->count())->toBe(57);
    expect(ContentPage::where('school_id', $partner->id)->where('image_path', 'like', '%/shared-material/%')->count())->toBe(380);
    Queue::assertNotPushed(PrepareCatalogPages::class);

    $storage->replaceDisk($settings, $disk);
    preparePartnerCourseForPublication($partner, $course);

    $tracked = Mockery::mock(FilesystemAdapter::class);
    $tracked->shouldReceive('readStream')->andReturnUsing(function (string $path) use ($disk) {
        expect($path)->not->toContain('/shared-material/');

        return $disk->readStream($path);
    });
    $tracked->shouldReceive('files')->times(10)->andReturnUsing($disk->files(...));
    $storage->replaceDisk($settings, $tracked);
    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])->mountAction('publish')
        ->assertMountedActionModalSee(['Publicar curso', 'Conferindo os conteúdos, os planos e o certificado.']);
    DB::enableQueryLog();
    $editor->callMountedAction()->assertHasNoActionErrors()->assertNotified('Curso publicado');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBeLessThan(380);
    expect($course->refresh()->status)->toBe('published');

    $plan = $course->plans()->sole();
    $plan->update(['checkout_mode' => 'external', 'checkout_url' => 'https://checkout.example.test/curso']);
    $url = route('public.checkout', [$partner->slug, $course->slug, $plan->id]);
    $this->get($url)->assertNotFound();
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    app(SchoolWallet::class)->adjust($partner->id, 2, null, (string) Str::uuid(), 'Teste de checkout e matrícula');
    auth()->logout();

    $checkoutDisk = Mockery::mock(FilesystemAdapter::class);
    $checkoutDisk->shouldReceive('readStream')->andReturnUsing($disk->readStream(...));
    $checkoutDisk->shouldReceive('files')->andReturnUsing($disk->files(...));
    $storage->replaceDisk($settings, $checkoutDisk);
    $this->get($url)->assertRedirect($plan->checkout_url);
    $checkoutDisk->shouldHaveReceived('files')->once();

    $code = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D';
    $plan->update(['checkout_mode' => 'pix', 'checkout_url' => null, 'pix_code' => $code]);
    $pixUrl = route('public.pix', [$partner->slug, $course->slug, $plan->id]);
    $this->getJson($pixUrl)->assertOk()->assertJsonPath('code', $code)
        ->assertJsonPath('qr', fn (string $qr): bool => str_starts_with($qr, 'data:image/png;base64,'));
    $checkoutDisk->shouldHaveReceived('files')->twice();
    $owner = $partner->users()->sole();
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);
    $input = ['name' => 'Maria', 'email' => 'maria@example.test', 'whatsapp' => '11999990001',
        'course_id' => $course->id, 'plan_id' => $plan->id, 'command_id' => 'manual-pix'];
    $writer = app(EnrollmentWriter::class);
    $enrollment = $writer->create($owner, $input);
    expect($writer->create($owner, $input)->is($enrollment))->toBeTrue();
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(1);
    $checkoutDisk->shouldNotHaveReceived('readStream');
    $checkoutDisk->shouldHaveReceived('files')->times(3);

    $page = $plan->contents()->sole()->pages()->firstOrFail();
    $disk->delete('official'.strstr($page->image_path, '/shared-material/'));
    expect(fn () => $writer->create($owner, array_replace($input, ['command_id' => 'missing', 'email' => 'outro@example.test', 'whatsapp' => '11999990002'])))
        ->toThrow(ValidationException::class, 'conteúdo pago licenciado');
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(1);
    $this->getJson($pixUrl)->assertNotFound()->assertDontSee($code);
    $plan->update(['checkout_mode' => 'external', 'checkout_url' => 'https://checkout.example.test/curso', 'pix_code' => null]);
    $this->get($url)->assertNotFound();
});

test('licensed upgrades check a shared workbook once and skip storage for plans with a paid video', function (): void {
    $storage = fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official);
    $source = Course::factory()->for($official)->create();
    $book = Content::factory()->for($source)->freeVisual()->create(['access_level' => 'paid']);
    Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    partnerCatalogPlan($source, $book);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $partner = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($partner);
    $wallet->adjust($partner->id, 1, null, (string) Str::uuid(), 'Teste de planos');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $course = $partner->courses()->sole();
    $plan = $course->plans()->sole();
    $upgrade = Plan::factory()->for($course)->active()->create(['price_cents' => 9900]);
    $plan->update(['checkout_mode' => 'external', 'checkout_url' => 'https://checkout.example.test/curso',
        'price_cents' => 4900, 'upsell_enabled' => true, 'upsell_plan_id' => $upgrade->id]);
    $pivot = ['school_id' => $partner->id, 'course_id' => $course->id];
    $upgrade->contents()->attach($plan->contents()->sole(), $pivot);
    $url = route('public.upsell', [$partner->slug, $course->slug, $plan->id]);

    $disk = $storage->disk($settings);
    $tracked = Mockery::mock(FilesystemAdapter::class);
    $tracked->shouldNotReceive('readStream');
    $tracked->shouldReceive('files')->once()->andReturnUsing($disk->files(...));
    $storage->replaceDisk($settings, $tracked);
    $this->getJson($url)->assertOk()->assertJsonPath('offer.target_id', $upgrade->id);

    $video = $course->contents()->where('type', 'video')->sole();
    $video->plans()->attach([$plan->id, $upgrade->id], $pivot);
    $this->getJson($url)->assertOk()->assertJsonPath('offer.target_id', $upgrade->id);
    $upgrade->contents()->detach();
    $this->getJson($url)->assertOk()->assertJsonPath('offer', null);
});

test('publishing blocks a missing or substituted shared workbook page', function (bool $missing): void {
    $storage = fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    $source = Course::factory()->for($official)->create();
    $book = Content::factory()->for($source)->freeVisual()->create(['access_level' => 'paid']);
    partnerCatalogPlan($source, $book);
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $course = $partner->courses()->sole();
    preparePartnerCourseForPublication($partner, $course);
    $page = $course->contents()->sole()->pages()->sole();
    $object = 'official'.strstr($page->image_path, '/shared-material/');
    $disk = $storage->disk($settings);
    if ($missing) {
        $disk->delete($object);
    } else {
        $replacement = str_repeat('a', 64).'.enc';
        $disk->copy($object, dirname($object).'/'.$replacement);
        DB::table('content_pages')->where('id', $page->id)->update(['image_path' => dirname($page->image_path).'/'.$replacement]);
    }

    Livewire::test(EditCourse::class, ['record' => $course->id])->callAction('publish')->assertHasErrors('pages');
    expect($course->refresh()->status)->toBe('draft');
})->with(['missing object' => true, 'substituted path' => false]);

test('database workers prepare the catalog separately and reject an edition after its storage changes', function (): void {
    fakeSchoolStorage(false);
    [$official] = partnerOfficial();
    $settings = SchoolStorageSetting::factory()->for($official)->create();
    $source = Course::factory()->for($official)->create();
    $book = Content::factory()->for($source)->freeVisual()->create(['access_level' => 'paid']);
    partnerCatalogPlan($source, $book);
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    $catalog = app(PartnerCatalog::class);
    config(['queue.default' => 'database']);
    Queue::fake([PrepareCatalogPages::class, CopyLicensedCourse::class]);
    $catalog->publish($offer, 'available', true);
    $offer->refresh();
    Queue::assertPushedOn('catalog-materials', PrepareCatalogPages::class);
    $materials = app(CatalogMaterials::class);
    Queue::pushed(PrepareCatalogPages::class)->sole()->handle($materials);
    $settings->increment('version');
    $this->artisan('eduflow:prepare-catalog-materials --queue')->assertSuccessful();
    Queue::assertPushed(PrepareCatalogPages::class, 2);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    expect(fn () => $catalog->add($partner->id, $offer->id, $offer->revision, true))->toThrow(ValidationException::class);
    Queue::assertNotPushed(CopyLicensedCourse::class);
});
