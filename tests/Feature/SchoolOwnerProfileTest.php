<?php

use App\Filament\Pages\Auth\EditProfile;
use App\Models\School;
use App\Models\User;
use App\Services\ProfileVerification;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false]);
    setAdminPanel();
    $this->official = School::factory()->create([
        'smtp_enabled' => true, 'smtp_verified_at' => now(), 'chait_enabled' => true, 'chait_verified_at' => now(),
        'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('a', 64),
    ]);
    app(SchoolCapabilities::class)->registerOfficial($this->official, true);
    $this->partner = School::factory()->create(['partner_since' => now()]);
    $this->owner = User::factory()->hasAttached($this->partner)->create([
        'email' => 'current@example.test', 'whatsapp' => '5511999991234', 'whatsapp_verified_at' => now(),
    ]);
    $this->actingAs($this->owner)->withSession(['school_context_id' => $this->partner->id]);
    $this->outbox = new ArrayObject;
    $this->mock(SchoolIntegrationConnections::class, function ($mock): void {
        $mock->shouldReceive('sendEmail')->andReturnUsing(function (School $sender, string $recipient, string $subject, string $text, string $html): void {
            preg_match('/Seu código: (\d{6})/', $text, $matches);
            $this->outbox[$recipient] = [$matches[1], $sender->id, $html];
        });
        $mock->shouldReceive('sendChait')->andReturnUsing(function (School $sender, array $payload): array {
            $this->outbox[$payload['whatsapp']] = [$payload['code'], $sender->id, $payload['event']];

            return ['status' => 'accepted'];
        });
    });
});

test('owners can confirm their existing unverified contacts without replacing them', function (): void {
    $this->owner->forceFill(['email_verified_at' => null, 'whatsapp_verified_at' => null])->save();

    $page = Livewire::test(EditProfile::class)->set('data.currentPassword', 'password')
        ->call('save')->assertHasNoErrors();
    $page->set('data.currentEmailCode', $this->outbox[$this->owner->email][0])
        ->set('data.currentWhatsappCode', $this->outbox[$this->owner->whatsapp][0])
        ->call('save')->assertHasNoErrors();

    expect($this->owner->refresh()->email_verified_at)->not->toBeNull()
        ->and($this->owner->whatsapp_verified_at)->not->toBeNull();
});

test('owners can open their profile before importing and confirm only the new email', function (): void {
    $this->get(route('filament.admin.auth.profile'))->assertOk()->assertSee('WhatsApp pessoal');
    $page = Livewire::test(EditProfile::class)
        ->set('data.email', 'new@example.test')->set('data.currentPassword', 'password')
        ->call('save')->assertHasNoErrors()->assertSee('Confirmar e salvar')
        ->assertSet('data.currentPassword', null);
    expect($this->owner->fresh()->email)->toBe('current@example.test')
        ->and($this->outbox)->toHaveCount(1);
    [$code, $id, $html] = $this->outbox['new@example.test'];
    expect($id)->toBe($this->official->id)->and($html)->toContain($code);
    $page->set('data.emailCode', $code === '000000' ? '111111' : '000000')->call('save')->assertHasErrors('data.emailCode');
    expect($this->owner->fresh()->email)->toBe('current@example.test');
    $page->set('data.email', 'tampered@example.test')->set('data.is_superadmin', true)
        ->set('data.emailCode', $code)->call('save')->assertHasNoErrors()->assertSet('destinations', []);
    expect($this->owner->refresh()->email)->toBe('new@example.test')
        ->and($this->owner->email_verified_at)->not->toBeNull()->and($this->owner->is_superadmin)->toBeFalse();
});

test('only the new personal WhatsApp receives its code and a wrong password never sends it', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.whatsapp', '(21) 99999-1234')
        ->set('data.currentPassword', 'wrong')->call('save')->assertHasErrors('data.currentPassword');
    expect($this->outbox)->toHaveCount(0);
    $page->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors();
    expect($this->outbox)->toHaveCount(1)->and($this->owner->fresh()->whatsapp)->toBe('5511999991234');
    [$code, $id, $event] = $this->outbox['5521999991234'];
    expect($id)->toBe($this->official->id)->and($event)->toBe('school.profile_code');
    $page->set('data.whatsappCode', $code)->call('save')->assertHasNoErrors();
    expect($this->owner->refresh()->whatsapp)->toBe('5521999991234')
        ->and($this->owner->whatsapp_verified_at)->not->toBeNull()
        ->and($this->partner->refresh()->integrations_access)->toBeFalse();
});

test('password changes require both current channels and cannot be confirmed with swapped codes', function (): void {
    config(['cache.default' => 'database']);
    $page = Livewire::test(EditProfile::class)->set('data.password', 'NewPassword123')->set('data.passwordConfirmation', 'NewPassword123')
        ->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors()
        ->assertSet('data.password', null)->assertSet('data.passwordConfirmation', null);
    $email = $this->outbox[$this->owner->email][0];
    $phone = $this->outbox[$this->owner->whatsapp][0];
    expect($email)->not->toBe($phone)->and($this->outbox)->toHaveCount(2);
    $page->set('data.currentEmailCode', $phone)->set('data.currentWhatsappCode', $email)->call('save')
        ->assertHasErrors(['data.currentEmailCode', 'data.currentWhatsappCode']);
    expect(Hash::check('password', $this->owner->fresh()->password))->toBeTrue();
    $page->set('data.currentEmailCode', $email)->set('data.currentWhatsappCode', $phone)->call('save')->assertHasNoErrors();
    expect(Hash::check('NewPassword123', $this->owner->fresh()->password))->toBeTrue();
});

test('owners can confirm an email change without a phone or WhatsApp integration', function (): void {
    $this->owner->forceFill(['whatsapp' => null, 'whatsapp_verified_at' => null])->save();
    $this->official->forceFill(['chait_enabled' => false])->save();
    Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.whatsapp', '')
        ->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors()
        ->set('data.emailCode', $this->outbox['new@example.test'][0])->call('save')->assertHasNoErrors();
    expect($this->owner->fresh()->email)->toBe('new@example.test')->and($this->outbox)->toHaveCount(1);
});

test('owners without a phone confirm a first number before changing passwords', function (): void {
    $this->owner->forceFill(['whatsapp' => null, 'whatsapp_verified_at' => null])->save();
    $page = Livewire::test(EditProfile::class)->set('data.password', 'NewPassword123')->set('data.passwordConfirmation', 'NewPassword123')
        ->set('data.currentPassword', 'password')->call('save')->assertHasErrors('data.password');
    expect($this->outbox)->toHaveCount(0);
    $page->set('data.password', null)->set('data.passwordConfirmation', null)
        ->set('data.whatsapp', '11999991234')->call('save')->assertHasNoErrors()
        ->set('data.whatsappCode', $this->outbox['5511999991234'][0])->call('save')->assertHasNoErrors();
    expect($this->owner->fresh()->whatsapp)->toBe('5511999991234');
});

test('a resend replaces the previous code and confirming consumes the challenge', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.currentPassword', 'password')
        ->call('save')->assertHasNoErrors();
    $original = $this->outbox['new@example.test'][0];
    $page->callAction(TestAction::make('resendCodes')->schemaComponent('form-actions', 'content'))->assertNotified('Código reenviado');
    $latest = $this->outbox['new@example.test'][0];
    expect($latest)->not->toBe($original);
    $page->set('data.emailCode', $original)->call('save')->assertHasErrors('data.emailCode');
    $verification = app(ProfileVerification::class, ['formId' => $page->instance()->getId()]);
    $page->set('data.emailCode', $latest)->call('save')->assertHasNoErrors();
    expect(fn () => $verification->confirm($this->owner, ['email' => $latest]))->toThrow(ValidationException::class);
});

test('expired or cancelled codes leave the original profile untouched', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.currentPassword', 'password')
        ->call('save')->assertHasNoErrors();
    $this->travel(11)->minutes();
    $page->set('data.emailCode', $this->outbox['new@example.test'][0])->call('save')
        ->assertNotified('Esta solicitação expirou. Volte ao perfil e solicite novos códigos.')
        ->callAction(TestAction::make('editAgain')->schemaComponent('form-actions', 'content'))->assertSet('destinations', [])->assertSet('data.email', 'current@example.test');
    expect($this->owner->fresh()->email)->toBe('current@example.test');
});

test('five incorrect codes invalidate the whole request', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.currentPassword', 'password')
        ->call('save')->assertHasNoErrors();
    $real = $this->outbox['new@example.test'][0];
    $page->set('data.emailCode', $real === '000000' ? '111111' : '000000');
    for ($i = 0; $i < 4; $i++) {
        $page->call('save')->assertHasErrors('data.emailCode');
    }
    $page->call('save')->assertNotified('Limite de tentativas atingido. Volte ao perfil e comece de novo.')
        ->set('data.emailCode', $real)->call('save')->assertNotified('Esta solicitação expirou. Volte ao perfil e solicite novos códigos.');
    expect($this->owner->fresh()->email)->toBe('current@example.test');
});

test('each contact and the password are verified independently and saved together', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.whatsapp', '21999991234')
        ->set('data.password', 'NewPassword123')->set('data.passwordConfirmation', 'NewPassword123')
        ->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors();
    expect($this->outbox)->toHaveCount(4);
    $page->set('data.emailCode', $this->outbox['new@example.test'][0])->set('data.whatsappCode', $this->outbox['5521999991234'][0])
        ->set('data.currentWhatsappCode', $this->outbox['5511999991234'][0])->call('save')->assertHasErrors('data.currentEmailCode');
    expect($this->owner->fresh()->email)->toBe('current@example.test');
    $page->set('data.currentEmailCode', $this->outbox['current@example.test'][0])->call('save')->assertHasNoErrors();
    expect($this->owner->refresh()->email)->toBe('new@example.test')->and($this->owner->whatsapp)->toBe('5521999991234')
        ->and(Hash::check('NewPassword123', $this->owner->password))->toBeTrue();
});

test('each contact depends only on its respective official integration', function (): void {
    $this->official->forceFill(['smtp_enabled' => false])->save();
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')->set('data.currentPassword', 'password')
        ->call('save')->assertNotified('O envio de códigos está indisponível. Tente novamente mais tarde ou fale com o suporte.')
        ->assertSet('destinations', []);
    expect($this->outbox)->toHaveCount(0);
    $page->set('data.email', $this->owner->email)->set('data.whatsapp', '21999991234')->call('save')->assertHasNoErrors()
        ->assertSet('destinations.whatsapp', '5521999991234');
});

test('super administrators retain their built-in profile form', function (): void {
    $root = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($root);
    Livewire::test(EditProfile::class)->assertDontSee('WhatsApp pessoal')->set('data.name', 'Super Admin')
        ->call('save')->assertHasNoErrors();
    expect($root->fresh()->name)->toBe('Super Admin')->and($this->outbox)->toHaveCount(0);
});

test('an email claimed after the request cannot be saved over another account', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'claimed@example.test')
        ->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors();
    User::factory()->create(['email' => 'claimed@example.test']);
    $page->set('data.emailCode', $this->outbox['claimed@example.test'][0])->call('save')
        ->assertNotified('Este e-mail já está em uso. Volte ao perfil e escolha outro.');
    expect($this->owner->fresh()->email)->toBe('current@example.test');
});

test('a profile change invalidates an outstanding request from another tab', function (): void {
    $page = Livewire::test(EditProfile::class)->set('data.email', 'new@example.test')
        ->set('data.currentPassword', 'password')->call('save')->assertHasNoErrors();
    $this->owner->fresh()->update(['name' => 'Nome atualizado']);
    $page->set('data.emailCode', $this->outbox['new@example.test'][0])->call('save')
        ->assertNotified('Seu perfil mudou. Recarregue a página e comece de novo.');
    expect($this->owner->refresh()->email)->toBe('current@example.test')->and($this->owner->name)->toBe('Nome atualizado');
});
