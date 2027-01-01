<?php

use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Pages\PartnerSalesPage;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\PlansRelationManager;
use App\Models\Content;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\CourseRecordWriter;
use App\Services\EnrollmentWriter;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerCatalog;
use App\Services\PaymentOfferWriter;
use App\Services\PixCheckout;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolWallet;
use chillerlan\QRCode\QRCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Exemplo fictício do Manual de Padrões para Iniciação do Pix, seção 2.6.3. */
const PIX_EXAMPLE = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D';
const PIX_FIXED_PRICE = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-426655440000520400005303986540549.905802BR5913Fulano de Tal6008BRASILIA62070503***63043796';

beforeEach(function (): void {
    setAdminPanel();
    Http::preventStrayRequests();
});

test('a static Pix code is decoded from the local QR exactly and no payment or enrollment is initiated', function (string $code, bool $fixed): void {
    $school = School::factory()->create(['whatsapp_verified_at' => now(), 'whatsapp' => '5511999991111', 'whatsapp_button_enabled' => false]);
    $school->forceFill(['operating_mode' => 'licensed'])->save();
    $course = Course::factory()->for($school)->create(['title' => 'Cursos & Aulas', 'status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create(['checkout_mode' => 'pix', 'pix_code' => $code, 'name' => 'Completo']);
    $external = Plan::factory()->for($course)->active()->create();
    $url = route('public.pix', [$school->slug, $course->slug, $plan->id]);

    $page = $this->get(route('public.course', [$school->slug, $course->slug, 'planos']))->assertOk()
        ->assertSee('data-pix-dialog', false)->assertSee('data-pix-url="'.$url.'"', false)
        ->assertSeeText('Pagar com Pix')->assertSeeText('Já paguei, enviar comprovante')->assertDontSee($code)
        ->assertSee(route('public.checkout', [$school->slug, $course->slug, $external->id]));
    $response = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('code', $code)->assertJsonPath('amount', 'R$ 49,90')->assertJsonPath('recipient', 'Fulano de Tal')
        ->assertJsonPath('hasAmount', $fixed)->assertJsonPath('plan', $plan->name)->assertJsonPath('school', $school->name);
    $page->assertSee($response->json('whatsapp'));
    expect($response->json('qr'))->toStartWith('data:image/png;base64,')
        ->and(rawurldecode($response->json('whatsapp')))->toStartWith('https://wa.me/5511999991111?text=')
        ->toContain($course->title, $plan->name, 'R$ 49,90')->not->toContain($code);
    $png = base64_decode(explode(',', $response->json('qr'), 2)[1], true);
    expect((new QRCode)->readFromBlob($png)->data)->toBe($code);
    expect($plan->fresh()->toArray())->not->toHaveKey('pix_code');
    $this->get(route('public.checkout', [$school->slug, $course->slug, $plan->id]))
        ->assertRedirect(route('public.course', [$school->slug, $course->slug, 'planos']));
    $this->getJson(route('public.pix', [$school->slug, $course->slug, $external->id]))->assertNotFound();
    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('school_credit_uses', 0);
    Http::assertNothingSent();
})->with([[PIX_EXAMPLE, false], [PIX_FIXED_PRICE, true]]);

test('Pix rejects invalid, mismatched or single use payment instructions', function (string $code, int $price): void {
    $school = School::factory()->make(['whatsapp_verified_at' => now(), 'whatsapp' => '5511999991111']);
    expect(fn () => app(PixCheckout::class)->validate($code, $price, $school))->toThrow(ValidationException::class);
})->with([
    'key alone' => ['recebedor@example.test', 4990],
    'ordinary URL' => ['https://checkout.example.test', 4990],
    'price mismatch' => [PIX_FIXED_PRICE, 4900],
    'damaged CRC' => [substr(PIX_EXAMPLE, 0, -1).'0', 4990],
    'invalid length with correct CRC' => [str_replace(['2658', '1D3D'], ['2659', '4FF2'], PIX_EXAMPLE), 4990],
    'non reusable' => [str_replace(['00020126', '1D3D'], ['00020101021226', 'EF53'], PIX_EXAMPLE), 4990],
    'duplicate amount' => [str_replace(['5802', '1D3D'], ['540549.90540549.905802', '2FB4'], PIX_EXAMPLE), 4990],
    'dynamic' => ['00020101021226700014br.gov.bcb.pix2548pix.example.com/8b3da2f39a4140d1a91abd93113bd4415204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***630464E4', 4990],
]);

test('Pix shows both amounts on a mismatch and accepts the same code at the matching price', function (): void {
    $school = School::factory()->make(['whatsapp_verified_at' => now(), 'whatsapp' => '5511999991111']);
    $code = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-426655440000520400005303986540550.005802BR5913Fulano de Tal6008BRASILIA62070503***6304BC5B';
    $checkout = app(PixCheckout::class);

    expect(fn () => $checkout->validate($code, 3990, $school))->toThrow(
        ValidationException::class,
        'O código Pix tem valor fixo de R$ 50,00, mas o preço do plano é R$ 39,90. Confira o preço do plano. Se estiver correto, gere no banco um novo Pix de R$ 39,90 ou sem valor definido.',
    );
    expect($checkout->validate($code, 5000, $school)['hasAmount'])->toBeTrue();
});

test('Pix checks the current school, publication, support and plan on every opening', function (): void {
    $school = School::factory()->create(['whatsapp_verified_at' => now(), 'whatsapp' => '5511999991111']);
    $school->forceFill(['operating_mode' => 'licensed'])->save();
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create(['checkout_mode' => 'pix', 'pix_code' => PIX_EXAMPLE]);
    $other = Course::factory()->create(['status' => 'published']);
    $url = route('public.pix', [$school->slug, $course->slug, $plan->id]);
    $this->getJson(route('public.pix', [$other->school->slug, $other->slug, $plan->id]))->assertNotFound();
    $this->actingAs(User::factory()->hasAttached($school)->create())->withSession(['school_context_id' => $school->id]);
    $this->get(route('preview.course', [$course, 'tab' => 'planos']))->assertOk()
        ->assertDontSee($url)->assertDontSee(PIX_EXAMPLE)->assertDontSeeText('Já paguei, enviar comprovante');
    $plan->update(['status' => 'inactive']);
    $this->getJson($url)->assertNotFound();
    $plan->update(['status' => 'active']);
    $course->update(['status' => 'draft']);
    $this->getJson($url)->assertNotFound();
    $course->update(['status' => 'published']);
    DB::table('schools')->where('id', $school->id)->update(['whatsapp' => null]);
    $this->getJson($url)->assertNotFound()->assertDontSee(PIX_EXAMPLE);
    $this->get(route('public.course', [$school->slug, $course->slug, 'planos']))->assertNotFound()->assertDontSee($url);
});

test('the full editor can switch a licensed school plan between Pix and external checkout without retaining payment data', function (): void {
    $school = School::factory()->create(['whatsapp_verified_at' => now(), 'whatsapp' => '5511999991111', 'integrations_access' => true]);
    $school->forceFill(['operating_mode' => 'licensed'])->save();
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create())->withSession(['school_context_id' => $school->id]);
    $manager = Livewire::test(PlansRelationManager::class, ['ownerRecord' => $course, 'pageClass' => EditCourse::class]);
    $manager->callTableAction('create', data: [
        'name' => 'Somente Pix', 'price_cents' => '49,90', 'status' => 'active',
        'checkout_mode' => 'pix', 'pix_code' => PIX_FIXED_PRICE,
    ])->assertHasNoTableActionErrors();
    $created = $course->plans()->where('name', 'Somente Pix')->sole();
    expect($created->pix_code)->toBe(PIX_FIXED_PRICE)->and($created->checkout_url)->toBeNull();
    $manager->callTableAction('edit', $plan, ['checkout_mode' => 'pix', 'pix_code' => PIX_EXAMPLE])->assertHasNoTableActionErrors();
    expect($plan->refresh()->checkout_url)->toBeNull()->and($plan->pix_code)->toBe(PIX_EXAMPLE);
    $manager->mountTableAction('edit', $plan)->assertTableActionDataSet(['pix_code' => PIX_EXAMPLE])->unmountTableAction();
    $copy = app(CourseRecordWriter::class)->duplicate($course, $plan, 'Outro plano');
    expect($copy->status)->toBe('inactive')->and($copy->pix_code)->toBeNull();
    $mapping = ['course_id' => $course->id, 'plan_id' => $plan->id, 'external_offer_id' => 'OFFER1'];
    expect(fn () => app(PaymentOfferWriter::class)->save($school, $mapping))->toThrow(ValidationException::class, 'Planos com Pix manual não aceitam vínculos de matrícula automática.');
    $manager->callTableAction('edit', $plan, ['checkout_mode' => 'external', 'checkout_url' => 'https://checkout.example.test/pagar'])->assertHasNoTableActionErrors();
    expect($plan->refresh()->checkout_url)->toBe('https://checkout.example.test/pagar')->and($plan->pix_code)->toBeNull();
    app(PaymentOfferWriter::class)->save($school, $mapping);
    expect(fn () => $plan->update(['checkout_mode' => 'pix', 'pix_code' => PIX_EXAMPLE]))->toThrow(ValidationException::class);
    expect($plan->refresh()->checkout_mode)->toBe('external');
});

test('a first partner course accepts Pix with manual support and only a confirmed manual enrollment spends credit', function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true,
        'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.enrollments_enabled' => true, 'eduflow.licensing.pilot_emails' => null]);
    fakeSchoolStorage(false);
    $official = School::factory()->create(['licensing_producer_enabled' => true,
        'chait_enabled' => true, 'chait_verified_at' => now(), 'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('c', 64)]);
    $root = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    SchoolStorageSetting::factory()->for($official)->create();
    configureSchoolCertificate($official);
    $source = Course::factory()->for($official)->create();
    $video = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    foreach (['Básico', 'Completo'] as $name) {
        $plan = Plan::factory()->for($source)->active()->create(['name' => $name]);
        $plan->contents()->attach($video, ['school_id' => $official->id, 'course_id' => $source->id]);
    }
    $offer = app(LicensingOfferWriter::class)->save($source, ['headline' => $source->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available', true);
    $partner = School::factory()->create();
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($partner);
    $owner = User::factory()->hasAttached($partner)->create(['whatsapp' => '5511999990000']);
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);

    Livewire::test(PartnerCatalogPage::class)->set('selection', [$offer->id])->call('add')->assertHasNoErrors();
    $course = $partner->courses()->sole();
    $pix = $course->plans()->where('name', 'Básico')->sole();
    $external = $course->plans()->where('name', 'Completo')->sole();
    $url = route('public.pix', [$partner->slug, $course->slug, $pix->id]);
    $checkout = 'https://checkout.example.test/curso';
    $stale = Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class);
    $sales = Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)
        ->assertSet("rows.$pix->id.checkout_mode", 'manual')->assertSet("rows.$external->id.checkout_mode", 'manual')
        ->set("rows.$external->id.checkout_mode", 'external')
        ->set("rows.$pix->id.url", 'http://invalid.example.test')
        ->set("rows.$pix->id.checkout_mode", 'pix')->assertSeeText('Código Pix Copia e Cola')
        ->set("rows.$external->id.url", $checkout)->set("rows.$pix->id.pix_code", PIX_FIXED_PRICE)
        ->call('save')->assertHasErrors("rows.$pix->id.pix_code");
    expect($course->refresh()->status)->toBe('published')
        ->and($pix->fresh()->checkout_mode)->toBe('manual')
        ->and($external->fresh()->checkout_mode)->toBe('manual');
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendChait')->once()
        ->andReturnUsing(function (School $sender, array $payload) use (&$code): array {
            $code = $payload['code'];

            return ['status' => 'accepted'];
        });
    $sales->callAction('supportWhatsapp', data: ['whatsapp' => '(11) 99999-1111'])->assertActionMounted('confirmSupportWhatsapp');
    $sales->fillForm(['code' => $code])->callMountedAction()->assertHasNoActionErrors()
        ->assertSet("rows.$pix->id.pix_code", PIX_FIXED_PRICE)
        ->set("rows.$external->id.price", '99,99')
        ->set("rows.$pix->id.price", '59,90')->call('save')->assertHasErrors("rows.$pix->id.pix_code")
        ->assertSeeText('O código Pix tem valor fixo de R$ 49,90, mas o preço do plano é R$ 59,90.');
    expect($pix->fresh()->price_cents)->toBe(4990)->and($external->fresh()->price_cents)->toBe(4990);
    $sales->set("rows.$pix->id.price", '49,90')
        ->set("rows.$pix->id.pix_code", '000201')->call('save')->assertHasErrors("rows.$pix->id.pix_code")
        ->set("rows.$pix->id.pix_code", PIX_FIXED_PRICE)->call('save', true)->assertHasNoErrors()
        ->assertRedirect(PartnerDashboard::getUrl());
    $stale->call('save')->assertHasErrors('rows');
    Livewire::withQueryParams(['course' => $course->id])->test(PartnerSalesPage::class)
        ->set("rows.$pix->id.url", $checkout)->set("rows.$external->id.pix_code", PIX_EXAMPLE)
        ->call('save')->assertHasNoErrors()
        ->assertSet("rows.$pix->id.url", null)->assertSet("rows.$external->id.pix_code", null);
    expect($course->refresh()->status)->toBe('published')
        ->and($pix->refresh()->checkout_url)->toBeNull()->and($pix->pix_code)->toBe(PIX_FIXED_PRICE)
        ->and($external->refresh()->checkout_url)->toBe($checkout)->and($external->pix_code)->toBeNull()
        ->and($external->price_cents)->toBe(9999)->and($pix->price_cents)->toBe(4990)
        ->and($partner->refresh()->whatsapp)->toBe('5511999991111');
    $this->getJson($url)->assertNotFound();
    $this->actingAs($root)->withSession(['school_context_id' => $official->id]);
    $wallet->adjust($partner->id, 1, null, (string) Str::uuid(), 'Teste de Pix');
    $this->actingAs($owner)->withSession(['school_context_id' => $partner->id]);
    $this->get(PartnerDashboard::getUrl())->assertOk()->assertSeeText('verifique o valor no extrato')->assertDontSeeText('Vendas indisponíveis');
    $this->get(route('public.course', [$partner->slug, $course->slug, 'planos']))->assertOk()
        ->assertSee('data-pix-dialog', false)->assertSee($url)->assertDontSee(PIX_FIXED_PRICE);
    $payment = $this->getJson($url)->assertOk()->assertJsonPath('code', PIX_FIXED_PRICE);
    expect($payment->json('whatsapp'))->toStartWith('https://wa.me/5511999991111?text=')->not->toContain($owner->whatsapp)
        ->and($wallet->balance($partner->id))->toBe(1);
    $this->assertDatabaseCount('enrollments', 0);
    $enrollment = app(EnrollmentWriter::class)->create($owner, ['name' => 'Aluno de teste', 'email' => 'teste@example.test',
        'whatsapp' => '+5527999999001', 'course_id' => $course->id, 'plan_id' => $pix->id, 'command_id' => 'manual-pix']);
    expect($enrollment->source)->toBe('manual')->and($wallet->balance($partner->id))->toBe(0);
    $this->getJson($url)->assertNotFound();
    Http::assertNothingSent();
});
