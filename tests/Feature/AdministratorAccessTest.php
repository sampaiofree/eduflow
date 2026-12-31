<?php

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\Login;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

test('an active superadministrator without a school can sign in with an existing password', function (): void {
    setAdminPanel();
    $user = User::factory()->create(['is_superadmin' => true]);

    Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

test('the panel refuses invalid credentials and inactive superadministrators', function (string $status, string $password): void {
    setAdminPanel();
    $user = User::factory()->create(['is_superadmin' => true, 'status' => $status]);

    Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => $password])
        ->call('authenticate')->assertHasFormErrors(['email']);

    $this->assertGuest();
})->with(['wrong password' => ['active', 'wrong'], 'inactive' => ['inactive', 'password']]);

test('a superadministrator can recover access through the panel with an eight character password', function (): void {
    setAdminPanel();
    $user = User::factory()->create(['is_superadmin' => true]);
    Notification::fake();

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])
        ->call('request')->assertHasNoFormErrors();
    Notification::assertSentTo($user, ResetPasswordNotification::class);
    $token = Notification::sent($user, ResetPasswordNotification::class)->sole()->token;

    Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->fillForm(['password' => 'Senha123', 'passwordConfirmation' => 'Senha123'])
        ->call('resetPassword')->assertHasNoFormErrors();

    expect(Hash::check('Senha123', $user->fresh()->password))->toBeTrue();
    expect(Password::tokenExists($user, $token))->toBeFalse();
});

test('the console can restore access to an active superadministrator without replacing the account', function (): void {
    setAdminPanel();
    $user = User::factory()->create(['is_superadmin' => true]);
    $token = Password::createToken($user);

    $this->artisan('eduflow:admin', ['email' => $user->email, '--reset-password' => true])
        ->expectsQuestion('Senha (mínimo de 8 caracteres, letras e números)', 'Senha123')
        ->expectsQuestion('Confirme a nova senha', 'Senha123')
        ->assertSuccessful();

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseHas('users', $user->only(['id', 'name', 'email', 'status', 'is_superadmin']));
    expect($user->fresh()->remember_token)->not->toBe($user->remember_token);
    expect(Password::tokenExists($user, $token))->toBeFalse();
    Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'Senha123'])
        ->call('authenticate')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});

test('console recovery never creates a missing account', function (): void {
    $this->artisan('eduflow:admin', ['email' => 'absent@example.test', '--reset-password' => true])
        ->expectsOutput('E-mail não encontrado. Confira a base de dados e o endereço informado.')->assertFailed();

    $this->assertDatabaseCount('users', 0);
});

test('console recovery refuses accounts without active superadministrator access', function (bool $superadmin, string $status): void {
    $user = User::factory()->create(['is_superadmin' => $superadmin, 'status' => $status]);

    $this->artisan('eduflow:admin', ['email' => $user->email, '--reset-password' => true])
        ->expectsOutput('A conta existe, mas não é de um superadministrador ativo.')->assertFailed();

    $this->assertDatabaseHas('users', $user->only(['id', 'password', 'status', 'is_superadmin']));
})->with(['school administrator' => [false, 'active'], 'inactive superadministrator' => [true, 'inactive']]);

test('the admin command refuses to overwrite an existing account without the reset option', function (): void {
    $user = User::factory()->create(['is_superadmin' => true]);

    $this->artisan('eduflow:admin', ['email' => $user->email])->assertFailed();

    $this->assertDatabaseHas('users', $user->only(['id', 'password']));
});

test('console recovery preserves the old password when validation fails', function (string $password, string $confirmation, string $error): void {
    $user = User::factory()->create(['is_superadmin' => true]);

    $this->artisan('eduflow:admin', ['email' => $user->email, '--reset-password' => true])
        ->expectsQuestion('Senha (mínimo de 8 caracteres, letras e números)', $password)
        ->expectsQuestion('Confirme a nova senha', $confirmation)
        ->expectsOutput($error)
        ->assertFailed();

    $this->assertDatabaseHas('users', $user->only(['id', 'password', 'remember_token']));
})->with([
    'seven characters' => ['Senha12', 'Senha12', 'O campo senha deve ter no mínimo 8 caracteres.'],
    'missing letters' => ['12345678', '12345678', 'A senha deve conter letras.'],
    'missing numbers' => ['abcdefgh', 'abcdefgh', 'A senha deve conter números.'],
    'different confirmation' => ['Senha123', 'Senha124', 'A confirmação da senha não confere.'],
]);
