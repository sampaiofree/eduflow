<?php

use App\Jobs\SendEnrollmentNotice;
use App\Jobs\SendStudentRecoveryCode;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\School;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolTransactionalEmail;
use Illuminate\Support\Facades\Hash;

function transactionalEnrollment(?string $password = null): Enrollment
{
    $enrollment = Enrollment::factory()->create(['delivery' => ['email' => ['id' => 'notice', 'status' => 'pending']]]);
    $enrollment->course->school->forceFill(['smtp_enabled' => true])->save();
    $enrollment->lead->forceFill([
        'name' => 'Maria Silva', 'email' => 'maria@example.test',
        'password' => Hash::make($password ?? 'Personal123'),
        'must_change_password' => $password !== null,
        'temporary_password_expires_at' => $password !== null ? now()->addDay() : null,
    ])->save();

    return $enrollment->refresh();
}

test('first access sends the current temporary password in HTML and text with school branding', function (): void {
    $this->freezeTime();
    $password = 'Temp&<123';
    $enrollment = transactionalEnrollment($password);
    $school = $enrollment->course->school;
    $school->update(['name' => 'Escola <Exemplo>', 'primary_color' => '#FFFF00', 'cta_color' => '#FFFFFF', 'whatsapp' => '5527999999999']);
    $enrollment->course->update(['title' => 'Curso <script>alert(1)</script>']);
    $enrollment->plan->update(['name' => 'Plano <Especial>']);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $recipient, string $subject, string $text, string $html) use ($school, $password): bool {
        expect($sender->is($school))->toBeTrue();
        expect($recipient)->toBe('maria@example.test');
        expect($subject)->toBe('Seu curso está liberado! Veja como entrar')->not->toContain($password);
        expect($text)->toContain('Olá, Maria!', 'Senha temporária: '.$password, '24 horas', 'Plano <Especial>', 'https://wa.me/5527999999999');
        expect($html)->toContain(e($password), e($school->name), 'Curso &lt;script&gt;', 'Plano &lt;Especial&gt;', 'color:#000000', route('student.login', $school->slug))
            ->not->toContain($password, '<script>');

        return true;
    });

    (new SendEnrollmentNotice($enrollment->id, 'email', 'notice', $password))->handle($connections);

    expect($enrollment->refresh()->delivery['email']['status'])->toBe('accepted');
});

test('new course uses existing access without exposing or changing a pending password', function (): void {
    $this->freezeTime();
    $enrollment = transactionalEnrollment('Pending123');
    $originalHash = $enrollment->lead->password;
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $school, string $recipient, string $subject, string $text, string $html): bool {
        expect($subject)->toBe('Você tem um novo curso para estudar!');
        foreach ([$text, $html] as $body) {
            expect($body)->toContain('Seu novo curso está liberado!', 'VER MEUS CURSOS', route('student.courses', $school->slug))
                ->not->toContain('Pending123', 'senha temporária', 'Crie uma nova senha', 'wa.me', '<img');
        }

        return true;
    });

    (new SendEnrollmentNotice($enrollment->id, 'email', 'notice', null))->handle($connections);

    expect($enrollment->lead->refresh()->password)->toBe($originalHash);
    expect($enrollment->refresh()->delivery['email']['status'])->toBe('accepted');
});

test('enrollment does not send obsolete temporary access', function (string $condition): void {
    $this->freezeTime();
    $enrollment = transactionalEnrollment('Temporary123');
    match ($condition) {
        'expired' => $enrollment->lead->forceFill(['temporary_password_expires_at' => now()])->save(),
        'replaced' => $enrollment->lead->forceFill(['password' => Hash::make('Replacement123')])->save(),
        'inactive school' => $enrollment->course->school->update(['status' => 'inactive']),
    };
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail');

    (new SendEnrollmentNotice($enrollment->id, 'email', 'notice', 'Temporary123'))->handle($connections);

    expect($enrollment->refresh()->delivery['email']['status'])->toBe('skipped');
})->with(['expired', 'replaced', 'inactive school']);

test('recovery preserves leading zeroes and school identity with a public reset link', function (): void {
    $this->freezeTime();
    $school = School::factory()->create(['whatsapp' => '5527999999999']);
    $school->forceFill(['smtp_enabled' => true])->save();
    $lead = Lead::create(['school_id' => $school->id, 'name' => 'Maria', 'email' => 'maria@example.test', 'whatsapp_normalized' => '5527999999999', 'commercial_contact_allowed' => false]);
    $lead->forceFill(['email' => 'maria@example.test', 'password_reset_challenge' => [
        'id' => 'reset', 'issued' => now()->timestamp, 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
        'digest' => hash_hmac('sha256', "student-recovery:{$school->id}:{$lead->id}:reset:003829", config('app.key')),
    ]])->save();
    $other = School::factory()->create(['whatsapp' => '5511888888888']);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $recipient, string $subject, string $text, string $html) use ($school, $other): bool {
        expect($sender->is($school))->toBeTrue();
        expect($subject)->toBe('Seu código para criar uma nova senha — '.$school->name)->not->toContain('003829', 'EduFlow');
        foreach ([$text, $html] as $body) {
            expect($body)->toContain('003829', '10 minutos', route('student.reset', $school->slug), 'wa.me/'.$school->whatsapp)
                ->not->toContain($other->name, $other->whatsapp, 'code=', 'email=');
        }
        preg_match('/<div style="display:none[^>]*>(.*?)<\/div>/s', $html, $preview);
        expect($preview[1])->not->toContain('003829');

        return true;
    });

    (new SendStudentRecoveryCode($school->id, $lead->id, 'reset', 'email', '003829'))->handle($connections);

    $this->get(route('student.reset', $school->slug))->assertOk()->assertSee('Redefinir senha');
});

test('school logo and support links never use another school or the current request host', function (): void {
    config(['app.url' => 'https://courses.example.test']);
    $school = School::factory()->make(['name' => 'Escola Azul', 'slug' => 'azul', 'whatsapp' => '5527999999999']);
    $school->logo_path = 'schools/azul/logo.png';
    $other = School::factory()->make(['name' => 'Escola Verde', 'slug' => 'verde', 'whatsapp' => '5511888888888']);
    $other->logo_path = 'schools/verde/logo.png';
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $recipient, string $subject, string $text, string $html): bool {
        expect($html)->toContain('https://courses.example.test/azul/marca-escola', 'alt="Escola Azul"', 'https://courses.example.test/azul/redefinir-senha', 'wa.me/5527999999999')
            ->not->toContain('Escola Verde', '/verde/', '5511888888888');

        return true;
    });

    app(SchoolTransactionalEmail::class)->recovery($connections, $school, 'aluno@example.test', '003829');
});

test('school email keeps the school name and omits a previous upload when an icon is active', function (): void {
    $school = School::factory()->make([
        'name' => 'Escola Horizonte',
        'logo_path' => 'schools/horizonte/logo.png',
        'logo_design' => ['palette' => 'blue', 'icon' => 'academic-cap'],
    ]);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $recipient, string $subject, string $text, string $html): bool {
        expect($html)->toContain('Escola Horizonte')->not->toContain('/marca-escola');

        return true;
    });

    app(SchoolTransactionalEmail::class)->recovery($connections, $school, 'aluno@example.test', '003829');
});

test('recovery skips expired replaced exhausted and foreign challenges and inactive schools', function (string $condition): void {
    $this->freezeTime();
    $school = School::factory()->create();
    $school->forceFill(['smtp_enabled' => true])->save();
    $lead = Lead::create(['school_id' => $school->id, 'name' => 'Maria', 'whatsapp_normalized' => '5527999999999', 'commercial_contact_allowed' => false]);
    $challenge = [
        'id' => 'reset', 'issued' => now()->timestamp, 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
        'digest' => hash_hmac('sha256', "student-recovery:{$school->id}:{$lead->id}:reset:003829", config('app.key')),
    ];
    if ($condition === 'expired') {
        $challenge['expires'] = now()->timestamp;
    }
    if ($condition === 'replaced') {
        $challenge['id'] = 'replacement';
    }
    if ($condition === 'exhausted') {
        $challenge['attempts'] = 5;
    }
    if ($condition === 'inactive school') {
        $school->update(['status' => 'inactive']);
    }
    $lead->forceFill(['email' => 'maria@example.test', 'password_reset_challenge' => $challenge])->save();
    $schoolId = $condition === 'foreign school' ? School::factory()->create()->id : $school->id;
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail');

    (new SendStudentRecoveryCode($schoolId, $lead->id, 'reset', 'email', '003829'))->handle($connections);
})->with(['expired', 'replaced', 'exhausted', 'foreign school', 'inactive school']);
