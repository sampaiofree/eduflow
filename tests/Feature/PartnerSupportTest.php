<?php

use App\Filament\Pages\PartnerCatalogPage;
use App\Filament\Pages\PartnerDashboard;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Jobs\SendEnrollmentNotice;
use App\Jobs\SendStudentRecoveryCode;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWriter;
use App\Services\LicenseBalance;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\StudentRecovery;
use App\Services\SupportWhatsappVerification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    setAdminPanel();
    Queue::fake();
    $official = School::factory()->create(['smtp_enabled' => true, 'smtp_verified_at' => now(),
        'chait_enabled' => true, 'chait_verified_at' => now(), 'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('c', 64)]);
    $this->official = $official;
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $this->school = School::factory()->create(['partner_since' => now(), 'whatsapp_verified_at' => now(), 'whatsapp' => '5511999991234']);
    $this->school->forceFill(['operating_mode' => 'licensed'])->save();
    $this->admin = User::factory()->hasAttached($this->school)->create(['whatsapp' => '5511999997777']);
    $this->actingAs($this->admin)->withSession(['school_context_id' => $this->school->id]);
});

function supportCodes(School $official, int $count = 1): stdClass
{
    $messages = (object) ['sent' => []];
    test()->mock(SchoolIntegrationConnections::class)->shouldReceive('sendChait')->times($count)
        ->andReturnUsing(function (School $sender, array $payload) use ($official, $messages): array {
            expect($sender->is($official))->toBeTrue();
            expect($payload)->toMatchArray(['event' => 'school.registration_code', 'expires_in_minutes' => 10]);
            expect($payload['code'])->toMatch('/^[0-9]{6}$/');
            $messages->sent[] = $payload;

            return ['status' => 'accepted'];
        });

    return $messages;
}

test('confirming support on the dashboard unlocks the school link and shows the next course task', function (): void {
    $this->school->update(['whatsapp' => null]);
    $course = Course::factory()->for($this->school)->create();
    Plan::factory()->for($course)->create();
    $messages = supportCodes($this->official);
    $url = route('public.school', $this->school->slug);

    $page = Livewire::test(PartnerDashboard::class)
        ->assertSeeText('Cadastrar WhatsApp')->assertDontSee('href="'.$url.'"', false)
        ->callAction('supportWhatsapp', ['whatsapp' => '(21) 99999-1111'])
        ->assertActionMounted('confirmSupportWhatsapp')->assertDontSee('href="'.$url.'"', false);

    $page->fillForm(['code' => $messages->sent[0]['code']])->callMountedAction()->assertHasNoActionErrors()
        ->assertSee('href="'.$url.'"', false)->assertSeeText('Editar WhatsApp')
        ->assertSeeHtmlInOrder(['Próximo passo', e($course->title), 'Configurar pagamento', 'Links para compartilhar']);
    $this->get($url)->assertOk()->assertDontSeeText($course->title);
});

test('first import offers an inline shortcut for the public support number without changing personal contacts', function (): void {
    $this->school->update(['whatsapp' => null]);
    $messages = supportCodes($this->official);
    $page = Livewire::test(PartnerCatalogPage::class)->assertSee('Cadastre o WhatsApp de suporte')
        ->callAction('supportWhatsapp', ['whatsapp' => '123'])->assertHasActionErrors(['whatsapp'])
        ->fillForm(['whatsapp' => '(21) 99999-1111'])->callMountedAction()->assertHasNoActionErrors()
        ->assertActionMounted('confirmSupportWhatsapp')->assertMountedActionModalSee(['5521999991111', '10 minutos']);
    expect($messages->sent[0]['whatsapp'])->toBe('5521999991111')
        ->and($this->school->refresh()->whatsapp)->toBeNull()->and($this->school->whatsapp_verified_at)->toBeNull();
    $page->fillForm(['code' => $messages->sent[0]['code']])->callMountedAction()->assertHasNoActionErrors()
        ->assertSee('5521999991111')->assertDontSee('Cadastre o WhatsApp de suporte');
    expect($this->school->refresh()->whatsapp)->toBe('5521999991111')
        ->and($this->school->whatsapp_verified_at)->not->toBeNull()
        ->and($this->school->whatsapp_button_enabled)->toBeFalse()
        ->and($this->admin->fresh()->whatsapp)->toBe('5511999997777');
});

test('school settings keep the old number during replacement and revoke previous codes on resend', function (): void {
    config(['cache.default' => 'database']);
    $messages = supportCodes($this->official, 2);
    $page = Livewire::test(EditSchool::class, ['record' => $this->school->id])
        ->assertSee('WhatsApp confirmado')->set('data.whatsapp', '5521999991111')->call('save')
        ->assertHasNoFormErrors()->callAction('supportWhatsapp', ['whatsapp' => '(21) 99999-1111'])
        ->assertActionMounted('confirmSupportWhatsapp')->callMountedAction(['resend' => true]);
    expect($messages->sent[1]['code'])->not->toBe($messages->sent[0]['code']);
    $page->fillForm(['code' => $messages->sent[0]['code']])->callMountedAction()->assertHasActionErrors(['code']);
    expect($this->school->refresh()->supportWhatsapp())->toBe('5511999991234');
    $page->fillForm(['code' => $messages->sent[1]['code']])->callMountedAction()->assertHasNoActionErrors()
        ->assertSee('5521999991111');
    expect($this->school->refresh()->supportWhatsapp())->toBe('5521999991111');
    expect(fn () => app(SupportWhatsappVerification::class)->confirm($this->school, '5521999991111', $messages->sent[1]['code']))->toThrow(ValidationException::class);
});

test('a wrong support code does not extend the ten minute deadline in the database cache', function (): void {
    config(['cache.default' => 'database']);
    $messages = supportCodes($this->official);
    $verification = app(SupportWhatsappVerification::class);
    $phone = $verification->send($this->school, '(21) 99999-1111');
    $code = $messages->sent[0]['code'];
    $wrong = $code === '000000' ? '000001' : '000000';
    $this->travel(9)->minutes();
    expect(fn () => $verification->confirm($this->school, $phone, $wrong))->toThrow(ValidationException::class, 'Código incorreto');
    $this->travel(1)->minute();
    expect(fn () => $verification->confirm($this->school, $phone, $code))->toThrow(ValidationException::class, 'expirado');
    expect($this->school->refresh()->supportWhatsapp())->toBe('5511999991234');
});

test('unconfirmed contacts cannot release a course or appear in public support links', function (): void {
    $this->school->update(['whatsapp' => '5521999991111']);
    $course = Course::factory()->for($this->school)->create(['status' => 'published']);
    $this->get(route('public.course', [$this->school->slug, $course->slug]))->assertNotFound();
    $this->get(route('student.login', $this->school->slug))->assertDontSee('5521999991111');
    $messages = supportCodes($this->official);
    $page = Livewire::test(PartnerCatalogPage::class)->assertSee('Confirmar WhatsApp')
        ->callAction('supportWhatsapp', ['whatsapp' => '+5521999991111']);
    $this->travel(10)->minutes();
    $page->fillForm(['code' => $messages->sent[0]['code']])->callMountedAction()->assertHasActionErrors(['code']);
    expect($this->school->refresh()->supportWhatsapp())->toBeNull();
});

test('support confirmation is bound to the school, actor and number and stops after five wrong attempts', function (): void {
    $messages = supportCodes($this->official);
    $verification = app(SupportWhatsappVerification::class);
    $phone = $verification->send($this->school, '(21) 99999-1111');
    $code = $messages->sent[0]['code'];
    $other = School::factory()->create(['partner_since' => now()]);
    expect(fn () => $verification->confirm($other, $phone, $code))->toThrow(AuthorizationException::class);
    $this->actingAs(User::factory()->hasAttached($this->school)->create());
    expect(fn () => $verification->confirm($this->school, $phone, $code))->toThrow(ValidationException::class);
    $this->actingAs($this->admin);
    expect(fn () => $verification->confirm($this->school, '5521999992222', $code))->toThrow(ValidationException::class);
    $wrong = $code === '000000' ? '000001' : '000000';
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        expect(fn () => $verification->confirm($this->school, $phone, $wrong))
            ->toThrow(ValidationException::class, $attempt === 5 ? 'Limite de tentativas' : 'Código incorreto');
    }
    expect(fn () => $verification->confirm($this->school, $phone, $code))->toThrow(ValidationException::class);
    expect($this->school->refresh()->supportWhatsapp())->toBe('5511999991234');
});

test('a failed support delivery preserves the previous number and the last successfully sent code', function (): void {
    $messages = supportCodes($this->official);
    $verification = app(SupportWhatsappVerification::class);
    $phone = $verification->send($this->school, '(21) 99999-1111');
    $this->official->forceFill(['chait_enabled' => false])->save();
    expect(fn () => $verification->send($this->school, '(21) 99999-2222'))->toThrow(ValidationException::class, 'envio está indisponível');
    expect($this->school->refresh()->supportWhatsapp())->toBe('5511999991234');
    $verification->confirm($this->school, $phone, $messages->sent[0]['code']);
    expect($this->school->refresh()->supportWhatsapp())->toBe($phone);
});

test('support sends are limited even when requesting different numbers', function (): void {
    supportCodes($this->official, 3);
    $verification = app(SupportWhatsappVerification::class);
    foreach (['1111', '2222', '3333'] as $suffix) {
        $verification->send($this->school, '(21) 99999-'.$suffix);
    }
    expect(fn () => $verification->send($this->school, '(21) 99999-4444'))->toThrow(ValidationException::class, 'Limite de envios');
});

test('manual enrollment gives the school a one-time message for direct login and preserves existing passwords', function (): void {
    $course = Course::factory()->for($this->school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $input = ['name' => 'Aluna', 'email' => 'aluna@example.test', 'whatsapp' => '21999990001'];
    $login = route('student.login', $this->school->slug);
    $courses = route('student.courses', $this->school->slug);

    Livewire::test(PartnerDashboard::class)->assertSeeHtml('x-on:student-access-ready.window')
        ->callAction('enroll', $input + ['course_id' => $course->id, 'plan_id' => $plan->id])
        ->assertHasNoActionErrors()->assertDispatched('student-access-ready', function (string $event, array $data) use (&$password, $login): bool {
            expect($data['phone'])->toBe('5521999990001');
            expect($data['message'])->toContain($login, 'aluna@example.test')->not->toContain('redefinir-senha');
            preg_match('/Senha: ([a-zA-Z0-9]{16})\b/', $data['message'], $matches);
            $password = $matches[1];

            return true;
        });
    $enrollment = Enrollment::sole();
    $lead = $enrollment->lead;
    expect(Hash::check($password, $lead->password))->toBeTrue()
        ->and($lead->must_change_password)->toBeFalse()
        ->and($lead->temporary_password_expires_at)->toBeNull()
        ->and($lead->password_reset_challenge)->toBeNull()
        ->and($enrollment->getRawOriginal('delivery'))->not->toContain($password);
    $this->travel(2)->days();
    $this->post($login, ['identifier' => $lead->email, 'password' => $password])->assertRedirect($courses);
    $this->get($courses)->assertOk()->assertSeeText($course->title);
    $this->post(route('student.change', $this->school->slug), ['current_password' => $password,
        'password' => 'MinhaSenha123', 'password_confirmation' => 'MinhaSenha123'])->assertRedirect($courses);

    $next = Plan::factory()->for($course)->active()->create();
    Livewire::test(ViewLead::class, ['record' => $lead->id])->assertDontSee($password)
        ->callAction('enroll', $input + ['course_id' => $course->id, 'plan_id' => $next->id])
        ->assertHasNoActionErrors()->assertDispatched('student-access-ready', function (string $event, array $data) use ($password): bool {
            expect($data['message'])->toContain('sua senha atual')->not->toContain($password, 'MinhaSenha123', 'Senha:');

            return true;
        });
    expect(Hash::check('MinhaSenha123', $lead->refresh()->password))->toBeTrue();
    Queue::assertNotPushed(SendEnrollmentNotice::class);
});

test('support can still issue a one-time recovery code after manual enrollment', function (): void {
    $this->partialMock(LicenseBalance::class)->shouldReceive('admitsNewEnrollments')->andReturnTrue();
    $course = Course::factory()->for($this->school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create(['delivery_info' => 'Enviaremos a senha por e-mail.']);
    $this->get(route('public.course', [$this->school->slug, $course->slug, 'planos']))->assertOk()
        ->assertSee('Já paguei, solicitar acesso')->assertSee('https://wa.me/5511999991234')
        ->assertSee('solicite seu acesso pelo WhatsApp de suporte')->assertDontSee('Enviaremos a senha por e-mail.')->assertDontSee('Receba seu acesso por e-mail');
    $this->get(route('student.login', $this->school->slug))->assertOk()->assertSee('Falar com o suporte pelo WhatsApp');
    $this->get(route('student.recover', $this->school->slug))->assertOk()->assertSee('https://wa.me/5511999991234')
        ->assertSee('Já tenho um código')->assertDontSee('Enviar código');
    $enrollment = app(EnrollmentWriter::class)->create($this->admin, [
        'course_id' => $course->id, 'plan_id' => $plan->id, 'name' => 'Aluna', 'email' => 'aluna@example.test', 'whatsapp' => '21999990001',
    ]);
    $lead = $enrollment->lead;
    expect($enrollment->delivery['chait'])->not->toHaveKey('payload')
        ->and($lead->must_change_password)->toBeFalse();
    Queue::assertNotPushed(SendEnrollmentNotice::class);

    $page = Livewire::test(ViewLead::class, ['record' => $lead->id])->assertActionVisible('supportCode')
        ->callAction('supportCode')->assertActionMounted('supportMessage')
        ->assertMountedActionModalSee(['10 minutos', route('student.reset', $this->school->slug)]);
    $code = $page->get('mountedActions.0.arguments.code');
    expect($code)->toMatch('/^\d{6}$/')->and($lead->fresh()->password_reset_challenge['digest'])->not->toBe($code);
    expect(fn () => app(StudentRecovery::class)->forSupport($lead))->toThrow(ValidationException::class);
    $this->post(route('student.recover.submit', $this->school->slug), ['identifier' => $lead->email])
        ->assertRedirect(route('student.recover', $this->school->slug));
    Queue::assertNotPushed(SendStudentRecoveryCode::class);
    $input = ['identifier' => $lead->email, 'code' => $code, 'password' => 'SenhaPessoal123', 'password_confirmation' => 'SenhaPessoal123'];
    $this->post(route('student.reset.submit', $this->school->slug), $input)->assertRedirect(route('student.login', $this->school->slug));
    $this->post(route('student.reset.submit', $this->school->slug), $input)->assertSessionHasErrors('code');
    expect(Hash::check('SenhaPessoal123', $lead->refresh()->password))->toBeTrue()
        ->and($lead->must_change_password)->toBeFalse();
});

test('a verified integration is used only while authorized and queued deliveries respect revocation', function (): void {
    $this->school->forceFill(['smtp_enabled' => true])->save();
    $this->school->forceFill(['smtp_verified_at' => now()])->save();
    $course = Course::factory()->for($this->school)->create(['status' => 'published']);
    $enrollment = Enrollment::factory()->for($course)->create();
    $lead = $enrollment->lead;
    $lead->forceFill(['email' => 'owner@example.test', 'password' => 'Current123'])->save();
    $url = route('student.recover', $this->school->slug);
    $this->get($url)->assertDontSee('Enviar código');
    $this->school->forceFill(['integrations_access' => true])->save();
    $this->get($url)->assertSee('Enviar código')->assertDontSee('Já tenho um código');
    Livewire::test(ViewLead::class, ['record' => $lead->id])->assertActionHidden('supportCode');
    $this->post($url, ['identifier' => $lead->email])->assertRedirect(route('student.reset', $this->school->slug));
    Queue::assertPushed(SendStudentRecoveryCode::class, 1);
    $job = Queue::pushed(SendStudentRecoveryCode::class)->sole();
    expect($job->channel)->toBe('email');
    $this->school->forceFill(['integrations_access' => false])->save();
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail', 'sendChait');
    $job->handle($connections);
    $this->get($url)->assertSee('Já tenho um código');
});

test('granting access alone keeps support until the WhatsApp integration is verified', function (): void {
    $this->partialMock(LicenseBalance::class)->shouldReceive('admitsNewEnrollments')->andReturnTrue();
    $this->school->forceFill([
        'integrations_access' => true, 'chait_enabled' => true, 'whatsapp' => null,
        'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('c', 64),
    ])->save();
    $course = Course::factory()->for($this->school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $url = route('public.course', [$this->school->slug, $course->slug, 'planos']);
    $this->get($url)->assertNotFound();
    $this->school->forceFill(['chait_verified_at' => now()])->save();
    $this->get($url)->assertOk()->assertSee('Receba seu acesso pelo WhatsApp')->assertDontSee('Já paguei, solicitar acesso');
    $enrollment = app(EnrollmentWriter::class)->create($this->admin, [
        'course_id' => $course->id, 'plan_id' => $plan->id, 'name' => 'Aluna', 'email' => 'aluna@example.test', 'whatsapp' => '21999990001',
    ]);
    expect($enrollment->delivery['email']['status'])->toBe('skipped');
    Queue::assertPushed(SendEnrollmentNotice::class, 1);
    expect(Queue::pushed(SendEnrollmentNotice::class)->sole()->channel)->toBe('chait');
    $this->post(route('student.recover.submit', $this->school->slug), ['identifier' => $enrollment->lead->email])
        ->assertRedirect(route('student.reset', $this->school->slug));
    Queue::assertPushed(SendStudentRecoveryCode::class, 1);
    expect(Queue::pushed(SendStudentRecoveryCode::class)->sole()->channel)->toBe('chait');
});

test('support cannot issue codes for another school or a revoked enrollment', function (): void {
    $foreign = Enrollment::factory()->create()->lead;
    expect(fn () => app(StudentRecovery::class)->forSupport($foreign))->toThrow(AuthorizationException::class);
    $course = Course::factory()->for($this->school)->create();
    $lead = Enrollment::factory()->for($course)->create(['status' => 'revoked'])->lead;
    $lead->forceFill(['password' => 'Existing1234'])->save();
    Livewire::test(ViewLead::class, ['record' => $lead->id])->assertActionHidden('supportCode');
    expect(fn () => app(StudentRecovery::class)->forSupport($lead))->toThrow(HttpException::class);
    expect($lead->fresh()->password_reset_challenge)->toBeNull();
});
