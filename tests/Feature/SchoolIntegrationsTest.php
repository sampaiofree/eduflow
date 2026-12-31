<?php

use App\Filament\Resources\Schools\Pages\ManageIntegrations;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolIntegrationSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

function schoolSmtpConfiguration(): array
{
    return [
        'smtp_enabled' => false,
        'smtp_host' => 'smtp.example.test',
        'smtp_port' => 587,
        'smtp_encryption' => 'starttls',
        'smtp_username' => 'mailer',
        'mail_from_address' => 'school@example.test',
        'mail_from_name' => 'Escola',
    ];
}

function chaitIntegrationUrl(string $host = 'chait.example.test'): string
{
    return 'https://'.$host.'/webhooks/'.str_repeat('a', 64);
}

function integrationAdministrator(School $school): User
{
    setAdminPanel();
    $admin = User::factory()->hasAttached($school)->create();
    test()->actingAs($admin);

    return $admin;
}

function resolveIntegrationDestination(string $host, array $addresses = ['8.8.8.8'], int $times = 1): void
{
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();
    $connections->shouldReceive('resolveAddresses')->times($times)->with($host)->andReturn($addresses);
    app()->instance(SchoolIntegrationConnections::class, $connections);
}

test('the administrator can save each channel independently and view the saved webhook while the SMTP password stays hidden', function (): void {
    $school = School::factory()->create();
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake();
    Mail::shouldReceive('build')->never();
    $password = ' example-secret ';
    $url = chaitIntegrationUrl();
    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->assertSee('E-mail (SMTP)')
        ->assertSee('Webhook do Chait')
        ->assertSet('smtpData.smtp_enabled', false)
        ->assertSet('chaitData.chait_enabled', false);

    $page->fillForm(schoolSmtpConfiguration(), 'smtpForm')
        ->call('saveSmtp', $password)
        ->assertHasNoErrors()
        ->assertNotified('Configurações de e-mail salvas')
        ->assertSet('hasSmtpPassword', true);

    expect($school->refresh()->chait_webhook_url)->toBeNull();
    $smtp = $school->getRawOriginal('smtp_password');

    $page->fillForm(['chait_enabled' => true], 'chaitForm')
        ->call('saveChait', $url)
        ->assertHasNoErrors()
        ->assertNotified('Configurações do Chait salvas')
        ->assertSet('hasChaitUrl', true)
        ->call('saveChait', '')
        ->assertHasNoErrors();

    $school->refresh();
    expect($school->smtp_password)->toBe($password)
        ->and($school->chait_webhook_url)->toBe($url)
        ->and($smtp)->not->toContain(trim($password))
        ->and($school->getRawOriginal('smtp_password'))->toBe($smtp)
        ->and($school->getRawOriginal('chait_webhook_url'))->not->toContain($url)
        ->and($school->toArray())->not->toHaveKeys(['smtp_password', 'chait_webhook_url']);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->assertSee('Senha salva.')
        ->assertSee('URL salva.')
        ->assertDontSee(trim($password))
        ->assertSeeHtml('value="'.$url.'"')
        ->assertSeeHtml('type="url"')
        ->assertSet('smtpData', $school->only(SchoolIntegrationSettings::SMTP_FIELDS))
        ->assertSet('chaitData', ['chait_enabled' => true]);
    Http::assertNothingSent();
});

test('a saved password is kept for sender changes and must be reentered for credential scope changes', function (string $field, mixed $value): void {
    $school = School::factory()->create();
    $school->forceFill(schoolSmtpConfiguration() + ['smtp_password' => 'old-password'])->save();
    integrationAdministrator($school);
    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);

    $page->set('smtpData.mail_from_name', 'Novo remetente')
        ->call('saveSmtp')
        ->assertHasNoErrors();
    expect($school->refresh()->mail_from_name)->toBe('Novo remetente')
        ->and($school->smtp_password)->toBe('old-password');

    $page->set('smtpData.'.$field, $value)
        ->call('saveSmtp')
        ->assertHasErrors('smtpData.smtp_password');
    expect($school->refresh()->getAttribute($field))->toBe(schoolSmtpConfiguration()[$field]);

    $page->call('saveSmtp', 'new-password')->assertHasNoErrors();
    expect($school->refresh()->getAttribute($field))->toBe($value)
        ->and($school->smtp_password)->toBe('new-password');
})->with([
    ['smtp_host', 'mail.example.test'],
    ['smtp_port', 465],
    ['smtp_encryption', 'tls'],
    ['smtp_username', 'another-mailer'],
]);

test('enabling incomplete integrations or submitting an invalid webhook does not change the school', function (): void {
    $school = School::factory()->create();
    integrationAdministrator($school);

    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->set('smtpData.smtp_enabled', true)
        ->call('saveSmtp')
        ->assertHasErrors(['smtpData.smtp_host', 'smtpData.smtp_password'])
        ->set('chaitData.chait_enabled', true)
        ->call('saveChait')
        ->assertHasErrors('chaitData.chait_webhook_url');

    $page->call('saveChait', chaitIntegrationUrl().'?key=secret')
        ->assertHasErrors('chaitData.chait_webhook_url')
        ->assertDontSee('key=secret');

    expect($school->refresh()->smtp_enabled)->toBeFalse()
        ->and($school->chait_enabled)->toBeFalse()
        ->and($school->chait_webhook_url)->toBeNull();
});

test('opening, saving and testing integrations requires access to the currently selected school', function (): void {
    $school = School::factory()->create();
    $other = School::factory()->create();
    $admin = integrationAdministrator($school);
    $route = 'filament.admin.resources.schools.integrations';
    $this->get(route($route, $other))->assertNotFound();
    $this->get(route($route, $school))->assertOk()->assertSee('Testar webhook');

    $admin->schools()->attach($other);
    session(['school_context_id' => $school->id]);
    $savePage = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    $testPage = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    $whatsAppPage = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->mountAction('testWhatsApp')->fillForm(['recipient' => '11999991234']);
    $referencePage = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    session(['school_context_id' => $other->id]);
    Http::preventStrayRequests()->fake();

    $savePage->call('saveChait', chaitIntegrationUrl())->assertForbidden();
    $testPage->call('mountAction', 'testChait')->assertForbidden();
    $whatsAppPage->callMountedAction()->assertForbidden();
    $referencePage->call('mountAction', 'chaitReference')->assertForbidden();
    Http::assertNothingSent();
    expect($school->fresh()->chait_webhook_url)->toBeNull();
});

test('the SMTP test uses saved settings without environment authorization, pins the public address and preserves the TLS hostname', function (int $port): void {
    resolveIntegrationDestination('smtp.example.test');
    $school = School::factory()->create();
    $school->forceFill(array_replace(schoolSmtpConfiguration(), ['smtp_port' => $port, 'smtp_password' => 'stored-secret']))->save();
    integrationAdministrator($school);

    $transport = new EsmtpTransport;
    $mailer = Mockery::mock(Mailer::class);
    $mailer->shouldReceive('getSymfonyTransport')->andReturn($transport);
    $mailer->shouldReceive('send')->once()->withArgs(function (array $views, array $data, Closure $configure) use ($school): bool {
        $message = new Email;
        $configure(new Message($message));

        expect($message->getTo()[0]->getAddress())->toBe('qa@example.test')
            ->and($message->getFrom()[0]->getAddress())->toBe('school@example.test')
            ->and($message->getFrom()[0]->getName())->toBe('Escola')
            ->and($message->getSubject())->toBe('Teste de e-mail — '.$school->name)
            ->and($message->getTextBody())->toContain('Seu e-mail de teste chegou!', 'Nenhum aluno foi matriculado')
            ->and($message->getHtmlBody())->toContain('lang="pt-BR"', e($school->name))
            ->not->toContain('wa.me', 'stored-secret')
            ->and($message->toString())->toContain('multipart/alternative');

        return true;
    })->andReturn(Mockery::mock(SentMessage::class));
    Mail::shouldReceive('build')->once()->with(Mockery::on(fn (array $config): bool => $config['host'] === 'smtp.example.test'
        && $config['port'] === $port && $config['username'] === 'mailer' && $config['password'] === 'stored-secret'
        && $config['scheme'] === 'smtp' && $config['require_tls'] === true))->andReturn($mailer);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->set('smtpData.smtp_host', 'unsaved.example.test')
        ->callAction('testSmtp', data: ['recipient' => 'qa@example.test'])
        ->assertNotified('E-mail de teste aceito pelo servidor SMTP')
        ->assertDontSee('stored-secret');

    expect($school->refresh()->smtp_host)->toBe('smtp.example.test')
        ->and($transport->getStream()->getHost())->toBe('8.8.8.8')
        ->and($transport->getStream()->isTLS())->toBeFalse()
        ->and($transport->getStream()->getStreamOptions()['ssl'])->toMatchArray([
            'peer_name' => 'smtp.example.test', 'verify_peer' => true, 'verify_peer_name' => true,
        ]);
})->with([587, 2525]);

test('a rejected SMTP test reports a sanitized error and preserves the saved configuration', function (): void {
    resolveIntegrationDestination('smtp.example.test');
    $school = School::factory()->create();
    $school->forceFill(schoolSmtpConfiguration() + ['smtp_password' => 'stored-secret'])->save();
    integrationAdministrator($school);
    Log::spy();

    $mailer = Mockery::mock(Mailer::class);
    $mailer->shouldReceive('getSymfonyTransport')->andReturn(new EsmtpTransport);
    $mailer->shouldReceive('send')->once()->andThrow(new TransportException('Provider response with stored-secret'));
    Mail::shouldReceive('build')->once()->andReturn($mailer);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testSmtp', data: ['recipient' => 'qa@example.test'])
        ->assertNotified('Teste não concluído')
        ->assertDontSee('stored-secret');

    Log::shouldHaveReceived('notice')->once()->with('Falha no teste de e-mail da escola', ['school_id' => $school->id]);
    expect($school->fresh()->smtp_password)->toBe('stored-secret');
});

test('SMTP blocks unresolved and nonpublic destinations before building a mailer', function (array $addresses): void {
    resolveIntegrationDestination('smtp.example.test', $addresses);
    $school = School::factory()->create();
    $school->forceFill(schoolSmtpConfiguration() + ['smtp_password' => 'stored-secret'])->save();
    integrationAdministrator($school);
    Mail::shouldReceive('build')->never();

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testSmtp', data: ['recipient' => 'qa@example.test'])
        ->assertNotified('Teste não concluído');
})->with([
    'unresolved host' => [[]],
    'private address' => [['192.168.1.50']],
    'mixed public and private addresses' => [['8.8.8.8', '192.168.1.50']],
    'metadata' => [['169.254.169.254']],
    'IPv4 loopback' => [['127.0.0.1']],
    'IPv6 loopback' => [['::1']],
    'IPv6 private address' => [['fd00::1']],
    'multicast' => [['224.0.0.1']],
]);

test('the common Chait flow receives a ready message for leads and returning students', function (array $event, array $contents): void {
    resolveIntegrationDestination('chait.example.test');
    $url = chaitIntegrationUrl();
    $school = School::factory()->create(['chait_enabled' => true, 'chait_webhook_url' => $url]);
    Http::preventStrayRequests()->fake([$url => Http::response(['status' => 'processed', 'flow_result' => ['status' => 'started']])]);
    $payload = $event + ['event_id' => 'event-1', 'school' => 'Horizonte', 'whatsapp' => '5511999991234', 'course' => 'Inglês'];

    app(SchoolIntegrationConnections::class)->sendChait($school, $payload);

    $sent = Http::recorded()->sole()[0]->data();
    expect($sent)->toMatchArray($payload);
    expect($sent['mensagem'])->toContain('Horizonte', ...$contents);
})->with([
    'free signup' => [['event' => 'lead.registered', 'course_url' => 'https://example.test/curso'], ['Inglês', 'https://example.test/curso']],
    'grouped enrollment' => [[
        'event' => 'student.enrollment_added', 'courses' => [['course' => 'Inglês'], ['course' => 'Espanhol']],
        'login_url' => 'https://example.test/login', 'recovery_url' => 'https://example.test/senha',
    ], ['Inglês', 'Espanhol', 'https://example.test/login', 'https://example.test/senha', 'senha atual']],
]);

test('the Chait reference opens without a saved webhook and explains all fields without sending requests', function (): void {
    $school = School::factory()->create();
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake();

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->assertSee('Referência do webhook')
        ->mountAction('chaitReference')
        ->assertActionMounted('chaitReference')
        ->assertMountedActionModalSee([
            'Como mapear os campos',
            'Legenda dos campos',
            'Eventos reais',
            'student.password_reset', 'school.registration_code', 'school.credits_approved', 'mensagem',
            'student.enrolled',
            'student.enrollment_added',
            'lead.registered', 'lead_id', 'course_url', 'courses', 'Ver campos disponíveis',
            'event', 'event_id', 'whatsapp', 'code', 'expires_in_minutes', 'school', 'student_id', 'name', 'email', 'course', 'plan', 'login_url', 'temporary_password',
            'string ou null',
            'number',
            'Preserve os zeros à esquerda.',
            'Campos exclusivos de outros eventos estarão ausentes nos envios reais.',
            'Exemplo JSON do teste completo',
            '"code": "000000"',
            '"expires_in_minutes": 10',
            '"student_id": 123',
            '"temporary_password": "012345"',
            'Fechar',
        ]);

    Http::assertNothingSent();
    expect($school->fresh()->chait_webhook_url)->toBeNull();
});

test('the Chait test posts the ready message and mapping fields to the saved webhook without environment authorization while disabled', function (): void {
    resolveIntegrationDestination('chait.example.test');
    $url = chaitIntegrationUrl();
    $school = School::factory()->create();
    $school->forceFill(['chait_webhook_url' => $url])->save();
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake([$url => function (Request $request, array $options) {
        expect($options['curl'][CURLOPT_RESOLVE])->toBe(['chait.example.test:443:8.8.8.8'])
            ->and($options['allow_redirects'])->toBeFalse()
            ->and($options['verify'])->toBeTrue()
            ->and($options['proxy'])->toBe('');

        return Http::response(['status' => 'received']);
    }]);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testChait')
        ->assertNotified('Evento de teste recebido pelo Chait')
        ->assertSee($url);

    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request->method() === 'POST'
        && $request->data() === [
            'event' => 'student.password_reset',
            'event_id' => 'simulacao',
            'lead_id' => 123,
            'course_url' => 'https://example.com/escola/curso',
            'courses' => [
                ['enrollment_id' => 123, 'course' => 'Curso de exemplo', 'plan' => 'Plano de exemplo'],
                ['enrollment_id' => 124, 'course' => 'Outro curso', 'plan' => 'Outro plano'],
            ],

            'whatsapp' => 'telefone-ficticio',
            'code' => '000000',
            'expires_in_minutes' => 10,
            'school' => 'Escola de exemplo',
            'student_id' => 123,
            'name' => 'Aluno de exemplo',
            'email' => 'aluno@example.com',
            'course' => 'Curso de exemplo',
            'plan' => 'Plano de exemplo',
            'login_url' => 'https://example.com/aluno/login',
            'temporary_password' => '012345',
            'recovery_url' => 'https://example.com/aluno/esqueci-minha-senha',
            'access_instructions' => 'Use sua senha atual. Se precisar, recupere seu acesso pelo link de recuperação.',
            'mensagem' => 'Seu código para redefinir a senha é 000000. Ele vale por 10 minutos. Não compartilhe este código. Se você não pediu a troca, ignore esta mensagem.',
        ] && ! $request->hasHeader('Authorization'));
    expect($school->fresh()->chait_enabled)->toBeFalse();
});

test('an administrator can test a real WhatsApp destination with a simulated registration and an HTTP 200 response', function (): void {
    resolveIntegrationDestination('chait.example.test');
    $url = chaitIntegrationUrl();
    $school = School::factory()->create(['chait_webhook_url' => $url]);
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake([$url => Http::response(['status' => 'processed', 'receipt_id' => 42])]);

    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->assertSee('Enviar WhatsApp de teste')
        ->mountAction('testWhatsApp')
        ->assertMountedActionModalSee(['WhatsApp de destino', 'Evento de teste', 'Enviar teste']);
    Http::assertNothingSent();
    $page->fillForm(['recipient' => '+55 (11) 99999-1234', 'event' => 'school.registration_code'])->callMountedAction()
        ->assertHasNoActionErrors()->assertNotified('Teste recebido pelo Chait');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request->method() === 'POST'
        && $request['whatsapp'] === '5511999991234' && $request['event'] === 'school.registration_code'
        && $request['code'] === '000000' && $request['expires_in_minutes'] === 10
        && str_contains($request['mensagem'], 'Mensagem de teste')
        && ! isset($request['temporary_password']) && ! isset($request['email']) && ! isset($request['name']));
    expect($school->refresh()->chait_verified_at)->not->toBeNull()
        ->and($school->chait_enabled)->toBeFalse();
    $this->assertDatabaseCount('partner_registrations', 0);
});

test('WhatsApp tests send the selected Chait event with a fresh identifier each time', function (string $event, string $field): void {
    $url = chaitIntegrationUrl();
    $school = School::factory()->create(['chait_webhook_url' => $url]);
    integrationAdministrator($school);
    resolveIntegrationDestination('chait.example.test', times: 2);
    Http::preventStrayRequests()->fake([$url => Http::response('OK', 200)]);

    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $page->callAction('testWhatsApp', data: ['recipient' => '(11) 99999-1234', 'event' => $event])
            ->assertNotified('Teste recebido pelo Chait');
    }

    Http::assertSentCount(2);
    $requests = Http::recorded()->pluck(0);
    expect($requests->pluck('event_id')->filter()->unique())->toHaveCount(2);
    foreach ($requests as $request) {
        expect($request['event'])->toBe($event)
            ->and($request['whatsapp'])->toBe('5511999991234')
            ->and($request[$field])->not->toBeEmpty();
    }
})->with([
    'new access' => ['student.enrolled', 'temporary_password'],
    'new enrollment' => ['student.enrollment_added', 'recovery_url'],
    'password reset' => ['student.password_reset', 'code'],
]);

test('the WhatsApp test requires a valid recipient and a supported event before connecting', function (): void {
    $school = School::factory()->create(['chait_webhook_url' => chaitIntegrationUrl()]);
    integrationAdministrator($school);
    Http::preventStrayRequests();

    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    $page->callAction('testWhatsApp', data: ['recipient' => '', 'event' => 'unrecognized'])
        ->assertHasActionErrors(['recipient' => 'required', 'event' => 'in']);
    $page->fillForm(['recipient' => '123', 'event' => 'school.registration_code'])->callMountedAction()
        ->assertNotified('Teste não concluído');

    Http::assertNothingSent();
    expect($school->fresh()->chait_verified_at)->toBeNull();
});

test('a non-200 WhatsApp test fails without retrying or verifying the saved webhook', function (int $status): void {
    resolveIntegrationDestination('chait.example.test');
    $url = chaitIntegrationUrl();
    $school = School::factory()->create(['chait_webhook_url' => $url]);
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake([$url => Http::response([], $status)]);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testWhatsApp', data: ['recipient' => '11999991234'])
        ->assertNotified('Teste não concluído');

    Http::assertSentCount(1);
    expect($school->fresh()->chait_verified_at)->toBeNull();
})->with([204, 302, 422, 503]);

test('the Chait test rejects an active webhook response and redirects without retrying', function (int $status, array $body): void {
    resolveIntegrationDestination('chait.example.test');
    $url = chaitIntegrationUrl();
    $school = School::factory()->create();
    $school->forceFill(['chait_webhook_url' => $url])->save();
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake([$url => Http::response($body, $status, ['Location' => 'https://elsewhere.example.test'])]);

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testChait')
        ->assertNotified('Teste não concluído')
        ->assertSee($url);
    Http::assertSentCount(1);
})->with([
    [302, []],
    [200, ['status' => 'processed']],
    [422, ['code' => 'invalid_phone']],
]);

test('the Chait test blocks unresolved and nonpublic destinations before connecting', function (array $addresses): void {
    resolveIntegrationDestination('chait.example.test', $addresses);
    $school = School::factory()->create();
    $school->forceFill(['chait_webhook_url' => chaitIntegrationUrl()])->save();
    integrationAdministrator($school);
    Http::preventStrayRequests()->fake();

    Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('testChait')
        ->assertNotified('Teste não concluído');
    Http::assertNothingSent();
})->with([
    'unresolved host' => [[]],
    'private address' => [['192.168.1.50']],
    'mixed public and private addresses' => [['8.8.8.8', '192.168.1.50']],
    'metadata' => [['169.254.169.254']],
    'IPv4 loopback' => [['127.0.0.1']],
    'IPv6 loopback' => [['::1']],
    'IPv6 private address' => [['fd00::1']],
    'multicast' => [['224.0.0.1']],
]);

test('a school can run at most three webhook tests per minute', function (): void {
    $url = chaitIntegrationUrl();
    $school = School::factory()->create();
    $school->forceFill(['chait_webhook_url' => $url])->save();
    integrationAdministrator($school);
    resolveIntegrationDestination('chait.example.test', times: 3);
    Http::preventStrayRequests()->fake([$url => Http::response(['status' => 'received'])]);

    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id]);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $page->callAction('testChait')->assertNotified('Evento de teste recebido pelo Chait');
    }
    $page->callAction('testChait')->assertNotified('Teste não concluído');
    $page->callAction('testWhatsApp', data: ['recipient' => '11999991234'])->assertNotified('Teste não concluído');
    Http::assertSentCount(3);
});
