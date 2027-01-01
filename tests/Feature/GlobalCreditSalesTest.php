<?php

use App\Filament\Pages\GlobalCreditSales;
use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerCredits;
use App\Filament\Pages\PartnerSettings;
use App\Models\Content;
use App\Models\Course;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWebhookSettings;
use App\Services\GlobalCreditPlans;
use App\Services\LicenseActivation;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolIntegrationSettings;
use App\Services\SchoolWallet;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true,
        'eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.paid_provider_verified' => true,
        'eduflow.licensing.pilot_emails' => null,
    ]);
    setAdminPanel();
});

/** @return array{School, LicensingOffer, EnrollmentWebhook} */
function globalSalesCatalog(): array
{
    $school = School::factory()->create([
        'licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now(),
        'chait_enabled' => true, 'chait_verified_at' => now(), 'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('b', 64),
        'licensing_payment_account' => 'test-credits', 'licensing_payment_secret' => Str::random(48),
    ]);
    test()->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $school->id]);
    app(SchoolCapabilities::class)->registerOfficial($school, true);
    $course = Course::factory()->for($school)->create(['title' => 'Operações logísticas']);
    Content::factory()->for($course)->freeVideo()->create(['title' => 'Aula exclusiva']);
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create(['catalog_status' => 'available']);
    app(LicensingOfferWriter::class)->items($offer);
    $hook = EnrollmentWebhook::factory()->for($school)->create(['enabled' => true, 'identification_strategy' => 'product_offer']);

    return [$school, $offer, $hook];
}

function globalSalesPlan(): array
{
    return ['label' => 'Turma mensal', 'price' => '119,90', 'quantity' => '12', 'validity_days' => '90', 'publish' => true,
        'checkout_url' => 'https://checkout.example.test/turma', 'external_product_id' => '112', 'external_offer_id' => '024'];
}

test('the official administrator previews a private draft before linking it to a Kavoo offer and can pause sales', function (): void {
    [$school, $offer] = globalSalesCatalog();
    $this->get(GlobalCreditSales::getUrl())->assertOk()->assertSee('Venda de créditos globais')->assertDontSee($school->licensing_payment_secret);
    $page = Livewire::test(GlobalCreditSales::class)->set('plan.label', 'Turma mensal')->set('plan.price', '119,90')
        ->set('plan.quantity', 12)->call('save')->assertHasNoErrors()->assertSee('Rascunho');
    $draft = array_key_first(app(GlobalCreditPlans::class)->drafts());
    $this->get(route('global-credits.show'))->assertOk()->assertSee('Operações logísticas')->assertDontSee('Turma mensal')->assertDontSee('Aula exclusiva')
        ->assertSee('Créditos globais para escolas parceiras · Eduflow')->assertDontSeeText('EduFlow');
    $this->get(route('global-credits.show', ['previa' => 1]))->assertOk()->assertSee('Turma mensal')->assertSee('R$ 119,90')
        ->assertSee('<button type="button" disabled', false)->assertSeeText('Comprar 12 créditos')->assertSeeText('mesmo e-mail da sua conta Eduflow');

    $page->call('editDraft', $draft)->assertSet('plan.price', '119,90')->set('plan.publish', true)
        ->call('save')->assertHasErrors(['plan.checkout_url', 'plan.external_offer_id', 'plan.external_product_id'])
        ->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors()->assertSee('À venda');
    $package = LicensingPackage::sole();
    expect($package->global_credits)->toBeTrue()
        ->and($package->price_cents)->toBe(11990)
        ->and($offer->packages()->count())->toBe(0)
        ->and(app(GlobalCreditPlans::class)->drafts())->toBeEmpty();
    $this->assertDatabaseHas('payment_offer_mappings', ['school_id' => $school->id, 'external_product_id' => '112', 'external_offer_id' => '024', 'purpose' => 'licensing', 'licensing_package_id' => $package->id]);
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();
    $page->set('plan', globalSalesPlan())->call('save')->assertHasErrors('plan.checkout_url')
        ->set('plan.checkout_url', 'https://checkout.example.test/novo')->call('save')->assertHasErrors('plan.external_offer_id');
    $this->assertDatabaseCount('licensing_packages', 1);
    $page->call('setEnabled', $package->id, false)->assertSee('Pausado');
    $this->get(route('global-credits.show'))->assertOk()->assertDontSee('Turma mensal');
    $page->call('setEnabled', $package->id, true);
    auth()->logout();
    $this->get(route('global-credits.show'))->assertOk()->assertSee('Turma mensal')->assertSee('Entrar para comprar')
        ->assertDontSeeText('Começar gratuitamente')
        ->assertDontSee($package->checkout_url)->assertSee('90 dias')->assertSee('R$ 9,99');
    $this->get(route('global-credits.show', ['previa' => 1]))->assertForbidden();
    $this->get(route('global-credits.login'))->assertRedirectToRoute('filament.admin.auth.login')
        ->assertSessionHas('url.intended', route('global-credits.show').'#planos');
});

test('only local demonstration packages show a simulated purchase to visitors without a payment provider', function (): void {
    globalSalesCatalog();
    $this->app->instance('env', 'local');
    config(['eduflow.licensing.paid_provider_verified' => false]);
    $plan = globalSalesPlan();
    $demo = route('global-credits.show').'#demonstracao-12';
    Livewire::test(GlobalCreditSales::class)->set('plan', array_replace($plan, ['checkout_url' => $demo]))
        ->call('save')->assertHasNoErrors()
        ->set('plan', array_replace($plan, ['external_offer_id' => '025', 'label' => 'Outra turma']))
        ->call('save')->assertHasNoErrors();
    auth()->logout();

    $this->get(route('global-credits.show'))->assertOk()->assertSee('href="#demonstracao-12"', false)
        ->assertSeeText('Comprar 12 créditos')->assertSeeText('Simulação de compra · Turma mensal')
        ->assertSeeText('Vendas em breve')->assertDontSee($plan['checkout_url']);
    expect(app(GlobalCreditPlans::class)->storefront(true)->where('available', true))->toBeEmpty();

    $this->app->instance('env', 'production');
    $this->get(route('global-credits.show'))->assertOk()->assertDontSee('demonstracao-12')
        ->assertDontSeeText('Comprar 12 créditos')->assertDontSeeText('Simulação de compra');
});

test('only eligible partners can follow a ready checkout and never manage global sales', function (): void {
    [$school, $offer, $hook] = globalSalesCatalog();
    Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $partner = School::factory()->create(['partner_since' => now()]);
    Course::factory()->for($partner)->create();
    $buyer = User::factory()->hasAttached($partner)->create();
    $this->actingAs($buyer)->withSession(['school_context_id' => $partner->id]);
    $this->get(GlobalCreditSales::getUrl())->assertForbidden();
    $this->get(route('global-credits.show', ['previa' => 1]))->assertForbidden();
    $checkout = globalSalesPlan()['checkout_url'];
    $this->get(route('global-credits.show'))->assertOk()->assertSee($checkout)->assertSee('Comprar 12 créditos');
    $this->get(PartnerCredits::getUrl())->assertOk()->assertSee($checkout);

    config(['eduflow.licensing.pilot_emails' => 'different@example.test']);
    $this->get(route('global-credits.show'))->assertOk()->assertDontSee($checkout);
    config(['eduflow.licensing.pilot_emails' => null, 'eduflow.licensing.paid_provider_verified' => false]);
    $this->get(route('global-credits.show'))->assertSee('Vendas em breve')->assertDontSee($checkout);
    config(['eduflow.licensing.paid_provider_verified' => true]);
    $hook->forceFill(['provider' => 'kavoo'])->save();
    $this->get(route('global-credits.show'))->assertDontSee($checkout);
    $hook->forceFill(['provider' => 'universal'])->save();
    $school->forceFill(['smtp_verified_at' => null])->save();
    $this->get(route('global-credits.show'))->assertSee('Operações logísticas')->assertDontSee($checkout);
    $offer->forceFill(['catalog_status' => 'partial'])->save();
    $this->get(route('global-credits.show'))->assertDontSee('Operações logísticas');
    $this->get(route('global-credits.cover', $offer))->assertNotFound();
});

test('the administrator previews the bonus, badge and effective price before publishing', function (): void {
    globalSalesCatalog();
    $plan = array_replace(globalSalesPlan(), ['publish' => false, 'bonus_credits' => '3', 'sales_badge' => 'Mais popular']);
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', $plan)->call('save')->assertHasNoErrors();
    $draft = array_key_first(app(GlobalCreditPlans::class)->drafts());
    $this->get(route('global-credits.show', ['previa' => 1]))->assertOk()->assertSeeText('Mais popular')
        ->assertSeeText('+ 3 de bônus')->assertSeeText('15 créditos no total')->assertSeeText('R$ 7,99 por crédito');
    $page->call('editDraft', $draft)->assertSet('plan.bonus_credits', 3)->set('plan.publish', true)
        ->call('save')->assertHasNoErrors();
    $this->get(route('global-credits.show'))->assertSeeText('Mais popular')->assertSeeText('15 créditos no total')->assertSeeText('R$ 119,90');
});

test('an original price survives draft preview and publication without changing the effective credit price', function (): void {
    globalSalesCatalog();
    $plan = array_replace(globalSalesPlan(), ['publish' => false, 'original_price' => '239.8', 'bonus_credits' => 3, 'sales_badge' => 'Mais popular']);
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', $plan)->call('save')->assertHasNoErrors();
    $draft = array_key_first(app(GlobalCreditPlans::class)->drafts());
    $this->get(route('global-credits.show', ['previa' => 1]))->assertOk()
        ->assertSeeText('R$ 239,80')->assertSeeText('50% de desconto')->assertSeeText('Você economiza R$ 119,90');

    $page->call('editDraft', $draft)->assertSet('plan.original_price', '239,80')
        ->set('plan.publish', true)->call('save')->assertHasNoErrors();

    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('Mais popular')
        ->assertSeeText('50% de desconto')->assertSeeText('Você economiza R$ 119,90')->assertSeeText('R$ 7,99 por crédito')
        ->assertSeeText('15 créditos no total');
    $partner = School::factory()->create(['partner_since' => now()]);
    Course::factory()->for($partner)->create();
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $this->get(PartnerCredits::getUrl())->assertOk()->assertSee('credit-package')->assertSeeText('Mais popular')
        ->assertSeeText('50% de desconto')->assertSeeText('Você economiza R$ 119,90')->assertSeeText('R$ 7,99 por crédito')
        ->assertSeeText('15 créditos no total')->assertSeeText('Validade de 90 dias')->assertSeeText('Pagamento único')
        ->assertSeeText('Comprar 12 créditos')->assertSee($plan['checkout_url']);
    $this->assertDatabaseHas('licensing_packages', ['original_price_cents' => 23980, 'price_cents' => 11990, 'checkout_url' => $plan['checkout_url']]);
});

test('an administrator can change or clear only the display price of an existing global package', function (): void {
    globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();
    $page->call('editOriginalPrice', $package->id)->set('originalPrice', '119,90')
        ->call('saveOriginalPrice')->assertHasErrors('originalPrice')->assertSee('O preço original deve ser maior que o preço de venda.')
        ->set('originalPrice', '199,90')->call('saveOriginalPrice')->assertHasNoErrors();
    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('40% de desconto')->assertSeeText('Você economiza R$ 80,00');
    $page->call('editOriginalPrice', $package->id)->assertSet('originalPrice', '199,90')
        ->set('originalPrice', '119,91')->call('saveOriginalPrice')->assertHasNoErrors();
    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('Menos de 1% de desconto')->assertSeeText('Você economiza R$ 0,01');

    $page->call('editOriginalPrice', $package->id)->set('originalPrice', '')->call('saveOriginalPrice')->assertHasNoErrors();

    $this->get(route('global-credits.show'))->assertOk()->assertDontSeeText('de desconto')->assertDontSeeText('Você economiza')->assertSeeText('R$ 119,90');
    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'original_price_cents' => null, 'price_cents' => 11990,
        'version' => $package->version, 'checkout_url' => $package->checkout_url, 'enabled' => true]);
    $this->assertDatabaseCount('payment_offer_mappings', 1);
});

test('the super admin edits a published package and its checkout without duplicating the offer', function (): void {
    globalSalesCatalog();
    $plan = globalSalesPlan() + ['description' => 'Primeira turma', 'original_price' => '200,00'];
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', $plan)->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();

    $page->assertSee('Editar pacote')->call('editPackage', $package->id)->assertSee('Salvar alterações')
        ->assertSet('plan.label', 'Turma mensal')->assertSet('plan.description', 'Primeira turma')
        ->assertSet('plan.price', '119,90')->assertSet('plan.original_price', '200,00')
        ->assertSet('plan.checkout_url', $plan['checkout_url'])->assertSet('plan.external_offer_id', '024')
        ->assertSet('plan.external_product_id', '112')->set('plan.label', 'Turma anual')
        ->set('plan.description', 'Para escolas <novas>')->set('plan.sales_badge', 'Mais popular')
        ->set('plan.quantity', '20')->set('plan.bonus_credits', '2')->set('plan.validity_days', '')
        ->set('plan.price', '149,99')->set('plan.original_price', '')
        ->set('plan.checkout_url', 'https://checkout.example.test/anual')->set('plan.enabled', false)
        ->call('save')->assertHasNoErrors()->assertNotified('Pacote atualizado')->assertSee('Criar pacote');

    $this->assertDatabaseCount('licensing_packages', 1);
    $this->assertDatabaseHas('licensing_packages', [
        'id' => $package->id, 'enabled' => true, 'label' => 'Turma anual', 'quantity' => 20,
        'bonus_credits' => 2, 'validity_days' => null, 'price_cents' => 14999, 'original_price_cents' => null,
        'checkout_url' => 'https://checkout.example.test/anual',
    ]);
    $this->assertDatabaseCount('payment_offer_mappings', 1);
    $this->assertDatabaseHas('licensing_audits', ['action' => 'global_package_updated']);
    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('Turma anual')->assertSeeText('Mais popular')
        ->assertSee('Para escolas <novas>')->assertDontSee('Para escolas <novas>', false)->assertSeeText('22 créditos no total');
    expect(app(GlobalCreditPlans::class)->storefront(true)->sole()->checkout_url)->toBe('https://checkout.example.test/anual');
});

test('editing a paused package preserves its status and keeps drafts separate', function (): void {
    globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();
    $page->call('setEnabled', $package->id, false)->set('plan', ['publish' => false, 'description' => 'Prévia exclusiva'] + globalSalesPlan())
        ->call('save')->assertHasNoErrors();
    $draft = array_key_first(app(GlobalCreditPlans::class)->drafts());
    $this->get(route('global-credits.show', ['previa' => 1]))->assertOk()->assertSeeText('Prévia exclusiva');

    $page->call('editDraft', $draft)->call('editPackage', $package->id)->set('plan.label', 'Pacote pausado')
        ->call('save')->assertHasNoErrors()->call('editPackage', $package->id)->set('plan.label', 'Descartar')
        ->call('clearForm')->assertSee('Criar pacote')->assertSet('plan.publish', false)
        ->call('editDraft', $draft)->assertSet('plan.description', 'Prévia exclusiva');

    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'enabled' => false, 'label' => 'Pacote pausado']);
    $this->get(route('global-credits.show'))->assertOk()->assertDontSeeText('Pacote pausado');
});

test('invalid changes cannot replace an existing checkout or disable its package', function (): void {
    globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();
    $other = ['external_offer_id' => '025', 'checkout_url' => 'https://checkout.example.test/segunda'] + globalSalesPlan();
    $page->set('plan', $other)->call('save')->assertHasNoErrors();

    $page->call('editPackage', $package->id)->set('plan.label', 'Inválido')->set('plan.description', str_repeat('a', 1001))
        ->call('save')->assertHasErrors('plan.description')->assertSee('Use até 1.000 caracteres na descrição.')
        ->set('plan.description', '')->set('plan.publish', false)->set('plan.checkout_url', '')
        ->call('save')->assertHasErrors('plan.checkout_url')->assertSee('Informe o link de pagamento')
        ->set('plan.checkout_url', 'https://nome@checkout.example.test')->call('save')->assertHasErrors('plan.checkout_url')
        ->assertSee('Use um link de checkout sem credenciais.')
        ->set('plan.checkout_url', $other['checkout_url'])->call('save')->assertHasErrors('plan.checkout_url')
        ->assertSee('Este checkout já está em outro pacote ativo.')
        ->set('plan.checkout_url', $package->checkout_url)->set('plan.external_offer_id', '025')
        ->call('save')->assertHasErrors('plan.external_offer_id');

    $this->assertDatabaseCount('licensing_packages', 2);
    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'label' => 'Turma mensal', 'enabled' => true]);
    expect(app(GlobalCreditPlans::class)->drafts())->toBeEmpty();
});

test('a package with orders allows checkout corrections and keeps the old offer when terms change', function (): void {
    [$school] = globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();
    $order = DB::table('licensing_orders')->insertGetId(['producer_school_id' => $school->id,
        'integration_account_key' => 'test-credits', 'transaction_key' => 'first-order', 'source' => 'paid']);
    app(LicenseActivation::class)->addItem($order, 'one', $package, 'approved', '024', '112');

    $page->call('editPackage', $package->id)->set('plan.checkout_url', 'https://checkout.example.test/corrigido')
        ->set('plan.description', 'Atualizado')->call('save')->assertHasNoErrors()
        ->call('editPackage', $package->id)->set('plan.bonus_credits', 4)->call('save')
        ->assertHasErrors('plan.external_offer_id')->assertSee('Este pacote já tem pedidos.')
        ->set('plan.external_offer_id', '026')->set('plan.checkout_url', 'https://checkout.example.test/bonus')
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'description' => 'Atualizado',
        'checkout_url' => 'https://checkout.example.test/corrigido', 'enabled' => false, 'bonus_credits' => 0]);
    $this->assertDatabaseHas('licensing_order_items', ['order_id' => $order, 'package_id' => $package->id, 'quantity' => 12]);
    $this->assertDatabaseHas('payment_offer_mappings', ['licensing_package_id' => $package->id, 'external_offer_id' => '024']);
    $current = app(GlobalCreditPlans::class)->storefront(true)->sole();
    expect($current->bonus_credits)->toBe(4);
    $this->assertDatabaseHas('payment_offer_mappings', ['licensing_package_id' => $current->id, 'external_offer_id' => '026']);
});

test('the global editor rejects an individual course package', function (): void {
    [, $offer] = globalSalesCatalog();
    $package = LicensingPackage::factory()->for($offer, 'offer')->create(['published_at' => now()]);

    Livewire::test(GlobalCreditSales::class)->call('editPackage', $package->id)->assertNotFound();
});

test('a missing Kavoo link can be restored on a paused global package', function (): void {
    [, $offer] = globalSalesCatalog();
    $package = LicensingPackage::factory()->for($offer, 'offer')->create(['published_at' => now(), 'global_credits' => true]);

    Livewire::test(GlobalCreditSales::class)->call('editPackage', $package->id)
        ->set('plan.external_product_id', '112')->set('plan.external_offer_id', '024')
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('payment_offer_mappings', ['licensing_package_id' => $package->id, 'external_offer_id' => '024']);
    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'enabled' => false]);
});

test('a package edit requires super admin access at save time', function (): void {
    [$school] = globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $package = LicensingPackage::sole();
    $page->call('editPackage', $package->id)->set('plan.label', 'Não autorizado');
    $this->actingAs(User::factory()->hasAttached($school)->create());

    $page->call('save')->assertForbidden();

    $this->assertDatabaseHas('licensing_packages', ['id' => $package->id, 'label' => 'Turma mensal']);
});

test('invalid original prices cannot be saved or published', function (string $original, bool $publish): void {
    globalSalesCatalog();
    $input = array_replace(globalSalesPlan(), ['original_price' => $original, 'publish' => $publish]);

    Livewire::test(GlobalCreditSales::class)->set('plan', $input)->call('save')->assertHasErrors('plan.original_price');

    expect(app(GlobalCreditPlans::class)->drafts())->toBeEmpty();
    $this->assertDatabaseCount('licensing_packages', 0);
})->with(['equal' => ['119,90', true], 'lower in draft' => ['119,89', false], 'negative' => ['-200', true], 'extra decimals' => ['130.123', false]]);

test('clearing the original price on a draft removes the discount before publishing', function (): void {
    globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', array_replace(globalSalesPlan(), ['publish' => false, 'original_price' => '250']))
        ->call('save')->assertHasNoErrors();

    $page->call('editDraft', array_key_first(app(GlobalCreditPlans::class)->drafts()))
        ->set('plan.original_price', '')->set('plan.publish', true)->call('save')->assertHasNoErrors();

    expect(LicensingPackage::sole()->original_price_cents)->toBeNull();
    $this->get(route('global-credits.show'))->assertOk()->assertDontSeeText('Você economiza');
});

test('the administrator cannot add invalid bonuses or exceed the package limit', function (): void {
    globalSalesCatalog();
    $page = Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan());
    foreach ([-1, '1.5', 9989] as $bonus) {
        $page->set('plan.bonus_credits', $bonus)->call('save')->assertHasErrors('plan.bonus_credits');
    }
    $page->set('plan.bonus_credits', 0)->set('plan.sales_badge', 'Outro')->call('save')->assertHasErrors('plan.sales_badge');
    $this->assertDatabaseCount('licensing_packages', 0);
    $page->set('plan.sales_badge', '')->set('plan.bonus_credits', '')->call('save')->assertHasNoErrors();
    $this->get(route('global-credits.show'))->assertOk()->assertDontSeeText('bônus')->assertSeeText('R$ 9,99 por crédito');
});

test('a package created in the admin delivers a single activation by official email and sends a separate Chait notice', function (int $bonus): void {
    [$school, , $hook] = globalSalesCatalog();
    $total = 12 + $bonus;
    Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan() + ['bonus_credits' => $bonus])->call('save')->assertHasNoErrors();
    $partner = School::factory()->create(['partner_since' => now()]);
    Course::factory()->for($partner)->create();
    $buyer = User::factory()->hasAttached($partner)->create();
    auth()->logout();
    Http::preventStrayRequests();
    Http::fake([$school->chait_webhook_url => Http::response(['status' => 'processed', 'flow_result' => ['status' => 'started']])]);
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])
        ->makePartial()->shouldAllowMockingProtectedMethods();
    $connections->shouldReceive('resolveAddresses')->once()->with('chait.example.test')->andReturn(['8.8.8.8']);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $email, string $subject, string $body, string $html) use ($school, $buyer, &$token, $total, $bonus): bool {
        preg_match('~/ativar/([a-zA-Z0-9]{64})~', $body, $matches);
        $token = $matches[1] ?? null;

        return $sender->is($school) && $email === $buyer->email && str_contains($subject, 'créditos globais')
            && str_contains($body, $total.' créditos globais') && str_contains($html, '30 minutos') && $token && str_contains($html, $token)
            && ($bonus ? str_contains($body, '12 + 3 de bônus') : ! str_contains($body, 'bônus'));
    });
    app()->instance(SchoolIntegrationConnections::class, $connections);
    $json = json_encode([
        'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'T-123'],
        'customer' => ['email' => $buyer->email, 'name' => 'Ana', 'phone' => '(27) 99999-9011'],
        'items' => [['product_id' => '112', 'offer_id' => '024', 'currency' => 'BRL', 'amount_cents' => 11990]],
    ], JSON_THROW_ON_ERROR);
    $send = fn (string $json) => $this->call('POST', route('api.enrollment-webhooks.store', $hook->key), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $school->licensing_payment_secret),
    ], $json);

    $send($json)->assertAccepted();
    $send($json)->assertAccepted();
    expect(DB::table('licensing_orders')->sole()->claim_state)->toBe('invited');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === $school->chait_webhook_url
        && $request['event'] === 'school.credits_approved' && $request['whatsapp'] === '5527999999011'
        && $request['mensagem'] === $request['access_instructions'] && $request['credits'] === $total && $request['bonus_credits'] === $bonus && ! str_contains($request->body(), $token)
        && str_contains($request['access_instructions'], 'de bônus') === ($bonus > 0));
    $this->assertDatabaseCount('school_credit_lots', 0);
    $this->actingAs($buyer)->get(route('licensing.claim.show', $token))->assertOk()->assertSeeText($total.' créditos globais');
    $this->post(route('licensing.claim.activate', $token), ['school_id' => $partner->id])->assertRedirect(PartnerCredits::getUrl());
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe($total)
        ->and(DB::table('school_credit_lots')->sole()->quantity)->toBe($total)
        ->and(DB::table('school_credit_units')->distinct()->count('expires_at'))->toBe(1);
    if ($bonus) {
        $this->get(PartnerCredits::getUrl())->assertOk()->assertSeeText('Compra · 12 + 3 de bônus')->assertSeeText('+15');
    }
    $this->assertDatabaseCount('license_credit_lots', 0);
    $refund = json_decode($json, true);
    unset($refund['status'], $refund['customer']);
    $refund['event'] = 'refunded';
    $send(json_encode($refund, JSON_THROW_ON_ERROR))->assertAccepted();
    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(0);
    $this->assertDatabaseCount('school_credit_entries', 2);
})->with([0, 3]);

test('the super admin can test the credit event with fictitious data before a purchase', function (): void {
    [$school] = globalSalesCatalog();
    $school->forceFill(['chait_verified_at' => null])->save();
    Http::preventStrayRequests();
    Http::fake([$school->chait_webhook_url => Http::response(['status' => 'received'])]);
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])
        ->makePartial()->shouldAllowMockingProtectedMethods();
    $connections->shouldReceive('resolveAddresses')->once()->with('chait.example.test')->andReturn(['8.8.8.8']);
    app()->instance(SchoolIntegrationConnections::class, $connections);

    Livewire::test(GlobalCreditSales::class)->call('testChait')->assertNotified('Amostra de créditos recebida pelo Chait');
    Http::assertSent(fn (Request $request): bool => $request['event'] === 'school.credits_approved'
        && $request['event_id'] === 'simulacao' && $request['whatsapp'] === 'telefone-ficticio' && $request['credits'] === 10);
    expect($school->refresh()->chait_verified_at)->not->toBeNull();
    $this->assertDatabaseCount('licensing_orders', 0);
});

test('the financial test mode checks signatures and global plan prices without processing the sale', function (): void {
    [$school, , $hook] = globalSalesCatalog();
    config(['eduflow.licensing.paid_provider_verified' => false]);
    Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan() + ['original_price' => '239,80'])->call('save')->assertHasNoErrors();
    $hook->forceFill(['enabled' => false, 'testing_until' => now()->addMinutes(15)])->save();
    $settings = app(EnrollmentWebhookSettings::class);
    $send = function (int $amount, bool $signed) use ($school, $hook, $settings): string {
        $json = json_encode([
            'test' => true, 'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'sample'],
            'customer' => ['email' => 'sample@example.test'],
            'items' => [['product_id' => '112', 'offer_id' => '024', 'currency' => 'BRL', 'amount_cents' => $amount]],
        ], JSON_THROW_ON_ERROR);
        $headers = $signed ? ['HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $school->licensing_payment_secret)] : [];
        $this->call('POST', route('api.enrollment-webhooks.store', $hook->key), [], [], [], ['CONTENT_TYPE' => 'application/json'] + $headers, $json)
            ->assertOk()->assertJsonPath('test', true);

        return $settings->diagnostics($hook)['result'];
    };

    expect($send(11990, false))->toContain('sem assinatura válida');
    expect($send(11991, true))->toContain('o preço');
    expect($send(23980, true))->toContain('o preço');
    expect($send(11990, true))->toContain('produto, oferta e valor compatíveis');
    $this->assertDatabaseCount('licensing_orders', 0);
    $this->assertDatabaseCount('school_credit_lots', 0);
});

test('the super admin can see the free registration card without starting a registration', function (): void {
    globalSalesCatalog();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();

    $this->get(route('global-credits.show'))->assertOk()
        ->assertSeeTextInOrder(['Pacotes de créditos globais', 'Cadastro gratuito', 'Começar gratuitamente'])
        ->assertDontSee(route('partner.create'));
});

test('visitors can start for free alongside paid packages when public registration is open', function (): void {
    globalSalesCatalog();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    auth()->logout();

    $this->get(route('global-credits.show'))->assertOk()
        ->assertSeeInOrder([
            'Pacotes de créditos globais',
            'href="'.route('partner.create').'"',
            'Começar gratuitamente',
            'Turma mensal',
            'Comprar agora',
        ], false);
});

test('legacy free registration links still show the course selection steps', function (): void {
    globalSalesCatalog();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    auth()->logout();

    $this->get(route('partner.create', ['origem' => 'creditos']))->assertOk()
        ->assertSeeText('Depois do cadastro')
        ->assertDontSeeText('Você voltará aos pacotes');
});

test('free registration from the sales page takes the verified owner straight to the school catalog', function (array|string $confirmation): void {
    [$official] = globalSalesCatalog();
    Livewire::test(PartnerSettings::class)->set('options.mode', 'public')->call('configure')->assertHasNoErrors();
    auth()->logout();
    Http::preventStrayRequests();
    Http::fake([$official->chait_webhook_url => Http::response($confirmation)]);
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])->makePartial()->shouldAllowMockingProtectedMethods();
    $connections->shouldReceive('resolveAddresses')->once()->with('chait.example.test')->andReturn(['8.8.8.8']);
    $connections->shouldReceive('sendEmail')->once()
        ->withArgs(function (School $sender, string $recipient, string $subject, string $body) use (&$emailCode): bool {
            preg_match('/Seu código: ([0-9]{6})/', $body, $matches);
            $emailCode = $matches[1];

            return $recipient === 'owner@example.test';
        });
    app()->instance(SchoolIntegrationConnections::class, $connections);
    $start = route('partner.create');
    $this->get(route('global-credits.show'))->assertOk()->assertSee('href="'.$start.'"', false)->assertSeeText('Começar gratuitamente');
    $this->get($start)->assertOk()->assertSeeText('Escolha os cursos sem cartão.');
    $this->post(route('partner.store'), ['name' => 'Lia', 'school_name' => 'Escola Horizonte', 'email' => 'owner@example.test', 'password' => 'MinhaEscola123', 'whatsapp' => '11999991234'])
        ->assertRedirectToRoute('partner.check');
    Http::assertNothingSent();
    $this->post(route('partner.verify'), ['code' => $emailCode])->assertRedirectToRoute('partner.check')->assertSessionHasNoErrors();
    $this->get(route('partner.check'))->assertOk()->assertSeeText('Confirmar e escolher cursos')->assertSee('href="'.$start.'"', false);
    Http::assertSentCount(1);
    $payload = Http::recorded()->sole()[0]->data();
    expect($payload)->toMatchArray(['event' => 'school.registration_code', 'whatsapp' => '5511999991234']);
    expect($payload['mensagem'])->toContain($payload['code'], 'WhatsApp', '10 minutos');
    expect($payload['code'])->not->toBe($emailCode);
    $this->post(route('partner.verify'), ['code' => $payload['code']])->assertRedirect(PartnerCatalogPage::getUrl());
    $owner = User::where('email', 'owner@example.test')->sole();
    $this->assertAuthenticatedAs($owner);
    expect($owner->email_verified_at)->not->toBeNull()
        ->and(session('school_context_id'))->toBe($owner->schools()->sole()->id);
    $this->get(PartnerCatalogPage::getUrl())->assertOk()->assertSeeText('Quais cursos você quer vender?');
    $this->assertDatabaseCount('licensing_orders', 0);
    $this->assertDatabaseCount('school_credit_lots', 0);
})->with([
    'flow started' => [['status' => 'processed', 'flow_result' => ['status' => 'started']]],
    'processed without flow details' => [['status' => 'processed']],
    'webhook receipt' => [['status' => 'received']],
    'simple success' => [['success' => true]],
    'plain acknowledgement' => ['OK'],
    'empty acknowledgement' => [''],
]);

test('a failed Chait notification cannot invalidate the invitation or trigger an extra charge on resend', function (): void {
    [$school, , $hook] = globalSalesCatalog();
    Livewire::test(GlobalCreditSales::class)->set('plan', globalSalesPlan())->call('save')->assertHasNoErrors();
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])->makePartial();
    $connections->shouldReceive('sendEmail')->twice()->withArgs(function (School $sender, string $recipient, string $subject, string $body) use (&$tokens): bool {
        preg_match('~/ativar/([a-zA-Z0-9]+)~', $body, $matches);
        $tokens[] = $matches[1];

        return $recipient === 'owner@example.test';
    });
    $connections->shouldReceive('sendChait')->once()->andThrow(new RuntimeException('Canal temporariamente indisponível'));
    app()->instance(SchoolIntegrationConnections::class, $connections);
    $json = json_encode([
        'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'resend-1'],
        'customer' => ['email' => 'owner@example.test', 'name' => 'Ana', 'phone' => '27999999011'],
        'items' => [['product_id' => '112', 'offer_id' => '024', 'currency' => 'BRL', 'amount_cents' => 11990]],
    ], JSON_THROW_ON_ERROR);
    $this->call('POST', route('api.enrollment-webhooks.store', $hook->key), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $school->licensing_payment_secret),
    ], $json)->assertAccepted();

    expect(DB::table('licensing_orders')->sole()->claim_state)->toBe('invited');
    $this->travel(31)->minutes();
    $this->post(route('licensing.claim.resend', $tokens[0]))->assertRedirect();
    expect($tokens[0])->not->toBe($tokens[1]);
    $this->assertDatabaseCount('licensing_orders', 1);
    $this->assertDatabaseCount('school_credit_lots', 0);
});
