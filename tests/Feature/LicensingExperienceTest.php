<?php

use App\Filament\Pages\Licensees;
use App\Filament\Pages\MyLicenses;
use App\Filament\Resources\Courses\Pages\ManageLicensing;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\CourseRecordWriter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('manual checkout is limited to licensed courses and renders without a fictional URL', function (): void {
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $school = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $data = ['name' => 'Plano manual', 'price_cents' => 4900, 'status' => 'active', 'checkout_mode' => 'manual', 'delivery_info' => 'Entrega pela escola'];
    expect(fn () => app(CourseRecordWriter::class)->save($course, Plan::class, $data))->toThrow(ValidationException::class);
    $license = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
    CourseLicense::factory()->create(['licensee_school_id' => $school->id, 'course_id' => $course->id, 'school_license_id' => $license->id]);
    grantTestCredits($license, 2);
    $plan = app(CourseRecordWriter::class)->save($course, Plan::class, $data);
    expect($plan->checkout_url)->toBeNull()->and($plan->checkout_mode)->toBe('manual');
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']))->assertOk()->assertSee('Matrícula diretamente com a escola');
    $school->update(['whatsapp' => '5511999999999']);
    $this->get(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']))
        ->assertOk()
        ->assertSee('Solicitar matrícula pelo WhatsApp')
        ->assertSee('https://wa.me/5511999999999?text='.rawurlencode("Olá! Quero me matricular no curso {$course->title} com o plano {$plan->name}. Como faço?"), false);
    $this->get(route('public.checkout', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id]))->assertRedirect(route('public.course', ['school' => $school->slug, 'course' => $course->slug, 'tab' => 'planos']));
});

test('the existing panel shows the distinct producer and licensee views in the correct school context', function (): void {
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    $licensee = School::factory()->create();
    $course = Course::factory()->for($producer)->create(['title' => 'Curso de origem']);
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id, 'headline' => 'Oferta de teste']);
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $licensee->id]);
    grantTestCredits($license, 5);
    $user = User::factory()->hasAttached([$producer, $licensee])->create();
    $this->actingAs($user)->withSession(['school_context_id' => $producer->id]);
    setAdminPanel();
    Livewire::test(Licensees::class)->assertOk()->assertSee($licensee->name)->call('viewEntries', $license->id)->assertSee('Concessão');
    Livewire::test(ManageLicensing::class, ['record' => $course->id])->assertOk()->assertSee('Conteúdo');
    $derived = Course::factory()->for($licensee)->create();
    CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $licensee->id, 'course_id' => $derived->id]);
    $this->get(route('preview.course', $derived))->assertNotFound();
    $this->get(route('filament.admin.pages.my-licenses'))->assertForbidden();
    $this->withSession(['school_context_id' => $licensee->id]);
    Livewire::test(MyLicenses::class)->assertOk()->assertSee('5 créditos')->call('viewEntries', $license->id)->assertSee('Concessão');
    $this->get(route('filament.admin.pages.licensees'))->assertForbidden();
});
