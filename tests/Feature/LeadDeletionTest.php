<?php

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Jobs\DeleteLeadCertificateFiles;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\IssuedCertificate;
use App\Models\Lead;
use App\Models\School;
use App\Models\User;
use App\Services\LeadDeletion;
use App\Services\SchoolStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function deletionContext(): array
{
    $enrollment = Enrollment::factory()->create();
    $admin = User::factory()->hasAttached(School::findOrFail($enrollment->school_id))->create();
    test()->actingAs($admin)->withSession(['school_context_id' => $enrollment->school_id]);
    setAdminPanel();

    return [$enrollment, $enrollment->lead, $admin];
}

test('lead deletion requires the exact confirmation keyword', function (?string $word): void {
    [$enrollment, $lead] = deletionContext();
    Livewire::test(ListLeads::class)->callTableAction('delete', $lead, data: ['confirmation' => $word])->assertHasActionErrors();
    $this->assertModelExists($lead);
    $this->assertModelExists($enrollment);
})->with([null, 'excluir', 'OUTRO']);

test('individual confirmed deletion removes the student and related records across courses only in its school', function (): void {
    [$enrollment, $lead] = deletionContext();
    $other = Enrollment::factory()->create();
    $second = Enrollment::factory()->create(['school_id' => $lead->school_id, 'lead_id' => $lead->id]);
    $certificate = IssuedCertificate::factory()->create(['enrollment_id' => $enrollment->id]);
    $purchase = EnrollmentWebhookPurchase::factory()->create(['school_id' => $lead->school_id, 'notice_enrollment_id' => $enrollment->id]);
    $pending = EnrollmentWebhookPurchase::factory()->create(['school_id' => $lead->school_id, 'data' => ['whatsapp' => $lead->whatsapp_normalized]]);
    DB::table('lead_course_interests')->insert(['school_id' => $lead->school_id, 'lead_id' => $lead->id, 'course_id' => $enrollment->course_id]);
    DB::table('lead_access_tokens')->insert(['school_id' => $lead->school_id, 'lead_id' => $lead->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]);
    Livewire::test(ListLeads::class)->filterTable('course', $enrollment->course_id)
        ->callTableAction('delete', $lead, data: ['confirmation' => 'EXCLUIR'])->assertHasNoActionErrors()->assertNotified('Cadastro excluído');
    foreach ([$lead, $enrollment, $second, $certificate, $purchase, $pending] as $record) {
        $this->assertModelMissing($record);
    }
    $this->assertDatabaseMissing('lead_access_tokens', ['lead_id' => $lead->id]);
    $this->assertDatabaseMissing('lead_course_interests', ['lead_id' => $lead->id]);
    $this->assertModelExists($other);
    $this->assertModelExists($other->lead);
});

test('cancelling deletion leaves the student intact', function (): void {
    [$enrollment, $lead] = deletionContext();
    Livewire::test(ListLeads::class)->mountTableAction('delete', $lead)->unmountAction();
    $this->assertModelExists($lead);
});

test('deletion is rejected after permission is lost or for another school', function (): void {
    [$enrollment, $lead, $admin] = deletionContext();
    $outside = Enrollment::factory()->create()->lead;
    expect(fn () => app(LeadDeletion::class)->delete($outside))->toThrow(AuthorizationException::class);
    $admin->schools()->detach();
    expect(fn () => app(LeadDeletion::class)->delete($lead))->toThrow(AuthorizationException::class);
    $this->assertModelExists($lead);
    $this->assertModelExists($outside);
});

test('certificate file cleanup deletes only the specified files and detects storage changes', function (): void {
    fakeSchoolStorage();
    [$enrollment, $lead] = deletionContext();
    $storage = app(SchoolStorage::class);
    $settings = $storage->requireSettings($lead->school_id);
    $path = 'schools/'.$lead->school_id.'/courses/'.$enrollment->course_id.'/certificate-issuance/issued/front.enc';
    $disk = $storage->disk($settings);
    $disk->put($path, 'certificate');
    $disk->put('keep.enc', 'shared');
    $job = new DeleteLeadCertificateFiles($lead->school_id, $settings->version, [$path]);
    $job->handle($storage);
    $job->handle($storage);
    $disk->assertMissing($path);
    $disk->assertExists('keep.enc');
    $job->storageVersion++;
    expect(fn () => $job->handle($storage))->toThrow(RuntimeException::class);
});

test('a certificate outside its course prevents deletion without removing any records', function (): void {
    [$enrollment, $lead] = deletionContext();
    $certificate = IssuedCertificate::factory()->create(['enrollment_id' => $enrollment->id, 'front_image_path' => 'schools/999/courses/999/certificate-issuance/issued/front.enc']);
    expect(fn () => app(LeadDeletion::class)->delete($lead))->toThrow(HttpException::class);
    $this->assertModelExists($lead);
    $this->assertModelExists($enrollment);
    $this->assertModelExists($certificate);
});

test('a free lead can be deleted without touching other registrations', function (): void {
    [$enrollment, $lead] = deletionContext();
    $free = Lead::create(['school_id' => $lead->school_id, 'name' => 'Lead gratuito', 'whatsapp_normalized' => '11999999999', 'commercial_contact_allowed' => false]);
    app(LeadDeletion::class)->delete($free);
    $this->assertModelMissing($free);
    $this->assertModelExists($lead);
});
