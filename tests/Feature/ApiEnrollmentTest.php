<?php

use App\Filament\Resources\Schools\Pages\ManageIntegrations;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWriter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function apiEnrollmentFixture(): array
{
    $school = School::factory()->create();
    $token = 'ef_'.bin2hex(random_bytes(32));
    $school->forceFill(['enrollment_api_token_hash' => hash('sha256', $token)])->save();
    $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published']);
    $plan = Plan::factory()->active()->create(['course_id' => $course->id]);

    return [$school, $course, $plan, $token, [
        'name' => 'Maria Silva', 'email' => 'Maria@example.test', 'whatsapp' => '(27) 99999-9999',
        'course_id' => $course->id, 'plan_id' => $plan->id, 'source' => 'gateway', 'external_reference' => 'VENDA-123',
    ]];
}

test('a purchase registers access once and can later be revoked from the panel', function (): void {
    Queue::fake();
    [$school, $course, $plan, $token, $input] = apiEnrollmentFixture();
    $endpoint = route('api.enrollments.store');
    $created = $this->withToken($token)->postJson($endpoint, $input)->assertCreated()->assertJsonPath('created', true);
    $id = $created->json('enrollment_id');
    $record = Enrollment::findOrFail($id);
    $lead = $record->lead;
    $password = $lead->password;
    expect($lead->must_change_password)->toBeTrue()->and($lead->email)->toBe('maria@example.test');
    $this->withToken($token)->postJson($endpoint, array_replace($input, ['email' => 'maria@example.test', 'whatsapp' => '+5527999999999']))
        ->assertOk()->assertExactJson(['enrollment_id' => $id, 'lead_id' => $lead->id, 'status' => 'active', 'created' => false]);
    expect($lead->refresh()->password)->toBe($password);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);

    $lead->forceFill(['password' => Hash::make('DefinitivaSenha123'), 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
    $this->post(route('student.login.submit', $school->slug), ['identifier' => $lead->email, 'password' => 'DefinitivaSenha123'])
        ->assertRedirect(route('student.courses', $school->slug));
    $courses = route('student.courses', $school->slug);
    $this->get($courses)->assertSee($course->title);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin, 'web');
    app(EnrollmentWriter::class)->changeStatus($admin, $record, false);
    $this->get($courses)->assertDontSee($course->title);
    $plan->update(['status' => 'inactive']);
    $this->withToken($token)->postJson($endpoint, $input)->assertOk()
        ->assertJsonPath('status', 'revoked')->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('the API rejects conflicting references, foreign plans and reserved origins', function (): void {
    Queue::fake();
    [$school, $course, $plan, $token, $input] = apiEnrollmentFixture();
    [$otherSchool, $otherCourse, $otherPlan, $otherToken, $otherInput] = apiEnrollmentFixture();
    $url = route('api.enrollments.store');
    $this->postJson($url, $input)->assertUnauthorized();
    $this->withToken($token)->postJson($url, $otherInput + ['school_id' => $otherSchool->id])->assertNotFound();
    $this->withToken($token)->postJson($url, array_replace($input, ['source' => 'manual']))
        ->assertUnprocessable()->assertJsonValidationErrors('source');
    $this->withToken($token)->postJson($url, $input)->assertCreated();
    $this->withToken($token)->postJson($url, array_replace($input, ['email' => 'outra@example.test']))->assertConflict();
    $this->withToken($otherToken)->postJson($url, $otherInput)->assertCreated();
    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 4);
});

test('the school rate limit is separate from credentials and rotates without exposing stored tokens', function (): void {
    [$school, $course, $plan, $token, $input] = apiEnrollmentFixture();
    $admin = User::factory()->hasAttached($school)->create();
    setAdminPanel();
    $this->actingAs($admin);
    RateLimiter::increment('enrollment-api:school:'.$school->id, 60, 60);
    $url = route('api.enrollments.store');
    $this->withToken($token)->postJson($url, $input)->assertTooManyRequests();
    $newToken = null;
    $page = Livewire::test(ManageIntegrations::class, ['record' => $school->id])
        ->callAction('rotateEnrollmentToken')
        ->assertDispatched('enrollment-token-generated', function (string $event, array $parameters) use (&$newToken): bool {
            $newToken = $parameters['token'];

            return preg_match('/\Aef_[0-9a-f]{64}\z/', $newToken) === 1;
        });
    expect($school->refresh()->enrollment_api_token_hash)->toBe(hash('sha256', $newToken))
        ->and($school->toArray())->not->toHaveKey('enrollment_api_token_hash');
    $this->withToken($token)->postJson($url, $input)->assertUnauthorized();
    $this->withToken($newToken)->postJson($url, $input)->assertTooManyRequests();
    $page->callAction('revokeEnrollmentToken')->assertDispatched('enrollment-token-cleared');
    $this->withToken($newToken)->postJson($url, $input)->assertUnauthorized();
});
