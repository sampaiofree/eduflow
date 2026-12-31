<?php

use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerSettings;
use App\Models\Content;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\CourseRecordWriter;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerCatalog;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.pilot_emails' => null]);
    setAdminPanel();
});

function officialPartnerProducer(): School
{
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    test()->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $official->id]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);

    return $official;
}

test('a new published lesson immediately joins an offer that includes the whole course', function (): void {
    $course = Course::factory()->for(officialPartnerProducer())->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);

    $lesson = app(CourseRecordWriter::class)->save($course, Content::class, [
        'title' => 'Segunda aula', 'type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
        'access_level' => 'public', 'status' => 'published',
    ]);

    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $this->get(route('partner.preview', [$offer, $lesson]))->assertOk()->assertSee($lesson->title);
});

test('a lesson excluded while in draft stays out of the partner import when republished', function (): void {
    $course = Course::factory()->for(officialPartnerProducer())->create();
    [$allowed, $excluded] = Content::factory()->for($course)->freeVideo()->count(2)->create();
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($course, ['headline' => $course->title, 'selection_mode' => 'all']);
    $excluded->update(['status' => 'draft']);
    $writer->items($offer);
    $offer = $writer->save($course, ['headline' => $course->title, 'selection_mode' => 'selected', 'content_ids' => [$allowed->id]]);
    $excluded->update(['status' => 'published']);
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $catalog = app(PartnerCatalog::class);

    $catalog->publish($offer, 'available');
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);
    $this->get(route('partner.preview', [$offer, $excluded]))->assertNotFound();
    $catalog->add($partner->id, $offer->id, $offer->refresh()->revision, false);

    $copy = $partner->courses()->sole();
    expect($copy->contents()->sole()->title)->toBe($allowed->title);
});

test('a course disappears from the catalog when its last authorized lesson returns to draft', function (): void {
    $course = Course::factory()->for(officialPartnerProducer())->create();
    [$selected, $other] = Content::factory()->for($course)->freeVideo()->count(2)->create();
    $offer = app(LicensingOfferWriter::class)->save($course, ['headline' => $course->title, 'selection_mode' => 'selected', 'content_ids' => [$selected->id]]);
    app(PartnerCatalog::class)->publish($offer, 'available');
    $partner = School::factory()->create();
    app(SchoolWallet::class)->enroll($partner);
    $this->actingAs(User::factory()->hasAttached($partner)->create())->withSession(['school_context_id' => $partner->id]);

    $selected->update(['status' => 'draft']);

    Livewire::test(PartnerCatalogPage::class)->assertOk()->assertDontSee($course->title)
        ->set('selection', [$offer->id])->call('reviewSelection')->assertHasErrors('selection')
        ->assertSet('selection', [])->assertSee('Removemos da seleção os cursos que saíram do catálogo.');
    $this->get(route('partner.preview', [$offer, $other]))->assertNotFound();
});

test('the official school cannot invite an ineligible account to create a school', function (string $status, bool $superadmin): void {
    officialPartnerProducer();
    $recipient = User::factory()->create(['status' => $status, 'is_superadmin' => $superadmin]);
    $this->mock(SchoolIntegrationConnections::class)->shouldNotReceive('sendEmail');

    Livewire::test(PartnerSettings::class)
        ->set('invite', ['name' => $recipient->name, 'email' => $recipient->email, 'school_name' => 'Escola Sul'])
        ->call('sendInvite')->assertHasErrors('invite.email')
        ->assertSee('Escolha uma conta ativa de responsável.');

    $this->assertDatabaseCount('partner_registrations', 0);
})->with(['inactive account' => ['inactive', false], 'super administrator' => ['active', true]]);

test('an existing school manager must be invited to an identified school', function (): void {
    officialPartnerProducer();
    $recipient = User::factory()->hasAttached(School::factory()->create())->create();
    $this->mock(SchoolIntegrationConnections::class)->shouldNotReceive('sendEmail');

    Livewire::test(PartnerSettings::class)
        ->set('invite', ['name' => $recipient->name, 'email' => $recipient->email, 'school_name' => 'Escola Sul'])
        ->call('sendInvite')->assertHasErrors('invite.email')
        ->assertSee('Essa conta já tem uma escola. Selecione a escola de destino antes de convidar.');

    $this->assertDatabaseCount('partner_registrations', 0);
});

test('switching to administrator-only creation stops resends of invitations to create a new school', function (): void {
    officialPartnerProducer();
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendEmail')->once();
    $settings = Livewire::test(PartnerSettings::class)
        ->set('invite', ['name' => 'Lia', 'email' => 'lia@example.test', 'school_name' => 'Escola Sul'])
        ->call('sendInvite')->assertHasNoErrors();
    $invitation = DB::table('partner_registrations')->sole();

    $settings->set('options.mode', 'admin')->call('configure')->assertHasNoErrors()
        ->call('resend', $invitation->id)->assertHasErrors('invite.school_name')
        ->assertSee('Selecione uma escola já cadastrada para enviar o convite.');

    $this->assertDatabaseHas('partner_registrations', ['id' => $invitation->id, 'token_hash' => $invitation->token_hash]);
});

test('missing welcome credits show a settings error even before selecting a school', function (): void {
    officialPartnerProducer();

    Livewire::test(PartnerSettings::class)->set('options.welcome', 'manual')->call('configure')
        ->assertHasErrors('options.quantity')->assertSee('Informe quantos créditos cada escola receberá nas boas-vindas.');

    $this->assertDatabaseCount('school_credit_lots', 0);
});

test('replaying a grant leaves the wallet intact and an excessive removal is refused in full', function (): void {
    officialPartnerProducer();
    $school = School::factory()->create();
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($school);
    $command = (string) Str::uuid();
    $wallet->adjust($school->id, 3, null, $command, 'Cortesia', 0);

    $wallet->adjust($school->id, 3, null, $command, 'Cortesia', 0);
    Livewire::test(PartnerSettings::class)->call('choose', $school->id)
        ->set('quantity', -4)->set('reason', 'Correção')->call('adjust')->assertHasErrors('quantity')
        ->assertSee('Confira o saldo disponível e a quantidade de créditos a remover.');

    expect($wallet->balance($school->id))->toBe(3);
    $this->assertDatabaseCount('school_credit_lots', 1);
    $this->assertDatabaseCount('school_credit_entries', 1);
});

test('credit changes require a fresh balance before confirmation', function (int $quantity): void {
    officialPartnerProducer();
    $school = School::factory()->create();
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($school);
    $settings = Livewire::test(PartnerSettings::class)->call('choose', $school->id);
    $wallet->adjust($school->id, 5, null, (string) Str::uuid(), 'Cortesia');

    $settings->set('quantity', $quantity)->set('reason', 'Teste')->call('adjust')
        ->assertHasErrors('balance')->assertSee('O saldo mudou. Selecione a escola novamente e confira o saldo antes de confirmar.')
        ->assertSee('Atualizar saldo');

    expect($wallet->balance($school->id))->toBe(5);
    $this->assertDatabaseCount('school_credit_entries', 1);
    $settings->call('choose', $school->id)->set('quantity', $quantity)->set('reason', 'Teste')->call('adjust')
        ->assertHasNoErrors()->assertSet('balance', 5 + $quantity);
    expect($wallet->reconcile($school->id))->toBeTrue();
})->with(['grant' => 2, 'removal' => -2]);

test('a stale reversal cannot invalidate credits until the administrator reviews the new balance', function (): void {
    officialPartnerProducer();
    $school = School::factory()->create();
    $wallet = app(SchoolWallet::class);
    $wallet->enroll($school);
    $wallet->adjust($school->id, 5, null, (string) Str::uuid(), 'Cortesia');
    $lot = DB::table('school_credit_lots')->sole();
    $settings = Livewire::test(PartnerSettings::class)->call('choose', $school->id);
    $wallet->adjust($school->id, 3, null, (string) Str::uuid(), 'Bônus');

    $settings->set('reason', 'Estorno')->call('reverse', $lot->id)->assertHasErrors('balance');

    expect($wallet->balance($school->id))->toBe(8);
    $this->assertDatabaseHas('school_credit_lots', ['id' => $lot->id, 'reversed_at' => null]);
    $settings->call('choose', $school->id)->set('reason', 'Estorno')->call('reverse', $lot->id)
        ->assertHasNoErrors()->assertSet('balance', 3);
    expect($wallet->reconcile($school->id))->toBeTrue();
});

test('a school invitation cannot add an administrator who already manages a different school', function (): void {
    officialPartnerProducer();
    $school = School::factory()->create(['partner_since' => now()]);
    $recipient = User::factory()->hasAttached(School::factory()->create())->create();
    $this->mock(SchoolIntegrationConnections::class)->shouldNotReceive('sendEmail');

    Livewire::test(PartnerSettings::class)->call('choose', $school->id)
        ->set('invite', ['name' => $recipient->name, 'email' => $recipient->email])->call('sendInvite')
        ->assertHasErrors('invite.email')->assertSee('Este administrador já está vinculado a outra escola.');

    $this->assertDatabaseCount('partner_registrations', 0);
});

test('an invitation stops working if the recipient joins another school before accepting', function (): void {
    officialPartnerProducer();
    $school = School::factory()->create(['partner_since' => now()]);
    $recipient = User::factory()->create();
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendEmail')->once()
        ->withArgs(function (School $sender, string $email, string $subject, string $body) use (&$token): bool {
            preg_match('~/confirmar/([a-zA-Z0-9]+)~', $body, $matches);
            $token = $matches[1];

            return true;
        });
    Livewire::test(PartnerSettings::class)->call('choose', $school->id)->set('invite', [
        'name' => $recipient->name, 'email' => $recipient->email,
    ])->call('sendInvite')->assertHasNoErrors();
    $other = School::factory()->create();
    $recipient->schools()->attach($other);

    $this->actingAs($recipient)->post(route('partner.activate', $token))->assertConflict();

    expect($recipient->schools()->sole()->is($other))->toBeTrue();
    $this->assertDatabaseHas('partner_registrations', ['school_id' => $school->id, 'used_at' => null]);
});

test('ambiguous historic memberships do not authorize school management until corrected', function (): void {
    officialPartnerProducer();
    $schools = School::factory()->count(2)->create();
    $admin = User::factory()->hasAttached($schools)->create();

    expect($admin->canManageSchool($schools[0]->id))->toBeFalse();
    expect($admin->canManageSchool($schools[1]->id))->toBeFalse();
    expect(auth()->user()->canManageSchool($schools[1]->id))->toBeTrue();
    $this->actingAs($admin)->get(PartnerSettings::getUrl())->assertForbidden();
});
