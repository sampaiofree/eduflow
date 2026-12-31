<?php

use App\Jobs\SendStudentRecoveryCode;
use App\Models\Lead;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function studentAccount(School $school, array $credentials = []): Lead
{
    $lead = (new Lead)->forceFill($credentials + [
        'school_id' => $school->id,
        'name' => 'Maria Silva',
        'email' => 'maria@example.test',
        'whatsapp_normalized' => '5527999999999',
        'password' => Hash::make('OriginalSenha123'),
        'commercial_contact_allowed' => false,
        'consent_recorded_at' => now(),
        'notice_version' => 'v1',
        'last_seen_at' => now(),
    ]);
    $lead->save();

    return $lead;
}

test('students can sign in with normalized identifiers while preserving the administration session', function (string $identifier): void {
    $school = School::factory()->create();
    $other = School::factory()->create();
    $lead = studentAccount($school);
    studentAccount($other, ['password' => Hash::make('OutraSenha123')]);
    $admin = User::factory()->create();
    $this->actingAs($admin);

    $this->post(route('student.login', $other->slug), ['identifier' => $identifier, 'password' => 'OriginalSenha123'])
        ->assertSessionHasErrors('identifier');
    $this->post(route('student.login', $school->slug), ['identifier' => $identifier, 'password' => 'OriginalSenha123'])
        ->assertRedirect(route('student.courses', $school->slug));
    $this->assertAuthenticatedAs($lead, 'student');
    $this->get(route('student.courses', $other->slug))->assertRedirect(route('student.login', $other->slug));
    $this->get(route('student.courses', $school->slug))->assertOk()->assertSee('Meus Cursos')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->post(route('student.logout', $school->slug))->assertRedirect(route('student.login', $school->slug));
    $this->assertGuest('student');
    $this->assertAuthenticatedAs($admin, 'web');
})->with([' MARIA@example.test ', '(27) 99999-9999']);

test('temporary access requires a personal password before entering the student area', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school, ['password' => Hash::make('012345'), 'must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()]);
    $login = ['identifier' => $lead->email, 'password' => '012345'];
    $expiry = $lead->temporary_password_expires_at;
    $change = route('student.change', $school->slug);

    $this->post(route('student.login', $school->slug), $login)->assertRedirect($change);
    $this->get(route('student.courses', $school->slug))->assertRedirect($change);
    $this->get($change)->assertOk()->assertSee('Crie sua senha pessoal')->assertDontSee('name="current_password"', false);
    expect($lead->refresh()->must_change_password)->toBeTrue()
        ->and($lead->temporary_password_expires_at->equalTo($expiry))->toBeTrue();
    $previousVersion = session('student_password_version');
    $this->post($change, ['password' => '012345', 'password_confirmation' => '012345'])->assertSessionHasErrors('password');
    $this->post($change, ['password' => '654321', 'password_confirmation' => '654321'])->assertRedirect(route('student.courses', $school->slug));
    expect($lead->refresh()->must_change_password)->toBeFalse()
        ->and($lead->temporary_password_expires_at)->toBeNull()
        ->and(Hash::check('654321', $lead->password))->toBeTrue()
        ->and(Hash::check('012345', $lead->password))->toBeFalse();
    $this->get(route('student.courses', $school->slug))->assertOk();
    $this->withSession(['student_password_version' => $previousVersion])
        ->get(route('student.courses', $school->slug))->assertRedirect(route('student.login', $school->slug));

    $this->post(route('student.login', $school->slug), $login)->assertSessionHasErrors('identifier');
    $this->post(route('student.login', $school->slug), array_replace($login, ['password' => '654321']))->assertRedirect(route('student.courses', $school->slug));
    $this->assertAuthenticatedAs($lead, 'student');
});

test('an authenticated student can change their password by confirming the current password', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school);
    $change = route('student.change', $school->slug);
    $this->get($change)->assertRedirect(route('student.login', $school->slug));
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'OriginalSenha123']);
    $this->get($change)->assertOk()->assertSee('Senha atual');
    $newPassword = ['password' => 'NovaSenha1234', 'password_confirmation' => 'NovaSenha1234'];
    $this->post($change, ['current_password' => 'SenhaIncorreta123'] + $newPassword)->assertSessionHasErrors('current_password');

    $previousVersion = session('student_password_version');
    $this->post($change, ['current_password' => 'OriginalSenha123'] + $newPassword)->assertRedirect(route('student.courses', $school->slug));
    expect(Hash::check('NovaSenha1234', $lead->refresh()->password))->toBeTrue();
    $this->withSession(['student_password_version' => $previousVersion])
        ->get(route('student.courses', $school->slug))->assertRedirect(route('student.login', $school->slug));
});

test('expired temporary credentials and capture-only leads cannot sign in', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school, ['must_change_password' => true, 'temporary_password_expires_at' => now()->subSecond()]);
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'OriginalSenha123'])
        ->assertSessionHasErrors('identifier');
    $lead->forceFill(['password' => null])->save();
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'OriginalSenha123'])
        ->assertSessionHasErrors('identifier');
    $this->assertGuest('student');
});

test('recovery sends the same code through both channels and consumes it after reset', function (): void {
    Queue::fake();
    $school = School::factory()->create();
    $school->forceFill(['smtp_enabled' => true, 'chait_enabled' => true])->save();
    $lead = studentAccount($school);
    $recover = route('student.recover', $school->slug);
    $reset = route('student.reset', $school->slug);
    $this->post($recover, ['identifier' => 'desconhecido@example.test'])->assertRedirect($reset)->assertSessionHas('status');
    Queue::assertNothingPushed();
    $this->post($recover, ['identifier' => $lead->email])->assertRedirect($reset)->assertSessionHas('status');
    $this->post($recover, ['identifier' => '(27) 99999-9999'])->assertRedirect($reset);
    Queue::assertPushed(SendStudentRecoveryCode::class, 2);

    $code = null;
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $recipientSchool, string $recipient, string $subject, string $body) use ($school, $lead, &$code): bool {
        preg_match('/\b[0-9]{6}\b/', $body, $match);
        $code = $match[0];

        return $recipientSchool->is($school) && $recipient === $lead->email;
    });
    $connections->shouldReceive('sendChait')->once()->withArgs(fn (School $recipientSchool, array $payload): bool => $recipientSchool->is($school)
        && $payload['event'] === 'student.password_reset' && $payload['whatsapp'] === $lead->whatsapp_normalized)
        ->andReturnUsing(function (School $recipientSchool, array $payload) use (&$code): void {
            expect($payload['code'])->toBe($code);
        });
    foreach (Queue::pushed(SendStudentRecoveryCode::class) as $job) {
        $job->handle($connections);
    }
    expect($lead->refresh()->password_reset_challenge['digest'])->not->toBe($code)
        ->and($lead->toArray())->not->toHaveKeys(['password', 'password_reset_challenge']);
    $input = ['identifier' => $lead->email, 'code' => $code, 'password' => 'NovaSenha1234', 'password_confirmation' => 'NovaSenha1234'];
    $this->post($reset, $input)->assertRedirect(route('student.login', $school->slug));
    $this->post($reset, $input)->assertSessionHasErrors('code');
    expect($lead->refresh()->password_reset_challenge)->toBeNull()
        ->and(Hash::check('NovaSenha1234', $lead->password))->toBeTrue();
});

test('wrong codes exhaust the challenge and recovery codes expire', function (): void {
    Queue::fake();
    $school = School::factory()->create();
    $lead = studentAccount($school);
    $code = '012345';
    $id = 'test-request';
    $challenge = [
        'id' => $id, 'digest' => hash_hmac('sha256', "student-recovery:{$school->id}:{$lead->id}:{$id}:{$code}", config('app.key')),
        'issued' => now()->timestamp, 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
    ];
    $lead->forceFill(['password_reset_challenge' => $challenge])->save();
    $route = route('student.reset', $school->slug);
    $input = ['identifier' => $lead->email, 'password' => 'NovaSenha1234', 'password_confirmation' => 'NovaSenha1234'];
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post($route, $input + ['code' => '999999'])->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
    }
    expect($lead->refresh()->password_reset_challenge['attempts'])->toBe(5);
    $this->post($route, $input + ['code' => $code])->assertSessionHasErrors('code');
    $lead->forceFill(['password_reset_challenge' => $challenge])->save();
    $this->travel(11)->minutes();
    $this->post($route, $input + ['code' => $code])->assertSessionHasErrors('code');
    expect(Hash::check('OriginalSenha123', $lead->fresh()->password))->toBeTrue();
});

test('a failed email delivery leaves WhatsApp available and a new request supersedes pending jobs', function (): void {
    Queue::fake();
    $school = School::factory()->create();
    $school->forceFill(['smtp_enabled' => true, 'chait_enabled' => true])->save();
    $lead = studentAccount($school);
    $url = route('student.recover', $school->slug);
    $this->post($url, ['identifier' => $lead->email]);
    $original = Queue::pushed(SendStudentRecoveryCode::class);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andThrow(new RuntimeException);
    $connections->shouldReceive('sendChait')->once();

    foreach ($original as $job) {
        $job->handle($connections);
    }
    $this->travel(61)->seconds();
    $this->post($url, ['identifier' => $lead->email]);
    Queue::assertPushed(SendStudentRecoveryCode::class, 4);
    expect($lead->fresh()->password_reset_challenge['id'])->not->toBe($original->first()->challengeId);
    foreach ($original as $job) {
        $job->handle($connections);
    }
});

test('a recovery job never sends a code that differs from the active challenge digest', function (): void {
    $school = School::factory()->create();
    $school->forceFill(['chait_enabled' => true])->save();
    $lead = Lead::create(['school_id' => $school->id, 'name' => 'Aluno', 'whatsapp_normalized' => '5527999999999', 'commercial_contact_allowed' => false]);
    $lead->forceFill(['password_reset_challenge' => [
        'id' => 'challenge-active', 'digest' => hash_hmac('sha256', "student-recovery:{$school->id}:{$lead->id}:challenge-active:123456", config('app.key')),
        'issued' => now()->timestamp, 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
    ]])->save();
    Http::preventStrayRequests()->fake();

    (new SendStudentRecoveryCode($school->id, $lead->id, 'challenge-active', 'chait', '654321'))->handle(app(SchoolIntegrationConnections::class));

    Http::assertNothingSent();
});

test('temporary access expires even after a successful login', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school, ['must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()]);
    $login = route('student.login', $school->slug);
    $this->post($login, ['identifier' => $lead->email, 'password' => 'OriginalSenha123']);
    $this->travel(24)->hours();
    $this->get(route('student.courses', $school->slug))->assertRedirect($login);
    $this->post(route('student.change', $school->slug), ['password' => '123456', 'password_confirmation' => '123456'])->assertRedirect($login);
    expect($lead->refresh()->must_change_password)->toBeTrue();
    $this->assertGuest('student');
});

test('personal passwords require six freely chosen characters and confirmation', function (string $password, string $confirmation, bool $valid): void {
    $school = School::factory()->create();
    $lead = studentAccount($school);
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'OriginalSenha123']);
    $response = $this->post(route('student.change', $school->slug), [
        'current_password' => 'OriginalSenha123', 'password' => $password, 'password_confirmation' => $confirmation,
    ]);
    if ($valid) {
        $response->assertSessionHasNoErrors()->assertRedirect(route('student.courses', $school->slug));
        expect(Hash::check($password, $lead->refresh()->password))->toBeTrue();
    } else {
        $response->assertSessionHasErrors('password');
        expect(Hash::check('OriginalSenha123', $lead->refresh()->password))->toBeTrue();
    }
})->with([
    'letters' => ['abcdef', 'abcdef', true],
    'digits' => ['123456', '123456', true],
    'short' => ['12345', '12345', false],
    'confirmation' => ['abcdef', 'abcdeg', false],
    'byte limit' => [str_repeat('á', 37), str_repeat('á', 37), false],
]);

test('failed login limits follow the account across IPs and identifiers and expire automatically', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school);
    $login = route('student.login', $school->slug);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($attempt + 1)])
            ->post($login, ['identifier' => $attempt % 2 === 0 ? $lead->email : '(27) 99999-9999', 'password' => 'incorrect'])
            ->assertSessionHasErrors('identifier');
    }
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
        ->post($login, ['identifier' => $lead->email, 'password' => 'OriginalSenha123'])
        ->assertSessionHasErrors(['identifier' => 'Aguarde 15 minutos antes de tentar novamente.']);
    $this->assertGuest('student');
    $this->travel(901)->seconds();
    $this->post($login, ['identifier' => $lead->email, 'password' => 'OriginalSenha123'])->assertRedirect(route('student.courses', $school->slug));
});

test('an expired temporary password can be replaced through recovery with a freely chosen personal password', function (): void {
    Queue::fake();
    $school = School::factory()->create();
    $lead = studentAccount($school, ['must_change_password' => true, 'temporary_password_expires_at' => now()->subDay()]);
    $this->post(route('student.recover', $school->slug), ['identifier' => $lead->email]);
    $code = null;
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $school->forceFill(['smtp_enabled' => true])->save();
    $connections->shouldReceive('sendEmail')->once()->andReturnUsing(function (School $school, string $email, string $subject, string $body) use (&$code): void {
        preg_match('/\b[0-9]{6}\b/', $body, $matches);
        $code = $matches[0];
    });
    Queue::pushed(SendStudentRecoveryCode::class)->first()->handle($connections);
    $reset = route('student.reset', $school->slug);
    $this->post($reset, ['identifier' => $lead->email, 'code' => $code, 'password' => 'OriginalSenha123', 'password_confirmation' => 'OriginalSenha123'])
        ->assertSessionHasErrors('password');
    $this->post($reset, ['identifier' => $lead->email, 'code' => $code, 'password' => '123456', 'password_confirmation' => '123456'])
        ->assertRedirect(route('student.login', $school->slug));
    expect(Hash::check('123456', $lead->refresh()->password))->toBeTrue()
        ->and($lead->must_change_password)->toBeFalse()
        ->and($lead->temporary_password_expires_at)->toBeNull()
        ->and($lead->password_reset_challenge)->toBeNull();
});

test('temporary sessions cannot bypass password creation through protected URLs', function (string $routeName, string $method): void {
    $school = School::factory()->create();
    $lead = studentAccount($school, ['must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()]);
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'OriginalSenha123']);
    $url = route($routeName, ['studentSchool' => $school->slug, 'course' => 'curso', 'tab' => 'aulas', 'content' => 1, 'page' => 1,
        'issuedCertificate' => 1, 'side' => 'front']);
    $this->{$method}($url)->assertRedirect(route('student.change', $school->slug));
})->with([
    ['student.study.course', 'get'],
    ['student.study.page', 'get'],
    ['student.study.certificates.conference', 'get'],
    ['student.study.certificates.preview', 'get'],
    ['student.study.certificates.issue', 'post'],
    ['student.certificates.show', 'get'],
    ['student.certificates.download', 'get'],
]);
