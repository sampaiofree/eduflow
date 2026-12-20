<?php

use App\Filament\Pages\MyLicenses;
use App\Filament\Resources\Courses\Pages\ManageLicensing;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Module;
use App\Models\School;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\LicensedCourseComposition;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'eduflow.licensing.legacy_test_mode' => false,
        'eduflow.licensing.enabled' => true,
        'eduflow.licensing.sales_enabled' => true,
        'eduflow.licensing.imports_enabled' => true,
        'eduflow.licensing.paid_provider_verified' => false,
    ]);
});

test('the current catalog rejects a usable draft origin without a credit package and the partner has no import right', function (): void {
    fakeSchoolStorage();
    Queue::fake();
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create();
    $superadmin = User::factory()->create(['is_superadmin' => true]);
    $partnerAdmin = User::factory()->hasAttached($partner)->create();
    $this->actingAs($superadmin)->withSession(['school_context_id' => $official->id]);

    $source = Course::factory()->for($official)->create(['title' => 'Auxiliar Administrativo', 'status' => 'draft']);
    $videoModule = Module::factory()->for($source)->create(['type' => 'video', 'title' => 'Introdução']);
    $materialModule = Module::factory()->for($source)->create(['type' => 'pdf', 'title' => 'Apostilas']);
    $video = Content::factory()->for($source)->for($videoModule)->freeVideo()->create(['access_level' => 'paid', 'status' => 'draft']);
    $material = Content::factory()->for($source)->for($materialModule)->create(['access_level' => 'paid', 'material_format' => 'images']);
    ContentPage::factory()->for($material)->create();
    $editor = app(CourseRecordWriter::class);
    $video = $editor->save($source, Content::class, ['status' => 'published'], $video);
    $material = $editor->save($source, Content::class, ['status' => 'published'], $material);
    $composition = app(LicensedCourseComposition::class);
    expect($composition->usable($video, true))->toBeTrue()
        ->and($composition->usable($material, true))->toBeTrue();
    expect(fn () => app(CoursePublishing::class)->publish($source))->toThrow(ValidationException::class, 'Conteúdo premium publicado exige pelo menos um plano ativo.');

    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($source, ['headline' => 'Licenciamento de Auxiliar Administrativo', 'selection_mode' => 'all']);
    expect($writer->items($offer)->pluck('content_id')->all())->toEqualCanonicalizing([$video->id, $material->id]);
    expect(fn () => $writer->publish($offer, true))->toThrow(ValidationException::class, 'Configure e teste o envio por e-mail, escolha conteúdos e prepare pelo menos um pacote disponível.');
    setAdminPanel();
    Livewire::test(ManageLicensing::class, ['record' => $source->id])
        ->callAction('publish')->assertNotified('Confira os dados antes de continuar');
    expect($offer->fresh()->enabled)->toBeFalse()->and($source->fresh()->status)->toBe('draft');
    $this->get(route('public.course', [$official->slug, $source->slug]))->assertNotFound();
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();

    $this->actingAs($partnerAdmin)->withSession(['school_context_id' => $partner->id]);
    Livewire::test(MyLicenses::class)->assertOk()
        ->assertSee('Nenhuma oferta de licenciamento está disponível')
        ->assertDontSee($offer->headline)
        ->assertDontSee('Criar curso completo')
        ->call('createFull', $offer->id)->assertNotFound();

    $this->assertDatabaseCount('plans', 0);
    $this->assertDatabaseCount('licensing_packages', 0);
    $this->assertDatabaseCount('school_licenses', 0);
    $this->assertDatabaseCount('licensing_orders', 0);
    $this->assertDatabaseCount('licensing_imports', 0);
    $this->assertDatabaseCount('license_credit_lots', 0);
    $this->assertDatabaseCount('license_credit_units', 0);
    $this->assertDatabaseCount('enrollments', 0);
    expect($partner->courses()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the current offer requires verified smtp even with a free package and disappears when sales are paused', function (): void {
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => null]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $official->id]);
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($source, ['headline' => 'Oferta de referência', 'selection_mode' => 'all']);
    $paid = $writer->savePackage($offer, ['label' => 'Pago', 'quantity' => 10, 'is_free' => false, 'price_cents' => 5000, 'checkout_url' => 'https://checkout.example.test/creditos', 'enabled' => true]);
    expect($writer->paidReady($paid))->toBeFalse()->and($writer->packages($offer))->toBeEmpty();
    $free = $writer->savePackage($offer, ['label' => 'Gratuito', 'quantity' => 5, 'is_free' => true, 'price_cents' => 0, 'enabled' => true]);
    expect($writer->packages($offer)->pluck('id')->all())->toBe([$free->id]);
    expect(fn () => $writer->publish($offer, true))->toThrow(ValidationException::class, 'Configure e teste o envio por e-mail');
    expect($offer->fresh()->enabled)->toBeFalse()->and($free->fresh()->published_at)->toBeNull();

    $official->forceFill(['smtp_verified_at' => now()])->save();
    $writer->publish($offer, true);
    expect($offer->fresh()->enabled)->toBeTrue()->and($free->fresh()->published_at)->not->toBeNull();
    $this->get(route('public.course', [$official->slug, $source->slug]))->assertNotFound();
    $this->get(route('licensing.show', $offer->public_key))->assertOk();

    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    setAdminPanel();
    Livewire::test(MyLicenses::class)->assertSee($offer->headline)->assertSee('Ver oferta');
    config(['eduflow.licensing.sales_enabled' => false]);
    Livewire::test(MyLicenses::class)->assertSee('Nenhuma oferta de licenciamento está disponível')->assertDontSee($offer->headline);
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();
    expect($offer->fresh()->enabled)->toBeTrue();
    $this->assertDatabaseCount('licensing_orders', 0);
    $this->assertDatabaseCount('school_licenses', 0);
    $this->assertDatabaseCount('license_credit_units', 0);
});
