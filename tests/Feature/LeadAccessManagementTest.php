<?php

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\EnrollmentsRelationManager;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWriter;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function leadAccessContext(bool $temporary = false): array
{
    $school = School::factory()->create(['smtp_enabled' => true, 'chait_enabled' => true]);
    $admin = User::factory()->hasAttached($school)->create();
    $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published']);
    $enrollment = Enrollment::factory()->create(['course_id' => $course->id, 'delivery' => [
        'email' => ['id' => 'original-email', 'status' => 'accepted'],
        'chait' => ['id' => 'original-chait', 'status' => 'accepted'],
    ]]);
    $lead = $enrollment->lead;
    $lead->forceFill(['name' => 'Maria Silva', 'email' => 'maria@example.test', 'password' => Hash::make('CurrentPassword123'),
        'must_change_password' => $temporary, 'temporary_password_expires_at' => $temporary ? now()->addDay() : null])->save();
    test()->actingAs($admin);

    return [$school, $admin, $course, $enrollment, $lead];
}

test('registration tabs classify active and revoked enrollments within the selected school', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $student] = leadAccessContext();
    $revoked = Enrollment::factory()->create(['course_id' => $course->id, 'status' => 'revoked'])->lead;
    $free = Lead::create(['school_id' => $school->id, 'name' => 'Lead gratuito', 'whatsapp_normalized' => '5527999998888', 'commercial_contact_allowed' => false]);
    $outside = Enrollment::factory()->create()->lead;

    $page = Livewire::test(ListLeads::class)->assertSee('Leads e alunos')
        ->assertCanSeeTableRecords([$student, $revoked, $free])->assertCanNotSeeTableRecords([$outside])
        ->assertTableColumnFormattedStateSet('has_active_enrollment', 'Aluno', $student)
        ->assertTableColumnFormattedStateSet('has_active_enrollment', 'Lead gratuito', $revoked)
        ->assertTableActionHidden('resendAccess', $free)
        ->assertTableActionHidden('resendAccess', $revoked);
    $page->set('activeTab', 'students')->assertCanSeeTableRecords([$student])->assertCanNotSeeTableRecords([$free, $revoked]);
    $page->set('activeTab', 'free')->assertCanSeeTableRecords([$free, $revoked])->assertCanNotSeeTableRecords([$student]);
});

test('course filtering includes directly enrolled students and classifies a student as free in another course', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $other = Course::factory()->create(['school_id' => $school->id]);
    $lead->interests()->attach($other, ['school_id' => $school->id]);

    $page = Livewire::test(ListLeads::class)->filterTable('course', $course->id)
        ->assertCanSeeTableRecords([$lead])->assertTableColumnFormattedStateSet('has_active_enrollment', 'Aluno', $lead);
    $page->filterTable('course', $other->id)->assertCanSeeTableRecords([$lead])
        ->assertTableColumnFormattedStateSet('has_active_enrollment', 'Lead gratuito', $lead)
        ->assertTableActionHidden('resendAccess', $lead);
    $page->set('activeTab', 'students')->assertCanNotSeeTableRecords([$lead]);
    $page->set('activeTab', 'free')->assertCanSeeTableRecords([$lead]);
});

test('the list searches by name email and formatted phone', function (string $search): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $lead->forceFill(['whatsapp_normalized' => '5527999991234'])->save();

    Livewire::test(ListLeads::class)->searchTable($search)->assertCanSeeTableRecords([$lead]);
})->with(['Maria Silva', 'maria@example.test', '(27) 99999-1234']);

test('CSV export respects the selected registration tab and course', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $other = Enrollment::factory()->create(['school_id' => $school->id,
        'course_id' => Course::factory()->create(['school_id' => $school->id])->id])->lead;
    $other->forceFill(['name' => 'Outro aluno'])->save();
    $free = Lead::create(['school_id' => $school->id, 'name' => 'Lead excluído', 'whatsapp_normalized' => '5527999998888', 'commercial_contact_allowed' => false]);
    $free->interests()->attach($course, ['school_id' => $school->id]);

    $page = Livewire::test(ListLeads::class)->set('activeTab', 'students')->filterTable('course', $course->id)
        ->callTableAction('csv')->assertFileDownloaded('leads.csv');

    expect(base64_decode($page->effects['download']['content']))->toContain('Maria Silva')->not->toContain('Outro aluno', 'Lead excluído');
});

test('the modal preselects a single enrollment and available channels without sending before confirmation', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();

    $page = Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead)
        ->assertTableActionDataSet(['enrollment_id' => $enrollment->id, 'channels' => ['email', 'chait'], 'generate_new_password' => false]);
    expect($page->instance()->getMountedAction()->getModalDescription())->toContain('A senha atual será mantida');
    $page->call('unmountAction');

    Queue::assertNothingPushed();
    expect(Hash::check('CurrentPassword123', $lead->fresh()->password))->toBeTrue();
});

test('the modal requires an explicit enrollment when several active enrollments exist', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    Enrollment::factory()->create(['course_id' => $course->id, 'lead_id' => $lead->id]);

    Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead)
        ->assertTableActionDataSet(['enrollment_id' => null])
        ->callMountedTableAction()->assertHasActionErrors(['enrollment_id' => 'required']);

    Queue::assertNothingPushed();
});

test('the list queues only selected channels and replaces final credentials while preserving unselected results', function (array $channels): void {
    $this->freezeTime();
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $originalPassword = $lead->password;
    $challenge = ['id' => 'recovery-in-progress'];
    $lead->forceFill(['password_reset_challenge' => $challenge])->save();

    Livewire::test(ListLeads::class)->callTableAction('resendAccess', $lead, data: [
        'enrollment_id' => $enrollment->id, 'channels' => $channels, 'generate_new_password' => true,
    ])->assertHasNoErrors()->assertNotified('Reenvio agendado')->assertActionMounted('accessDelivery');

    Queue::assertPushed(SendEnrollmentNotice::class, count($channels));
    expect(Queue::pushed(SendEnrollmentNotice::class)->pluck('channel')->all())->toBe($channels);
    $delivery = $enrollment->fresh()->delivery;
    foreach ($channels as $channel) {
        expect($delivery[$channel])->toMatchArray(['status' => 'pending', 'requested_by' => $admin->id, 'requested_at' => now()->toIso8601String()]);
    }
    foreach (array_diff(['email', 'chait'], $channels) as $channel) {
        expect($delivery[$channel])->toBe(['id' => 'original-'.$channel, 'status' => 'accepted']);
    }
    expect($lead->fresh()->password)->not->toBe($originalPassword);
    expect(Hash::check('CurrentPassword123', $lead->fresh()->password))->toBeFalse();
    expect($lead->fresh()->must_change_password)->toBeTrue();
    expect($lead->fresh()->temporary_password_expires_at->toDateTimeString())->toBe(now()->addDay()->toDateTimeString());
    expect($lead->fresh()->password_reset_challenge)->toBeNull();
    $this->assertDatabaseCount('enrollments', 1);
})->with(['email' => [['email']], 'chait' => [['chait']], 'both' => [['email', 'chait']]]);

test('access resend sends the same new credential on both channels', function (string $state): void {
    $this->freezeTime();
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext($state !== 'personal');
    if ($state === 'expired') {
        $lead->forceFill(['temporary_password_expires_at' => now()->subDay()])->save();
    }
    $originalHash = $lead->password;
    app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email', 'chait'], generateNewPassword: true);

    $temporaryPassword = null;
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andReturnUsing(function (School $school, string $email, string $subject, string $body) use (&$temporaryPassword): void {
        preg_match('/Senha temporária: (\S+)/', $body, $matches);
        $temporaryPassword = $matches[1];
    });
    $connections->shouldReceive('sendChait')->once()->andReturnUsing(function (School $school, array $payload) use (&$temporaryPassword): array {
        expect($payload['temporary_password'])->toBe($temporaryPassword)->toMatch('/\A[0-9]{6}\z/');
        expect($payload['event'])->toBe('student.enrolled');

        return ['status' => 'accepted', 'reason' => 'flow_started'];
    });
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }

    expect($lead->fresh()->password)->not->toBe($originalHash);
    expect(Hash::check($temporaryPassword, $lead->fresh()->password))->toBeTrue();
    expect(Hash::check('CurrentPassword123', $lead->fresh()->password))->toBeFalse();
    expect($lead->fresh()->must_change_password)->toBeTrue();
    expect($lead->fresh()->temporary_password_expires_at->toDateTimeString())->toBe(now()->addDay()->toDateTimeString());
    expect($enrollment->fresh()->status)->toBe('active');
    $this->assertDatabaseCount('enrollments', 1);
})->with(['personal', 'temporary', 'expired']);

test('resends enforce a per student cooldown across administrators and enrollments', function (): void {
    $this->freezeTime();
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $other = Enrollment::factory()->create(['course_id' => $course->id, 'lead_id' => $lead->id]);
    $otherAdmin = User::factory()->hasAttached($school)->create();
    $service = app(EnrollmentWriter::class);
    $service->resendAccess($admin, $enrollment, ['email']);
    $this->actingAs($otherAdmin);

    expect(fn () => $service->resendAccess($otherAdmin, $other, ['email']))->toThrow(ValidationException::class, 'Aguarde um minuto');
    $this->travel(61)->seconds();
    expect(fn () => $service->resendAccess($otherAdmin, $enrollment, ['email']))->toThrow(ValidationException::class, 'Já existe um envio pendente');
    $attempt = $enrollment->fresh()->delivery['email'];
    SendEnrollmentNotice::recordStatus($enrollment->id, 'email', $attempt['id'], 'pending', 'accepted');
    $service->resendAccess($otherAdmin, $enrollment, ['email']);

    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('access resend waits for pending deliveries in other enrollments', function (bool $temporary): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext($temporary);
    Enrollment::factory()->create(['course_id' => $course->id, 'lead_id' => $lead->id,
        'delivery' => ['email' => ['id' => 'initial-email', 'status' => 'sending']]]);
    $hash = $lead->password;

    expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email']))
        ->toThrow(ValidationException::class, 'Já existe um envio pendente');

    expect($lead->fresh()->password)->toBe($hash);
    Queue::assertNothingPushed();
})->with(['temporary password' => true, 'final password' => false]);

test('invalid or unavailable channels never queue a resend', function (array $channels): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $school->forceFill(['chait_enabled' => false])->save();

    expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, $channels))->toThrow(ValidationException::class);

    Queue::assertNothingPushed();
})->with(['empty' => [[]], 'unknown' => [['sms']], 'duplicate' => [['email', 'email']], 'disabled' => [['chait']]]);

test('the modal disables unavailable channels and rejects empty selection', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $school->forceFill(['chait_enabled' => false])->save();

    Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead)
        ->assertTableActionDataSet(['channels' => ['email']])
        ->setTableActionData(['enrollment_id' => $enrollment->id, 'channels' => []])
        ->callMountedTableAction()->assertHasActionErrors(['channels']);

    Queue::assertNothingPushed();
});

test('revoked enrollment or inactive school blocks resends in the service', function (string $change): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    if ($change === 'revoked') {
        $enrollment->forceFill(['status' => 'revoked'])->save();
        expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email']))->toThrow(ValidationException::class);
    } else {
        $school->update(['status' => 'inactive']);
        expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email']))->toThrow(HttpException::class);
    }

    Queue::assertNothingPushed();
})->with(['revoked', 'inactive school']);

test('administrators cannot resend an enrollment from another school', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $outside = Enrollment::factory()->create();

    expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $outside, ['email']))
        ->toThrow(ModelNotFoundException::class);

    Queue::assertNothingPushed();
});

test('the modal rejects a forged enrollment belonging to another person', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $other = Enrollment::factory()->create(['course_id' => $course->id]);

    Livewire::test(ListLeads::class)->callTableAction('resendAccess', $lead, data: [
        'enrollment_id' => $other->id, 'channels' => ['email'],
    ])->assertHasActionErrors(['enrollment_id']);

    Queue::assertNothingPushed();
});

test('the modal cannot resend another course when a course filter is selected', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $other = Enrollment::factory()->create(['lead_id' => $lead->id,
        'course_id' => Course::factory()->create(['school_id' => $school->id])->id]);

    Livewire::test(ListLeads::class)->filterTable('course', $course->id)
        ->callTableAction('resendAccess', $lead, data: ['enrollment_id' => $other->id, 'channels' => ['email']])
        ->assertHasActionErrors(['enrollment_id']);

    Queue::assertNothingPushed();
});

test('a second list instance cannot schedule a consecutive resend', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext(true);
    $first = Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead);
    $second = Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead);

    $first->callMountedTableAction()->assertNotified('Reenvio agendado');
    $hash = $lead->fresh()->password;
    $second->callMountedTableAction()->assertNotified('Confira o reenvio');

    expect($lead->fresh()->password)->toBe($hash);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('inactive administrators cannot request a resend', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $admin->forceFill(['status' => 'inactive'])->save();

    expect(fn () => app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email']))->toThrow(HttpException::class);

    Queue::assertNothingPushed();
});

test('existing enrollment actions share the list resend protection', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext(true);
    Livewire::test(ListLeads::class)->callTableAction('resendAccess', $lead, data: [
        'enrollment_id' => $enrollment->id, 'channels' => ['email'],
    ])->assertNotified('Reenvio agendado');
    $hash = $lead->fresh()->password;

    Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
        ->callTableAction('reissue', $enrollment)->assertNotified('Confira a matrícula');

    expect($lead->fresh()->password)->toBe($hash);
    Queue::assertPushed(SendEnrollmentNotice::class, 1);
});

test('a student without an email can only receive the access through Chait', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $lead->forceFill(['email' => null])->save();
    $page = Livewire::test(ListLeads::class)->mountTableAction('resendAccess', $lead)
        ->assertTableActionDataSet(['channels' => ['chait']]);
    $page->setTableActionData(['enrollment_id' => $enrollment->id, 'channels' => ['email']])
        ->callMountedTableAction()->assertHasActionErrors(['channels.0']);

    Queue::assertNothingPushed();
});

test('channel results remain independent and duplicate job execution does not resend', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email', 'chait']);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->andThrow(new RuntimeException('SMTP unavailable'));
    $connections->shouldReceive('sendChait')->once()->andReturn(['status' => 'accepted', 'reason' => 'flow_started']);

    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
        $job->handle($connections);
    }

    expect($enrollment->fresh()->delivery['email']['status'])->toBe('failed');
    expect($enrollment->fresh()->delivery['chait']['status'])->toBe('accepted');
    $events = collect($enrollment->refresh()->delivery)->mapWithKeys(fn (array $attempt, string $channel): array => [$channel => $attempt['id']])->all();
    $page = Livewire::test(ListLeads::class)->assertTableColumnDoesNotExist('access_delivery')
        ->mountAction('accessDelivery', ['enrollment_id' => $enrollment->id, 'events' => $events]);
    $content = $page->instance()->getMountedAction()->getModalContent()->render();
    expect($content)->toContain('E-mail', 'Falhou', 'WhatsApp via Chait', 'Aceito pelo provedor')->not->toContain('wire:poll');
});

test('access revoked before processing prevents both outbound messages', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email', 'chait']);
    $enrollment->forceFill(['status' => 'revoked'])->save();
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail', 'sendChait');

    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }

    expect($enrollment->fresh()->delivery['email']['status'])->toBe('skipped');
    expect($enrollment->fresh()->delivery['chait']['status'])->toBe('skipped');
});

test('a queue scheduling failure reports each channel without losing Chait reconciliation', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    Bus::shouldReceive('dispatch')->twice()->andThrow(new RuntimeException('Queue unavailable'));

    app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email', 'chait']);

    expect($enrollment->fresh()->delivery['email']['status'])->toBe('failed');
    expect($enrollment->fresh()->delivery['chait'])->toMatchArray(['status' => 'pending', 'reason' => 'queue_unavailable'])->toHaveKey('payload');
    $events = collect($enrollment->refresh()->delivery)->mapWithKeys(fn (array $attempt, string $channel): array => [$channel => $attempt['id']])->all();
    $page = Livewire::test(ListLeads::class)->mountAction('accessDelivery', ['enrollment_id' => $enrollment->id, 'events' => $events]);
    expect($page->instance()->getMountedAction()->getModalContent()->render())
        ->toContain('Falhou', 'Falha ao agendar; aguardando nova tentativa', 'wire:poll.5s');
});

test('a terminal worker failure updates only the matching delivery event', function (): void {
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $enrollment->forceFill(['delivery' => [
        'email' => ['id' => 'email-current', 'status' => 'sending'],
        'chait' => ['id' => 'chait-current', 'status' => 'sending', 'payload' => 'encrypted-payload', 'lease' => 'lease'],
    ]])->save();

    (new SendEnrollmentNotice($enrollment->id, 'email', 'stale-event', null))->failed(new RuntimeException);
    expect($enrollment->fresh()->delivery['email']['status'])->toBe('sending');
    (new SendEnrollmentNotice($enrollment->id, 'email', 'email-current', null))->failed(new RuntimeException);
    (new SendEnrollmentNotice($enrollment->id, 'chait', 'chait-current', null))->failed(new RuntimeException);

    expect($enrollment->fresh()->delivery['email']['status'])->toBe('failed');
    expect($enrollment->fresh()->delivery['chait'])->toMatchArray(['status' => 'attention'])->not->toHaveKeys(['payload', 'lease']);
});

test('the result modal follows the selected channel and stops polling after completion', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $page = Livewire::test(ListLeads::class)->assertTableColumnDoesNotExist('access_delivery')
        ->callTableAction('resendAccess', $lead, data: ['enrollment_id' => $enrollment->id, 'channels' => ['email']])
        ->assertActionMounted('accessDelivery');

    expect($page->instance()->getMountedAction()->getModalContent()->render())
        ->toContain('Maria Silva', 'E-mail', 'Agendado', 'wire:poll.5s')->not->toContain('WhatsApp via Chait');
    $attempt = $enrollment->fresh()->delivery['email'];
    SendEnrollmentNotice::recordStatus($enrollment->id, 'email', $attempt['id'], 'pending', 'accepted');
    $page->call('$refresh')->assertActionMounted('accessDelivery');

    expect($page->instance()->getMountedAction()->getModalContent()->render())
        ->toContain('Aceito pelo provedor')->not->toContain('wire:poll');
    $page->call('unmountAction')->assertActionNotMounted('accessDelivery');
    Queue::assertPushed(SendEnrollmentNotice::class, 1);
});

test('the result modal never attributes a later resend to the original request', function (): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $page = Livewire::test(ListLeads::class)->callTableAction('resendAccess', $lead, data: [
        'enrollment_id' => $enrollment->id, 'channels' => ['email'],
    ]);
    $delivery = $enrollment->fresh()->delivery;
    $delivery['email'] = ['id' => 'later-request', 'status' => 'accepted'];
    $enrollment->forceFill(['delivery' => $delivery])->save();
    $page->call('$refresh');

    expect($page->instance()->getMountedAction()->getModalContent()->render())
        ->toContain('Substituído por outro envio')->not->toContain('Aceito pelo provedor', 'wire:poll');
});

test('the result modal cannot display an enrollment from another school', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $outside = Enrollment::factory()->create();

    Livewire::test(ListLeads::class)->mountAction('accessDelivery', [
        'enrollment_id' => $outside->id, 'events' => ['email' => 'original-email'],
    ])->assertNotFound();
});

test('resending without generation preserves credentials and sends access and recovery instructions', function (string $state): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext($state !== 'personal');
    if ($state === 'expired') {
        $lead->forceFill(['temporary_password_expires_at' => now()->subDay()])->save();
    }
    $lead->forceFill(['password_reset_challenge' => ['id' => 'existing-recovery']])->save();
    $credentials = $lead->only(['password', 'must_change_password', 'temporary_password_expires_at', 'password_reset_challenge']);

    Livewire::test(ListLeads::class)->callTableAction('resendAccess', $lead, data: [
        'enrollment_id' => $enrollment->id, 'channels' => ['email', 'chait'],
    ])->assertHasNoErrors()->assertNotified('Reenvio agendado');

    expect($lead->fresh()->only(array_keys($credentials)))->toEqual($credentials);
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $recoveryUrl = route('student.recover', $school->slug);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $school, string $email, string $subject, string $body) use ($recoveryUrl): bool {
        expect($body)->toContain('Use sua senha atual.', $recoveryUrl)->not->toContain('Senha temporária:');

        return true;
    });
    $connections->shouldReceive('sendChait')->once()->withArgs(function (School $school, array $payload) use ($recoveryUrl): bool {
        expect($payload)->not->toHaveKey('temporary_password');
        expect($payload['recovery_url'])->toBe($recoveryUrl);
        expect($payload['access_instructions'])->toContain('Use sua senha atual.');

        return true;
    })->andReturn(['status' => 'accepted', 'reason' => 'flow_started']);
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }
})->with(['personal', 'temporary', 'expired']);

test('enrollment history generates a new password only when explicitly selected', function (bool $generateNewPassword): void {
    Queue::fake(SendEnrollmentNotice::class);
    setAdminPanel();
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    $password = $lead->password;
    $this->post(route('student.login', $school->slug), ['identifier' => $lead->email, 'password' => 'CurrentPassword123']);
    Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
        ->mountTableAction('resend', $enrollment)
        ->assertTableActionDataSet(['generate_new_password' => false, 'channels' => ['email', 'chait']])
        ->setTableActionData(['generate_new_password' => $generateNewPassword, 'channels' => ['email']])
        ->callMountedTableAction()->assertHasNoErrors()->assertNotified('Matrícula atualizada');

    expect($lead->fresh()->password === $password)->toBe(! $generateNewPassword);
    expect($lead->fresh()->must_change_password)->toBe($generateNewPassword);
    Auth::forgetGuards();
    if ($generateNewPassword) {
        $this->get(route('student.courses', $school->slug))->assertRedirect(route('student.login', $school->slug));
    } else {
        $this->get(route('student.courses', $school->slug))->assertOk();
    }
    Queue::assertPushed(SendEnrollmentNotice::class, 1);
})->with([false, true]);

test('queued messages never deliver expired or replaced temporary passwords', function (string $change): void {
    Queue::fake(SendEnrollmentNotice::class);
    [$school, $admin, $course, $enrollment, $lead] = leadAccessContext();
    app(EnrollmentWriter::class)->resendAccess($admin, $enrollment, ['email', 'chait'], generateNewPassword: true);
    if ($change === 'expired') {
        $this->travel(24)->hours();
    } else {
        $lead->forceFill(['password' => Hash::make('abcdef'), 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
    }
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail', 'sendChait');
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }
    expect($enrollment->fresh()->delivery['email']['status'])->toBe('skipped');
    expect($enrollment->fresh()->delivery['chait']['status'])->toBe('skipped');
})->with(['expired', 'replaced']);
