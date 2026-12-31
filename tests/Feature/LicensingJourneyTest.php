<?php

use App\Jobs\CopyLicensedCourse;
use App\Jobs\SendEnrollmentNotice;
use App\Jobs\SendLicensingClaim;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\CreditLedger;
use App\Services\EnrollmentWriter;
use App\Services\LicenseActivation;
use App\Services\LicenseBalance;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

test('a new school claims five credits imports a private workbook and cancels an enrollment under the free package policy', function (bool $exclusive, bool $recoverable, int $balance): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    fakeSchoolStorage(false);
    Http::preventStrayRequests();
    Queue::fake([CopyLicensedCourse::class, SendLicensingClaim::class, SendEnrollmentNotice::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $producer = School::factory()->create(['name' => 'Produtora Fictícia', 'licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    SchoolStorageSetting::factory()->for($producer)->create();
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    } else {
        $this->actingAs(User::factory()->hasAttached($producer)->create());
    }
    $source = Course::factory()->for($producer)->create(['title' => 'Administração']);
    $pdf = Content::factory()->for($source)->create(['title' => 'Apostila licenciada', 'access_level' => 'paid', 'material_format' => 'images']);
    ContentPage::factory()->for($pdf)->create();
    $pdf->update(['status' => 'published']);
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($source, [
        'headline' => 'Administração com sua marca', 'selection_mode' => 'all',
        'recovery_policy' => $recoverable ? ['enabled' => true, 'days' => 10, 'limit' => 1, 'free' => true, 'block_certificate' => true] : null,
    ]);
    $package = $writer->savePackage($offer, ['label' => '5 gratuitos', 'quantity' => 5, 'price_cents' => 0, 'is_free' => true, 'enabled' => true]);
    $writer->publish($offer, true);
    auth()->logout();
    $page = $this->get(route('licensing.show', $offer->public_key))->assertOk()->assertSee('5 créditos');
    if ($recoverable) {
        $page->assertDontSee('Créditos de uso único');
    } else {
        $page->assertSee('Créditos de uso único');
    }
    $this->post(route('licensing.free.request', [$offer->public_key, $package->id]), ['name' => 'Escola Fictícia', 'email' => 'school@example.test', 'phone' => '27999990000', 'document' => '52998224725'])->assertRedirect();
    expect(SchoolLicense::count())->toBe(0);
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);
    $this->get(route('licensing.claim.show', $token))->assertOk()->assertSee('Ativar minha licença');
    expect(SchoolLicense::count())->toBe(0);
    $this->post(route('licensing.claim.activate', $token), ['password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123'])->assertRedirect(route('filament.admin.pages.my-licenses'));
    $admin = User::where('email', 'school@example.test')->sole();
    $school = $admin->schools()->sole();
    $license = SchoolLicense::sole();
    expect($admin->is_superadmin)->toBeFalse()->and(app(LicenseBalance::class)->balance($license))->toBe(5)->and($school->storageSetting()->exists())->toBeFalse();
    $importer = app(LicenseImport::class);
    $id = $importer->prepare($license, 'journey-import');
    $importer->run($id);
    expect(DB::table('licensing_imports')->find($id)->failure_code)->toBe('storage_required');
    SchoolStorageSetting::factory()->for($school)->create();
    $importer->run($id);
    $import = DB::table('licensing_imports')->find($id);
    expect($import->state)->toBe('complete')->and(app(LicenseBalance::class)->balance($license))->toBe(5);
    $course = Course::findOrFail($import->course_id);
    $plan = app(CourseRecordWriter::class)->save($course, Plan::class, ['name' => 'Plano manual', 'price_cents' => 4900, 'status' => 'active', 'checkout_mode' => 'manual', 'delivery_info' => 'Acesso concedido pela escola']);
    app(CourseRecordWriter::class)->updateContentPlans($course, $course->contents()->pluck('id')->all(), [$plan->id]);
    configureSchoolCertificate($course->school);
    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class, 'Cadastre o WhatsApp de suporte');
    $school->update(['whatsapp' => '5527999990000']);
    $school->forceFill(['whatsapp_verified_at' => now()])->save();
    $course->refresh();
    app(CoursePublishing::class)->publish($course);
    $data = ['name' => 'Aluno Fictício', 'email' => 'student@example.test', 'whatsapp' => '27999990001', 'plan_id' => $plan->id, 'course_id' => $course->id, 'command_id' => 'journey-enrollment'];
    $enrollments = app(EnrollmentWriter::class);
    expect(Enrollment::count())->toBe(0)->and(app(LicenseBalance::class)->balance($license))->toBe(5);
    $enrollment = $enrollments->create($admin, $data);
    expect(app(LicenseBalance::class)->balance($license))->toBe(4);
    $enrollment->lead->forceFill(['password' => Hash::make('StudentTestPassword123'), 'must_change_password' => false])->save();
    $this->post(route('student.login.submit', $school->slug), ['identifier' => 'student@example.test', 'password' => 'StudentTestPassword123'])->assertRedirect();
    $this->get(route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug, 'tab' => 'apostilas']))->assertOk()->assertSee('Apostila licenciada')->assertDontSee($producer->name);
    $content = $course->contents()->sole();
    $page = $content->pages()->sole();
    $this->get(route('student.study.page', ['studentSchool' => $school->slug, 'course' => $course->slug, 'content' => $content->id, 'page' => $page->id, 'v' => $content->file_version]))->assertOk()->assertHeader('Content-Type', 'image/webp');
    expect(app(CreditLedger::class)->recoveryPreview($enrollment)[0]['eligible'])->toBe($recoverable);
    $enrollments->cancel($admin, $enrollment, 'Solicitação de teste');
    expect(app(LicenseBalance::class)->balance($license))->toBe($balance);
    expect($enrollment->fresh()->status)->toBe('cancelled');
    Queue::assertPushed(SendLicensingClaim::class);
    Queue::assertNotPushed(SendEnrollmentNotice::class);
    Http::assertNothingSent();
})->with(['legacy with recovery' => [false, true, 5], 'exclusive pilot with recovery' => [true, true, 5], 'single use by default' => [true, false, 4]]);
