<?php

use App\Filament\Pages\PartnerCredits;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Pages\PartnerSalesPage;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use App\Services\SchoolWallet;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'eduflow.licensing.legacy_test_mode' => false,
        'eduflow.licensing.enabled' => true,
        'eduflow.licensing.enrollments_enabled' => true,
    ]);
    setAdminPanel();
});

function dashboardPartner(bool $supportVerified = true, int $balance = 0, int $welcomeCredits = 0): School
{
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    test()->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $official->id]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $school = School::factory()->create([
        'partner_since' => now(), 'whatsapp' => '5511999991234', 'whatsapp_verified_at' => $supportVerified ? now() : null,
    ]);
    if ($balance) {
        app(SchoolWallet::class)->adjust($school->id, $balance, null, (string) Str::uuid(), 'Saldo inicial');
    }
    if ($welcomeCredits) {
        $platform = app(PartnerPlatform::class);
        $platform->configure(array_replace($platform->options(), ['welcome' => 'automatic', 'quantity' => $welcomeCredits]));
    }
    $owner = User::factory()->hasAttached($school)->create(['whatsapp' => '5511999995678', 'whatsapp_verified_at' => now()]);
    test()->actingAs($owner)->withSession(['school_context_id' => $school->id]);

    return $school;
}

function dashboardCourse(School $school, string $status = 'draft'): Course
{
    $course = Course::factory()->for($school)->create(['status' => $status]);
    $license = SchoolLicense::factory()->for($school, 'licensee')->create();
    CourseLicense::factory()->for($license)->for($course)->create();

    return $course;
}

test('a draft with unconfirmed support offers verification and keeps the student login available', function (): void {
    $school = dashboardPartner(supportVerified: false);
    Plan::factory()->for(dashboardCourse($school))->create(['checkout_url' => 'https://checkout.example.test/curso']);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('Confirmar WhatsApp')
        ->assertSee('href="'.route('student.login', $school->slug).'"', false)
        ->assertSee('value="'.route('student.login', $school->slug).'"', false)
        ->assertDontSee('href="'.route('public.school', $school->slug).'"', false)
        ->assertDontSee('value="'.route('public.school', $school->slug).'"', false);
});

test('a school without a support number sees how to unlock its welcome credits', function (): void {
    $school = dashboardPartner(supportVerified: false, welcomeCredits: 5);
    $school->update(['whatsapp' => null]);
    Plan::factory()->for(dashboardCourse($school))->create();

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText(['Cadastrar WhatsApp', '5 créditos de boas-vindas', 'Antes do resgate, confirme o WhatsApp de suporte', 'Ver como resgatar'])
        ->assertSee(PartnerCredits::getUrl())
        ->assertDontSeeText('Resgatar créditos')
        ->assertDontSee('href="'.route('public.school', $school->slug).'"', false);
});

test('the school and student login links can be opened and copied for the current partner only', function (): void {
    $school = dashboardPartner(balance: 2);
    Plan::factory()->for(dashboardCourse($school, 'published'))->active()->create();
    $other = School::factory()->create(['partner_since' => now()]);
    $otherCourse = dashboardCourse($other);

    $response = $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText(['Página da escola', 'Login do aluno', 'Copiar link'])
        ->assertDontSeeText($otherCourse->title);
    foreach (['public.school', 'student.login'] as $route) {
        $url = route($route, $school->slug);
        $response->assertSee('href="'.$url.'"', false)->assertSee('value="'.$url.'"', false)
            ->assertDontSee(route($route, $other->slug));
    }
});

test('an imported draft without payment points to its own sales settings', function (string $mode): void {
    $school = dashboardPartner();
    $course = dashboardCourse($school);
    Plan::factory()->for($course)->create(['checkout_mode' => $mode]);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('Configurar pagamento')->assertDontSeeText('Revisar e publicar')
        ->assertSee(PartnerSalesPage::getUrl(['course' => $course->id]));
})->with(['missing checkout link' => ['external'], 'missing Pix code' => ['pix']]);

test('an inactive plan with payment saved is ready for review before publication', function (array $payment): void {
    $school = dashboardPartner();
    $course = dashboardCourse($school);
    Plan::factory()->for($course)->create($payment);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('Revisar e publicar')->assertDontSeeText('Configurar pagamento')
        ->assertSee(PartnerSalesPage::getUrl(['course' => $course->id]))
        ->assertDontSee(route('public.course', [$school->slug, $course->slug]));
})->with([
    'checkout link' => [['checkout_mode' => 'external', 'checkout_url' => 'https://checkout.example.test/curso']],
    'Pix code' => [['checkout_mode' => 'pix', 'pix_code' => '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D']],
]);

test('manual enrollment does not prompt the partner to set up online payments', function (): void {
    $school = dashboardPartner(balance: 2);
    Plan::factory()->for(dashboardCourse($school, 'published'))->active()->create(['checkout_mode' => 'manual']);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('Matrícula manual')->assertDontSeeText('Configurar pagamento');
});

test('manual plans need a verified WhatsApp for requests even with automatic delivery', function (): void {
    $school = dashboardPartner(supportVerified: false, balance: 1);
    $school->forceFill(['integrations_access' => true, 'smtp_enabled' => true])->save();
    $school->forceFill(['smtp_verified_at' => now()])->save();
    Plan::factory()->for(dashboardCourse($school, 'published'))->active()->create(['checkout_mode' => 'manual']);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeTextInOrder(['Próximo passo', 'Confirme o WhatsApp de suporte', 'receber pedidos de matrícula manual', 'Confirmar WhatsApp'])
        ->assertDontSeeText('Configurar pagamento');
});

test('paid content without any plan points to plan setup', function (string $status): void {
    $school = dashboardPartner();
    $course = dashboardCourse($school, $status);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText(['Próximo passo', 'Configurar planos'])->assertSee(CourseResource::plansUrl($course))
        ->assertDontSeeText('Configurar pagamento');
})->with(['draft', 'published']);

test('a published free sample needs neither a payment plan nor credits', function (): void {
    $school = dashboardPartner();
    $course = dashboardCourse($school, 'published');
    Content::factory()->for($course)->freeVideo()->create();

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('Amostra gratuita')
        ->assertSee('href="'.route('public.course', [$school->slug, $course->slug]).'"', false)
        ->assertDontSeeText(['Configurar planos', 'Configurar pagamento', 'Créditos insuficientes']);
});

test('welcome credits can be redeemed even if the first course is still a draft', function (): void {
    $school = dashboardPartner(welcomeCredits: 5);
    Plan::factory()->for(dashboardCourse($school))->create();

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText(['5 créditos de boas-vindas', 'Resgatar créditos']);
});

test('the next payment setup step stays available after paging away from the draft', function (): void {
    $school = dashboardPartner(balance: 2);
    $oldest = dashboardCourse($school, 'published');
    Plan::factory()->for($oldest)->active()->create();
    for ($index = 1; $index < 12; $index++) {
        Plan::factory()->for(dashboardCourse($school, 'published'))->active()->create();
    }
    $draft = dashboardCourse($school);
    Plan::factory()->for($draft)->create();

    Livewire::test(PartnerDashboard::class)->assertOk()
        ->assertSeeText($draft->title)->assertDontSeeText($oldest->title)
        ->call('nextPage')->assertSeeText([$oldest->title, 'Configurar pagamento'])
        ->assertSee(PartnerSalesPage::getUrl(['course' => $draft->id]));
});

test('a Pix draft needs support even when the school delivers access automatically', function (): void {
    $school = dashboardPartner(supportVerified: false);
    $school->forceFill(['integrations_access' => true, 'smtp_enabled' => true])->save();
    $school->forceFill(['smtp_verified_at' => now()])->save();
    Plan::factory()->for(dashboardCourse($school))->create(['checkout_mode' => 'pix']);

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeTextInOrder(['Próximo passo', 'Confirme o WhatsApp de suporte', 'enviar o comprovante do Pix', 'Confirmar WhatsApp'])
        ->assertSee('href="'.route('public.school', $school->slug).'"', false)
        ->assertSeeText('Configurar pagamento');
});

test('a blocked course is excluded from sharing and the next payment step', function (): void {
    $school = dashboardPartner();
    $course = dashboardCourse($school, 'published');
    Plan::factory()->for($course)->create();
    $course->courseLicenses()->sole()->schoolLicense->forceFill(['restriction' => 'commercial'])->save();

    $this->get(PartnerDashboard::getUrl())->assertOk()
        ->assertSeeText('A venda deste curso foi bloqueada')
        ->assertDontSeeText('Próximo passo')
        ->assertDontSee(route('public.course', [$school->slug, $course->slug]));
});
