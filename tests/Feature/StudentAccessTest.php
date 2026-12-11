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

test('the initial password remains valid after the first successful login', function (): void {
    $school = School::factory()->create();
    $lead = studentAccount($school, ['must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()]);
    $login = ['identifier' => $lead->email, 'password' => 'OriginalSenha123'];

    $this->post(route('student.login', $school->slug), $login)->assertRedirect(route('student.courses', $school->slug));
    $this->get(route('student.courses', $school->slug))->assertOk()->assertSee('Alterar senha');
    expect($lead->refresh()->must_change_password)->toBeFalse()
        ->and($lead->temporary_password_expires_at)->toBeNull()
        ->and(Hash::check('OriginalSenha123', $lead->password))->toBeTrue();

    $this->post(route('student.logout', $school->slug));
    $this->travel(2)->days();
    $this->post(route('student.login', $school->slug), $login)->assertRedirect(route('student.courses', $school->slug));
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
