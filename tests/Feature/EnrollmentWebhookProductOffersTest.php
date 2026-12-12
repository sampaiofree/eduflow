<?php

use App\Filament\Resources\Schools\Pages\EditEnrollmentWebhook;
use App\Filament\Resources\Schools\Pages\ManageEnrollmentWebhooks;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use App\Services\PaymentOfferWriter;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function productOfferFixture(string $strategy = 'product_offer'): array
{
    $school = School::factory()->create(['smtp_enabled' => true]);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true,
        'identification_strategy' => $strategy, 'mapping_validated_at' => now(), 'mapping' => [
            'name' => ['customer', 'name'], 'email' => ['customer', 'email'], 'whatsapp' => ['customer', 'phone'],
            'external_offer_id' => ['items', ['wildcard' => true], 'offer_id'],
            ...($strategy === 'product_offer' ? ['external_product_id' => ['items', ['wildcard' => true], 'product_id']] : []),
            'external_reference' => ['transaction', 'code'],
        ]]);
    $plans = [];
    foreach ([null, '12345', '67890'] as $index => $product) {
        $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published', 'title' => ['Legado', 'Administrativo', 'Informática'][$index]]);
        $plan = Plan::factory()->active()->create(['course_id' => $course->id]);
        PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_product_id' => $product, 'external_offer_id' => '987', 'plan_id' => $plan->id]);
        $plans[$product ?? 'legacy'] = $plan;
    }

    return [$school, $webhook, route('api.enrollment-webhooks.store', ['key' => $webhook->key]), $plans];
}

function productOfferPayload(array $items = [['product_id' => '12345', 'offer_id' => '987'], ['product_id' => '67890', 'offer_id' => '987']], string $transaction = 'TX001'): array
{
    return ['customer' => ['name' => 'Maria Silva', 'email' => 'maria@example.test', 'phone' => '+5527999999999'],
        'transaction' => ['code' => $transaction], 'items' => $items];
}

function productOfferAdmin(School $school): void
{
    setAdminPanel();
    test()->actingAs(User::factory()->hasAttached($school)->create());
}

function saveProductOfferStrategy(EnrollmentWebhook $webhook, string $strategy): void
{
    $settings = app(EnrollmentWebhookSettings::class);
    $fields = $settings->analyze($webhook, 'strategy-test', json_encode(productOfferPayload(), JSON_THROW_ON_ERROR));
    $mapping = $webhook->mapping;
    if ($strategy === 'product_offer') {
        $mapping['external_product_id'] = ['items', ['wildcard' => true], 'product_id'];
    }
    $selection = [];
    foreach ($mapping as $field => $segments) {
        $selection[$field] = array_key_first(array_filter($fields, fn (array $entry): bool => $entry['segments'] === $segments));
    }
    $settings->save($webhook, $webhook->name, $selection, 'strategy-test', $strategy);
}

test('compound carts release the exact plans and deduplicate pairs without collapsing equal offer IDs', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, , $url, $plans] = productOfferFixture();
    $payload = productOfferPayload();
    $payload['items'][] = $payload['items'][0];

    $this->postJson($url, $payload)->assertCreated()->assertJsonCount(2, 'results')
        ->assertJsonPath('results.0.product_id', '12345')->assertJsonPath('results.1.product_id', '67890');
    $payload['items'] = array_reverse($payload['items']);
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('created', false);

    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 1);
    foreach (['12345', '67890'] as $product) {
        $this->assertDatabaseHas('enrollments', ['school_id' => $school->id, 'external_product_id' => $product, 'external_offer_id' => '987', 'plan_id' => $plans[$product]->id]);
    }
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('an unmatched compound pair stays pending even when legacy and other product mappings exist', function (): void {
    Queue::fake();
    [, , $url] = productOfferFixture();

    $this->postJson($url, productOfferPayload([['product_id' => '99999', 'offer_id' => '987']]))->assertUnprocessable()
        ->assertJsonPath('results.0.product_id', '99999')->assertJsonPath('results.0.reason', 'Oferta não vinculada.');

    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('leads', 0);
    Queue::assertNothingPushed();
});

test('offer-only webhooks ignore product mappings even when only one exists', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, , $url, $plans] = productOfferFixture('offer_only');
    $this->postJson($url, productOfferPayload())->assertCreated()->assertJsonCount(1, 'results')->assertJsonMissingPath('results.0.product_id');
    $this->assertDatabaseHas('enrollments', ['plan_id' => $plans['legacy']->id, 'external_product_id' => null]);
    PaymentOfferMapping::where('school_id', $school->id)->whereNull('external_product_id')->delete();
    PaymentOfferMapping::where('school_id', $school->id)->where('external_product_id', '67890')->delete();

    $this->postJson($url, productOfferPayload(transaction: 'TX002'))->assertUnprocessable()->assertJsonPath('processing_status', 'pending');

    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('invalid product or offer members reject the entire event with 422 before persistence', function (array $items, string $field): void {
    Queue::fake();
    [, , $url] = productOfferFixture();

    $this->postJson($url, productOfferPayload($items))->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 0);
    $this->assertDatabaseCount('leads', 0);
    Queue::assertNothingPushed();
})->with([
    'missing product' => [[['offer_id' => '987']], 'external_product_id'],
    'missing offer' => [[['product_id' => '12345']], 'external_offer_id'],
    'null product' => [[['product_id' => null, 'offer_id' => '987']], 'external_product_id'],
    'empty product' => [[['product_id' => '', 'offer_id' => '987']], 'external_product_id'],
    'spaced product' => [[['product_id' => ' 12345', 'offer_id' => '987']], 'external_product_id'],
    'float product' => [[['product_id' => 123.45, 'offer_id' => '987']], 'external_product_id'],
    'boolean product' => [[['product_id' => true, 'offer_id' => '987']], 'external_product_id'],
    'array product' => [[['product_id' => ['12345'], 'offer_id' => '987']], 'external_product_id'],
    'array offer' => [[['product_id' => '12345', 'offer_id' => ['987']]], 'external_offer_id'],
    'empty cart' => [[], 'external_offer_id'],
    'second item incomplete' => [[['product_id' => '12345', 'offer_id' => '987'], ['offer_id' => '987']], 'external_product_id'],
]);

test('commercial paths cannot cross independent collections or broadcast scalar IDs', function (array $productPath): void {
    Queue::fake();
    [, $webhook, $url] = productOfferFixture();
    $mapping = $webhook->mapping;
    $mapping['external_product_id'] = $productPath;
    $webhook->forceFill(['mapping' => $mapping])->save();

    $this->postJson($url, productOfferPayload() + ['products' => [['id' => '12345'], ['id' => '67890']], 'product_id' => '12345'])
        ->assertUnprocessable()->assertJsonValidationErrors('mappingData.external_product_id')->assertJsonPath('message', 'Produto e oferta devem pertencer ao mesmo item da mesma coleção.');

    $this->assertDatabaseCount('enrollment_webhook_purchases', 0);
    Queue::assertNothingPushed();
})->with([
    'different collections' => [['products', ['wildcard' => true], 'id']],
    'scalar and collection' => [['product_id']],
]);

test('nested collection pairs and literal keys stay correlated in previews and processing', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url] = productOfferFixture();
    $mapping = $webhook->mapping;
    $mapping['external_product_id'] = ['data.items', ['wildcard' => true], '*', ['wildcard' => true], 'product.id'];
    $mapping['external_offer_id'] = ['data.items', ['wildcard' => true], '*', ['wildcard' => true], 'offer.id'];
    $webhook->forceFill(['mapping' => $mapping])->save();
    $payload = productOfferPayload() + ['data.items' => [
        ['*' => [['product.id' => '12345', 'offer.id' => '987']]],
        ['*' => [['product.id' => '67890', 'offer.id' => '987']]],
    ]];
    productOfferAdmin($school);
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->call('analyzePayload', json_encode($payload, JSON_THROW_ON_ERROR))->assertHasNoErrors()
        ->assertSee('Ofertas identificadas: 2')->assertSee('Administrativo')->assertSee('Informática')->assertDontSee('Maria Silva');

    $this->postJson($url, $payload)->assertCreated()->assertJsonCount(2, 'results');

    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('a valid scalar pair preserves prefixed identifiers leading zeros and case', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url, $plans] = productOfferFixture();
    $mapping = $webhook->mapping;
    $mapping['external_product_id'] = ['product.id'];
    $mapping['external_offer_id'] = ['*'];
    $webhook->forceFill(['mapping' => $mapping])->save();
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_product_id' => 'SKU-0001', 'external_offer_id' => 'Offer-009', 'plan_id' => $plans['12345']->id]);
    $payload = productOfferPayload() + ['product.id' => 'SKU-0001', '*' => 'Offer-009'];

    $this->postJson($url, $payload)->assertCreated()->assertJsonPath('results.0.product_id', 'SKU-0001');
    $payload['product.id'] = 'sku-0001';
    $payload['transaction']['code'] = 'TX002';
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonPath('processing_status', 'pending');

    $this->assertDatabaseHas('enrollments', ['external_product_id' => 'SKU-0001', 'external_offer_id' => 'Offer-009']);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('compound references without a transaction deduplicate across cart order and size', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [, $webhook, $url] = productOfferFixture();
    $mapping = $webhook->mapping;
    unset($mapping['external_reference']);
    $webhook->forceFill(['mapping' => $mapping])->save();
    $items = productOfferPayload()['items'];

    $this->postJson($url, productOfferPayload([$items[0]]))->assertCreated();
    $this->postJson($url, productOfferPayload(array_reverse($items)))->assertCreated();
    $this->postJson($url, productOfferPayload([$items[1]]))->assertOk()->assertJsonPath('created', false);

    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('compound purchases merge new pairs and retain the existing transaction conflict protection', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [, , $url] = productOfferFixture();
    $payload = productOfferPayload();
    $this->postJson($url, productOfferPayload([$payload['items'][0]]))->assertCreated();
    $this->postJson($url, productOfferPayload([$payload['items'][1]]))->assertCreated()->assertJsonCount(2, 'results');
    $payload['customer']['email'] = 'different@example.test';

    $this->postJson($url, $payload)->assertConflict();

    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('new webhooks recommend compound identification while legacy defaults remain offer-only', function (): void {
    [$school] = productOfferFixture();
    productOfferAdmin($school);

    $created = app(EnrollmentWebhookSettings::class)->create($school, 'Nova integração');
    $legacy = EnrollmentWebhook::factory()->create(['school_id' => $school->id]);

    expect($created->fresh()->identification_strategy)->toBe('product_offer');
    expect($legacy->fresh()->identification_strategy)->toBe('offer_only');
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $created->id])
        ->call('analyzePayload', json_encode(productOfferPayload(), JSON_THROW_ON_ERROR))->call('save')->assertHasNoErrors();
    expect($created->fresh()->mapping['external_product_id'])->toBe(['items', ['wildcard' => true], 'product_id']);
});

test('strategy changes before the first enrollment disable reception and require compatible offers for activation', function (): void {
    [$school, $webhook] = productOfferFixture('offer_only');
    productOfferAdmin($school);
    saveProductOfferStrategy($webhook, 'product_offer');

    expect($webhook->fresh()->identification_strategy)->toBe('product_offer');
    expect($webhook->fresh()->enabled)->toBeFalse();
    $settings = app(EnrollmentWebhookSettings::class);
    expect($settings->canActivate($webhook->fresh()))->toBeTrue();
    PaymentOfferMapping::where('school_id', $school->id)->whereNotNull('external_product_id')->delete();
    expect($settings->canActivate($webhook->fresh()))->toBeFalse();
});

test('a pending purchase keeps its original strategy after the webhook changes mode', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url, $plans] = productOfferFixture('offer_only');
    PaymentOfferMapping::where('school_id', $school->id)->whereNull('external_product_id')->delete();
    $purchaseId = $this->postJson($url, productOfferPayload())->assertUnprocessable()->json('purchase_id');
    productOfferAdmin($school);
    saveProductOfferStrategy($webhook, 'product_offer');
    app(EnrollmentWebhookSettings::class)->activate($webhook->fresh(), true);
    $this->postJson($url, productOfferPayload())->assertCreated()->assertJsonCount(2, 'results');
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_offer_id' => '987', 'plan_id' => $plans['legacy']->id]);

    $result = app(EnrollmentWriter::class)->retryWebhookPurchase($webhook->fresh(), $purchaseId);

    expect($result['processing_status'])->toBe('complete');
    expect($result['results'])->toHaveCount(1);
    expect(EnrollmentWebhookPurchase::findOrFail($purchaseId)->identification_strategy)->toBe('offer_only');
    $this->assertDatabaseHas('enrollments', ['external_product_id' => null, 'plan_id' => $plans['legacy']->id]);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 4);
});

test('the backend freezes commercial strategy after an enrollment including revoked enrollments', function (bool $enabled, string $status): void {
    [$school, $webhook, , $plans] = productOfferFixture('offer_only');
    $webhook->forceFill(['enabled' => $enabled])->save();
    Enrollment::factory()->create(['school_id' => $school->id, 'course_id' => $plans['legacy']->course_id, 'plan_id' => $plans['legacy']->id,
        'enrollment_webhook_id' => $webhook->id, 'status' => $status]);
    productOfferAdmin($school);

    expect(fn () => saveProductOfferStrategy($webhook, 'product_offer'))->toThrow(ValidationException::class,
        'Este webhook já possui matrículas registradas. Para proteger o histórico de compras, a estratégia de identificação não pode ser alterada.');

    expect($webhook->fresh()->identification_strategy)->toBe('offer_only');
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->assertSee('Este webhook já possui matrículas registradas.');
})->with([[true, 'active'], [false, 'revoked']]);

test('the database rejects duplicate commercial identities including null products', function (?string $product): void {
    [$school, , , $plans] = productOfferFixture();
    $row = ['school_id' => $school->id, 'external_product_id' => $product, 'external_offer_id' => '987', 'plan_id' => $plans['legacy']->id];

    expect(fn () => DB::table('payment_offer_mappings')->insert($row))->toThrow(UniqueConstraintViolationException::class);
})->with(['legacy' => [null], 'compound' => ['12345']]);

test('offer forms create compound mappings show product searches and reject missing products', function (): void {
    [$school, , , $plans] = productOfferFixture();
    productOfferAdmin($school);
    $input = ['identification_strategy' => 'product_offer', 'external_product_id' => 'SKU-0007', 'external_offer_id' => '987',
        'course_id' => $plans['12345']->course_id, 'plan_id' => $plans['12345']->id];
    $page = Livewire::test(ManageEnrollmentWebhooks::class, ['record' => $school->id]);

    $page->callAction('addOffer', $input)->assertHasNoErrors()->set('offerSearch', 'SKU-0007')->assertSee('SKU-0007')->assertDontSee('Informática');
    $page->callAction('addOffer', array_replace($input, ['external_product_id' => null]))->assertHasErrors();

    $this->assertDatabaseHas('payment_offer_mappings', ['school_id' => $school->id, 'external_product_id' => 'SKU-0007', 'external_offer_id' => '987']);
    expect(fn () => app(PaymentOfferWriter::class)->save($school, array_replace($input, ['external_product_id' => null])))->toThrow(ValidationException::class);
});

test('used compound mappings protect only their own product identity and destination', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, , $url, $plans] = productOfferFixture();
    $this->postJson($url, productOfferPayload([['product_id' => '12345', 'offer_id' => '987']]))->assertCreated();
    productOfferAdmin($school);
    $writer = app(PaymentOfferWriter::class);
    $mapping = PaymentOfferMapping::where('school_id', $school->id)->where('external_product_id', '12345')->sole();
    $input = ['external_product_id' => '12345', 'external_offer_id' => '987', 'course_id' => $plans['67890']->course_id, 'plan_id' => $plans['67890']->id];

    expect(fn () => $writer->save($school, $input, $mapping->id))->toThrow(ValidationException::class);
    expect(fn () => $writer->save($school, array_replace($input, ['external_product_id' => 'new-product']), $mapping->id))->toThrow(ValidationException::class);
    $writer->delete($school, $mapping->id);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $writer->save($school, array_replace($input, ['external_product_id' => 'new-product']));

    $this->assertDatabaseHas('payment_offer_mappings', ['external_product_id' => 'new-product', 'plan_id' => $plans['67890']->id]);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('compound partial purchases recover only the missing pair without duplicating existing access', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url, $plans] = productOfferFixture();
    PaymentOfferMapping::where('school_id', $school->id)->where('external_product_id', '67890')->delete();
    $id = $this->postJson($url, productOfferPayload())->assertStatus(207)->assertJsonPath('results.1.product_id', '67890')->json('purchase_id');
    productOfferAdmin($school);
    $purchase = EnrollmentWebhookPurchase::findOrFail($id);
    expect($purchase->getRawOriginal('data'))->not->toContain('Maria Silva', '12345', '67890');
    $notice = Enrollment::findOrFail($purchase->notice_enrollment_id);
    $delivery = $notice->delivery;
    foreach ($delivery as &$attempt) {
        $attempt['status'] = 'accepted';
    }
    unset($attempt);
    $notice->forceFill(['delivery' => $delivery])->save();
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_product_id' => '67890', 'external_offer_id' => '987', 'plan_id' => $plans['67890']->id]);

    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->assertSee('Produto 67890 +')->call('retryPurchase', $id)->assertHasNoErrors()->assertNotified('Compra recuperada');
    $this->postJson($url, productOfferPayload())->assertOk()->assertJsonPath('created', false);

    expect($purchase->fresh()->status)->toBe('complete');
    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('compound pending purchases retain product identification when the webhook switches to offer-only', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url, $plans] = productOfferFixture();
    PaymentOfferMapping::where('school_id', $school->id)->whereNotNull('external_product_id')->delete();
    $id = $this->postJson($url, productOfferPayload())->assertUnprocessable()->json('purchase_id');
    productOfferAdmin($school);
    saveProductOfferStrategy($webhook, 'offer_only');
    app(EnrollmentWebhookSettings::class)->activate($webhook->fresh(), true);
    foreach (['12345', '67890'] as $product) {
        PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_product_id' => $product, 'external_offer_id' => '987', 'plan_id' => $plans[$product]->id]);
    }

    $result = app(EnrollmentWriter::class)->retryWebhookPurchase($webhook->fresh(), $id);

    expect($result['processing_status'])->toBe('complete');
    expect(array_column($result['results'], 'product_id'))->toBe(['12345', '67890']);
    $this->assertDatabaseMissing('enrollments', ['plan_id' => $plans['legacy']->id]);
    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('commercial identities and transactions remain isolated across schools webhooks and purchases', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url] = productOfferFixture();
    $other = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true, 'identification_strategy' => 'product_offer', 'mapping' => $webhook->mapping]);
    [, , $foreignUrl] = productOfferFixture();

    $this->postJson($url, productOfferPayload())->assertCreated();
    $this->postJson($url, productOfferPayload(transaction: 'TX002'))->assertCreated();
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => $other->key]), productOfferPayload())->assertCreated();
    $this->postJson($foreignUrl, productOfferPayload())->assertCreated();

    $this->assertDatabaseCount('enrollments', 8);
    $this->assertDatabaseCount('leads', 2);
    expect(Enrollment::pluck('external_reference')->unique())->toHaveCount(8);
    Queue::assertPushed(SendEnrollmentNotice::class, 8);
});

test('commercial mapping validation preserves distinct case and blocks duplicates in each modality', function (): void {
    [$school, , , $plans] = productOfferFixture();
    productOfferAdmin($school);
    $writer = app(PaymentOfferWriter::class);
    $input = ['external_product_id' => 'SKU-0001', 'external_offer_id' => 'Offer-0001', 'course_id' => $plans['12345']->course_id, 'plan_id' => $plans['12345']->id];
    $writer->save($school, $input);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $writer->save($school, array_replace($input, ['external_product_id' => 'sku-0001']));
    $writer->save($school, array_replace($input, ['external_offer_id' => 'offer-0001']));
    $writer->save($school, array_replace($input, ['external_product_id' => null]));
    expect(fn () => $writer->save($school, array_replace($input, ['external_product_id' => null])))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('payment_offer_mappings', 7);
});

test('incompatible commercial paths cannot be saved and their preview explains the mismatch', function (): void {
    [$school, $webhook] = productOfferFixture();
    productOfferAdmin($school);
    $payload = productOfferPayload() + ['products' => [['product_id' => '12345']]];
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->call('analyzePayload', json_encode($payload, JSON_THROW_ON_ERROR));
    $fields = $page->get('fields');
    $id = array_key_first(array_filter($fields, fn (array $entry): bool => $entry['segments'] === ['products', ['wildcard' => true], 'product_id']));

    $page->set('mappingData.external_product_id', $id)->assertSee('Produto e oferta devem pertencer ao mesmo item da mesma coleção.')
        ->call('save')->assertHasErrors('mappingData.external_product_id');

    expect($webhook->fresh()->mapping['external_product_id'])->toBe(['items', ['wildcard' => true], 'product_id']);
});

test('upgrading legacy purchases preserves references mappings and retry behavior', function (): void {
    withIsolatedProductDatabase(function (): void {
        Queue::fake([SendEnrollmentNotice::class]);
        [$school, $webhook, $url] = productOfferFixture('offer_only');
        PaymentOfferMapping::where('school_id', $school->id)->whereNotNull('external_product_id')->delete();
        $payload = productOfferPayload([['offer_id' => '987'], ['offer_id' => 'unknown']]);
        $id = $this->postJson($url, $payload)->assertStatus(207)->json('purchase_id');
        $reference = Enrollment::sole()->external_reference;
        $purchase = EnrollmentWebhookPurchase::findOrFail($id);
        $data = $purchase->data;
        unset($data['identification_strategy']);
        $purchase->forceFill(['data' => $data])->save();
        $migration = require database_path('migrations/2026_12_12_121347_add_product_identification_to_enrollment_webhooks.php');

        $migration->down();
        $migration->up();
        $this->postJson($url, $payload)->assertStatus(207)->assertJsonPath('results.0.created', false);
        productOfferAdmin($school);
        $result = app(EnrollmentWriter::class)->retryWebhookPurchase($webhook->fresh(), $id);

        expect($result['processing_status'])->toBe('partial');
        expect(Enrollment::sole()->external_reference)->toBe($reference);
        expect($webhook->fresh()->identification_strategy)->toBe('offer_only');
        expect(PaymentOfferMapping::sole()->external_product_id)->toBeNull();
        expect($purchase->fresh()->identification_strategy)->toBe('offer_only');
        $this->assertDatabaseCount('enrollments', 1);
        Queue::assertPushed(SendEnrollmentNotice::class, 2);
    });
});

function withIsolatedProductDatabase(Closure $callback): void
{
    test()->refreshDatabase();
    $path = tempnam(sys_get_temp_dir(), 'eduflow-products-');
    $originalConnection = DB::getDefaultConnection();
    config(['database.connections.product_isolated' => array_replace(config('database.connections.sqlite'), ['database' => $path, 'busy_timeout' => 10000])]);
    DB::setDefaultConnection('product_isolated');
    try {
        Artisan::call('migrate', ['--database' => 'product_isolated', '--force' => true, '--no-interaction' => true]);
        $callback($path);
    } finally {
        DB::purge('product_isolated');
        DB::setDefaultConnection($originalConnection);
        foreach ([$path, $path.'-wal', $path.'-shm'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

test('simultaneous compound carts commit each pair once with one consolidated notice per channel', function (): void {
    withIsolatedProductDatabase(function (string $databasePath): void {
        [, $webhook] = productOfferFixture();
        $key = $webhook->key;
        $json = json_encode(productOfferPayload(), JSON_THROW_ON_ERROR);
        $deliver = productOfferConcurrentDelivery($databasePath, $key, $json);

        $statuses = Concurrency::driver('process')->run([$deliver, $deliver], timeout: 20);
        sort($statuses);

        expect($statuses)->toBe([200, 201]);
        $this->assertDatabaseCount('enrollments', 2);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('enrollment_webhook_purchases', 1);
        $this->assertDatabaseCount('jobs', 2);
    });
});

function productOfferConcurrentDelivery(string $databasePath, string $key, string $json): Closure
{
    return static function () use ($databasePath, $key, $json): int {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $databasePath,
            'database.connections.sqlite.busy_timeout' => 10000, 'cache.default' => 'array', 'queue.default' => 'database']);
        DB::purge('sqlite');
        $request = Request::create('/api/v1/webhooks/enrollment/'.$key, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $json);

        return app(Kernel::class)->handle($request)->getStatusCode();
    };
}

test('rollback refuses to discard a compound enrollment even when its mapping was removed', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    [$school, $webhook, $url] = productOfferFixture();
    $this->postJson($url, productOfferPayload())->assertCreated();
    PaymentOfferMapping::where('school_id', $school->id)->whereNotNull('external_product_id')->delete();
    EnrollmentWebhookPurchase::where('school_id', $school->id)->delete();
    $webhook->forceFill(['identification_strategy' => 'offer_only'])->save();
    $migration = require database_path('migrations/2026_12_12_121347_add_product_identification_to_enrollment_webhooks.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'A identificação composta já está em uso. Preserve os dados e aplique uma migration corretiva.');

    $this->assertDatabaseHas('enrollments', ['external_product_id' => '12345', 'external_offer_id' => '987']);
    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});
