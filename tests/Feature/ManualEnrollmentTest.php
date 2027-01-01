<?php

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\RelationManagers\EnrollmentsRelationManager;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\IssuedCertificate;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\ChaitMessage;
use App\Services\EnrollmentWriter;
use App\Services\SchoolIntegrationConnections;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function manualEnrollmentContext(): array
{
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published']);
    $plan = Plan::factory()->active()->create(['course_id' => $course->id]);
    test()->actingAs($admin);

    return [$school, $admin, $course, $plan, [
        'name' => 'Maria Silva', 'email' => 'Maria@example.test', 'whatsapp' => '(27) 99999-9999',
        'course_id' => $course->id, 'plan_id' => $plan->id,
    ]];
}

test('the panel enrolls a new student and displays the record in the contact history', function (): void {
    Queue::fake();
    setAdminPanel();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    Course::factory()->for($school)->create(['status' => 'published']);
    Livewire::test(ListLeads::class)->mountTableAction('enroll')
        ->assertSchemaStateSet(['course_id' => $course->id, 'plan_id' => $plan->id])
        ->fillForm(array_intersect_key($input, array_flip(['name', 'email', 'whatsapp'])))->callMountedAction()
        ->assertHasNoActionErrors()->assertDispatched('student-access-ready');
    $lead = Lead::sole();
    $enrollment = Enrollment::sole();

    expect($lead->email)->toBe('maria@example.test')
        ->and($lead->school_id)->toBe($school->id)
        ->and($lead->must_change_password)->toBeFalse()
        ->and($lead->temporary_password_expires_at)->toBeNull()
        ->and($lead->consent_recorded_at)->toBeNull()
        ->and($lead->commercial_contact_allowed)->toBeFalse()
        ->and($enrollment->plan_id)->toBe($plan->id);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
    $this->get(route('filament.admin.resources.leads.view', $lead))->assertOk()->assertSee($lead->name);
    Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
        ->assertCanSeeTableRecords([$enrollment])->assertSee('Matrículas')
        ->callTableAction('revoke', $enrollment);
    expect($enrollment->refresh()->status)->toBe('revoked');
});

test('manual enrollment reuses captured identity and rejects conflicts and duplicates', function (): void {
    Queue::fake();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    $captured = Lead::create([
        'school_id' => $school->id, 'name' => 'Nome na captação', 'whatsapp_normalized' => '5527999999999',
        'commercial_contact_allowed' => true, 'consent_recorded_at' => now(), 'notice_version' => 'referencia',
    ]);
    $service = app(EnrollmentWriter::class);
    $enrollment = $service->create($admin, $input);
    expect($enrollment->lead_id)->toBe($captured->id)
        ->and($captured->refresh()->commercial_contact_allowed)->toBeTrue()
        ->and($captured->notice_version)->toBe('referencia');
    $passwordHash = $captured->password;
    expect(fn () => $service->create($admin, $input))->toThrow(ValidationException::class);
    expect(fn () => $service->create($admin, array_replace($input, ['email' => 'outra@example.test'])))->toThrow(ValidationException::class);
    expect($captured->refresh()->password)->toBe($passwordHash);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('administrators cannot enroll students in courses from another school', function (): void {
    Queue::fake();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    $outside = Plan::factory()->active()->create(['course_id' => Course::factory()->create(['status' => 'published'])->id]);
    expect(fn () => app(EnrollmentWriter::class)->create($admin, array_replace($input, [
        'course_id' => $outside->course_id, 'plan_id' => $outside->id,
    ])))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
});

test('the first enrollment sends the same credential independently and later enrollments preserve the password', function (): void {
    Queue::fake();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    $school->forceFill(['smtp_enabled' => true, 'chait_enabled' => true])->save();
    $service = app(EnrollmentWriter::class);
    [$first, $visiblePassword] = $service->createWithAccess($admin, $input);
    expect($visiblePassword)->toBeNull();
    $nextPlan = Plan::factory()->active()->create(['course_id' => $course->id]);
    $hash = $first->lead->password;
    $second = $service->create($admin, array_replace($input, ['plan_id' => $nextPlan->id]));

    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $initial = null;
    $connections->shouldReceive('sendEmail')->twice()->andReturnUsing(function (School $sender, string $email, string $subject, string $body, string $html) use (&$initial, &$initialHtml): void {
        if (preg_match('/Senha: (\S+)/', $body, $matches)) {
            $initial = $matches[1];
            $initialHtml = $html;

            throw new RuntimeException;
        }
    });
    $messages = [];
    $connections->shouldReceive('sendChait')->twice()->andReturnUsing(function (School $sender, array $payload) use (&$messages): void {
        $messages[] = $payload;
    });
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }

    expect($initial)->toMatch('/\A[a-zA-Z0-9]{16}\z/')
        ->and(Hash::check($initial, $hash))->toBeTrue()
        ->and($second->lead->password)->toBe($hash)
        ->and($first->refresh()->delivery['email']['status'])->toBe('failed')
        ->and($first->delivery['chait']['status'])->toBe('accepted');
    expect($initialHtml)->toContain($initial)->not->toContain('temporária', '24 horas');
    expect($messages[0])->toMatchArray(['event' => 'student.enrolled', 'initial_password' => $initial]);
    expect(ChaitMessage::forEvent($messages[0]))->toContain($initial, $messages[0]['login_url'])->not->toContain('temporária', '24 horas');
    expect($messages[1]['event'])->toBe('student.enrollment_added');
    expect($messages[1])->not->toHaveKey('temporary_password')->not->toHaveKey('initial_password');
});

test('changing the generated password before delivery skips both queued credentials', function (): void {
    Queue::fake();
    [$school, $admin, , , $input] = manualEnrollmentContext();
    $school->forceFill(['smtp_enabled' => true, 'chait_enabled' => true])->save();
    $enrollment = app(EnrollmentWriter::class)->create($admin, $input);
    $enrollment->lead->forceFill(['password' => 'AgoraPessoal123'])->save();
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendEmail', 'sendChait');
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
    }
    expect($enrollment->refresh()->delivery['email']['status'])->toBe('skipped')
        ->and($enrollment->delivery['chait']['status'])->toBe('skipped');
});

test('Meus Cursos keeps one course until its last active enrollment is revoked', function (): void {
    Queue::fake();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    $service = app(EnrollmentWriter::class);
    $first = $service->create($admin, $input);
    $otherPlan = Plan::factory()->active()->create(['course_id' => $course->id]);
    $second = $service->create($admin, array_replace($input, ['plan_id' => $otherPlan->id]));
    $first->lead->forceFill([
        'password' => Hash::make('DefinitivaSenha1'), 'must_change_password' => false, 'temporary_password_expires_at' => null,
    ])->save();
    $this->post(route('student.login', $school->slug), ['identifier' => $input['email'], 'password' => 'DefinitivaSenha1'])
        ->assertRedirect(route('student.courses', $school->slug));
    $url = route('student.courses', $school->slug);
    $this->get($url)->assertOk()->assertViewHas('courses', fn ($courses): bool => $courses->modelKeys() === [$course->id]);
    $service->changeStatus($admin, $first, false);
    $this->get($url)->assertSee($course->title);
    $otherPlan->update(['status' => 'inactive']);
    $this->get($url)->assertSee($course->title);
    $service->changeStatus($admin, $second, false);
    $this->get($url)->assertDontSee($course->title);
    $service->changeStatus($admin, $second, true);
    $this->get($url)->assertSee($course->title);
});

test('resending access invalidates both temporary and final passwords', function (): void {
    Queue::fake();
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    $service = app(EnrollmentWriter::class);
    $enrollment = $service->create($admin, $input);
    $lead = $enrollment->lead;
    $original = $lead->password;

    $service->resend($admin, $enrollment, generateNewPassword: true);
    expect($lead->refresh()->password)->not->toBe($original);
    $this->assertTrue($lead->must_change_password);
    Queue::assertPushed(SendEnrollmentNotice::class, 4);

    $lead->forceFill([
        'password' => Hash::make('DefinitivaSenha1'), 'must_change_password' => false, 'temporary_password_expires_at' => null,
    ])->save();
    $service->resend($admin, $enrollment, generateNewPassword: true);
    expect(Hash::check('DefinitivaSenha1', $lead->fresh()->password))->toBeFalse();
    expect($lead->fresh()->must_change_password)->toBeTrue();
    Queue::assertPushed(SendEnrollmentNotice::class, 6);
});

test('dispatch failure preserves the encrypted Chait event for reconciliation', function (): void {
    [$school, $admin, $course, $plan, $input] = manualEnrollmentContext();
    Bus::shouldReceive('dispatch')->twice()->andThrow(new RuntimeException('Queue unavailable'));

    $enrollment = app(EnrollmentWriter::class)->create($admin, $input);

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => 'pending', 'attempts' => 0])->toHaveKey('payload');
    expect($enrollment->delivery['email']['status'])->toBe('failed');
    $this->assertDatabaseCount('enrollments', 1);
});

test('deleting an enrollment requires confirmation and cascades without deleting the student or other enrollments', function (): void {
    setAdminPanel();
    [$school, $admin, $course, $plan] = manualEnrollmentContext();
    $enrollment = Enrollment::factory()->create(['school_id' => $school->id, 'course_id' => $course->id, 'plan_id' => $plan->id]);
    $other = Enrollment::factory()->create(['school_id' => $school->id, 'lead_id' => $enrollment->lead_id]);
    $certificate = IssuedCertificate::factory()->create(['enrollment_id' => $enrollment->id]);
    $purchase = EnrollmentWebhookPurchase::factory()->create(['school_id' => $school->id, 'notice_enrollment_id' => $enrollment->id]);
    $lead = $enrollment->lead;
    $component = Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class]);

    $component->mountTableAction('delete', $enrollment)
        ->assertActionMounted(TestAction::make('delete')->table($enrollment));
    $this->assertModelExists($enrollment);
    $component->callMountedTableAction()->assertNotified('Matrícula excluída');

    $this->assertModelMissing($enrollment);
    $this->assertModelMissing($certificate);
    $this->assertModelMissing($purchase);
    $this->assertModelExists($lead);
    $this->assertModelExists($other);
});

test('an administrator cannot delete an enrollment from another school', function (): void {
    [$school, $admin] = manualEnrollmentContext();
    $outside = Enrollment::factory()->create();

    expect(fn () => app(EnrollmentWriter::class)->delete($admin, $outside))
        ->toThrow(ModelNotFoundException::class);

    $this->assertModelExists($outside);
});
