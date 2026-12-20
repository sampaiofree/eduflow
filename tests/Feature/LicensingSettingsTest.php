<?php

use App\Filament\Resources\Schools\Pages\EditSchool;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\LicensingSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('the module and all new operations are disabled by default', function (): void {
    $school = School::factory()->create();
    $settings = app(LicensingSettings::class);

    expect($school->refresh()->licensing_producer_enabled)->toBeFalse()
        ->and($settings->enabled())->toBeFalse()
        ->and($settings->producerEnabled($school))->toBeFalse()
        ->and($settings->allowsNewSales($school))->toBeFalse()
        ->and($settings->allowsImports($school))->toBeFalse()
        ->and($settings->allowsNewLicensedEnrollments())->toBeFalse();
});

test('licensing operation switches are independent and the global switch closes all new operations', function (): void {
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    $other = School::factory()->create();
    $inactive = School::factory()->create(['licensing_producer_enabled' => true, 'status' => 'inactive']);
    $settings = app(LicensingSettings::class);
    config(['eduflow.licensing.enabled' => true]);

    expect($settings->producerEnabled($producer))->toBeTrue()
        ->and($settings->allowsNewSales($producer))->toBeFalse()
        ->and($settings->allowsImports($producer))->toBeFalse()
        ->and($settings->allowsNewLicensedEnrollments())->toBeFalse();

    config(['eduflow.licensing.sales_enabled' => true]);
    expect($settings->allowsNewSales($producer))->toBeTrue()
        ->and($settings->allowsNewSales($other))->toBeFalse()
        ->and($settings->allowsNewSales($inactive))->toBeFalse()
        ->and($settings->allowsImports($producer))->toBeFalse()
        ->and($settings->allowsNewLicensedEnrollments())->toBeFalse();

    config(['eduflow.licensing.sales_enabled' => false, 'eduflow.licensing.imports_enabled' => true]);
    expect($settings->allowsNewSales($producer))->toBeFalse()
        ->and($settings->allowsImports($producer))->toBeTrue()
        ->and($settings->allowsImports($other))->toBeFalse()
        ->and($settings->allowsImports($inactive))->toBeFalse()
        ->and($settings->allowsNewLicensedEnrollments())->toBeFalse();

    config(['eduflow.licensing.imports_enabled' => false, 'eduflow.licensing.enrollments_enabled' => true]);
    expect($settings->allowsNewLicensedEnrollments())->toBeTrue()
        ->and($settings->allowsNewSales($producer))->toBeFalse()
        ->and($settings->allowsImports($producer))->toBeFalse();

    config(['eduflow.licensing.enabled' => false, 'eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.imports_enabled' => true]);
    expect($settings->producerEnabled($producer))->toBeFalse()
        ->and($settings->allowsNewSales($producer))->toBeFalse()
        ->and($settings->allowsImports($producer))->toBeFalse()
        ->and($settings->allowsNewLicensedEnrollments())->toBeFalse()
        ->and($producer->refresh()->licensing_producer_enabled)->toBeTrue();
});

test('an active superadministrator can enable and disable only the selected pilot school', function (): void {
    config(['eduflow.licensing.enabled' => true]);
    [$school, $other] = School::factory()->count(2)->create();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $this->withSession(['school_context_id' => $school->id]);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertActionVisible('licensingProducer')
        ->callAction('licensingProducer', data: ['enabled' => true])
        ->assertHasNoActionErrors();
    expect($school->refresh()->licensing_producer_enabled)->toBeTrue()
        ->and($other->refresh()->licensing_producer_enabled)->toBeFalse();

    Livewire::test(EditSchool::class, ['record' => $other->id])->assertActionHidden('licensingProducer');
    expect(fn () => app(LicensingSettings::class)->setProducerEnabled($other, true))->toThrow(AuthorizationException::class);

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->callAction('licensingProducer', data: ['enabled' => false])
        ->assertHasNoActionErrors();
    expect($school->refresh()->licensing_producer_enabled)->toBeFalse();
});

test('school administrators cannot enable licensing through the normal school editor or direct service', function (): void {
    config(['eduflow.licensing.enabled' => true]);
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])
        ->assertActionHidden('licensingProducer')
        ->set('data.licensing_producer_enabled', true)
        ->call('save')->assertHasNoFormErrors();

    expect(fn () => app(LicensingSettings::class)->setProducerEnabled($school, true))->toThrow(AuthorizationException::class);
    expect($school->refresh()->licensing_producer_enabled)->toBeFalse()
        ->and($admin->refresh()->is_superadmin)->toBeFalse();
});

test('the disabled module hides licensing controls even from the superadministrator', function (): void {
    $school = School::factory()->create();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    setAdminPanel();

    Livewire::test(EditSchool::class, ['record' => $school->id])->assertActionHidden('licensingProducer');
    $this->get(route('filament.admin.resources.courses.index'))->assertOk()
        ->assertDontSeeText('Licenciados')->assertDontSeeText('Minhas licenças');
    expect(fn () => app(LicensingSettings::class)->setProducerEnabled($school, true))->toThrow(AuthorizationException::class);
    expect($school->refresh()->licensing_producer_enabled)->toBeFalse();
});

test('inactive administrators and inactive schools cannot enable a producer', function (): void {
    config(['eduflow.licensing.enabled' => true]);
    $school = School::factory()->create();
    $inactive = User::factory()->create(['is_superadmin' => true, 'status' => 'inactive']);
    $active = User::factory()->create(['is_superadmin' => true]);

    expect(Gate::forUser($inactive)->allows('manageLicensingProducer', $school))->toBeFalse();
    $school->update(['status' => 'inactive']);
    expect(Gate::forUser($active)->allows('manageLicensingProducer', $school))->toBeFalse();
});

test('the additive migration preserves existing schools courses enrollments plans and payment mappings', function (): void {
    $enrollment = Enrollment::factory()->create();
    $mapping = PaymentOfferMapping::factory()->create(['plan_id' => $enrollment->plan_id]);
    $migration = require database_path('migrations/2026_12_19_211210_add_licensing_producer_enabled_to_schools_table.php');
    $migration->down();

    $legacy = [];
    foreach (['schools', 'courses', 'enrollments', 'plans', 'payment_offer_mappings'] as $table) {
        $legacy[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    }

    $migration->up();

    expect(DB::table('schools')->where('licensing_producer_enabled', true)->count())->toBe(0);
    foreach ($legacy as $table => $rows) {
        $current = DB::table($table)->orderBy('id')->get()->map(function (object $row): array {
            $data = (array) $row;
            unset($data['licensing_producer_enabled']);

            return $data;
        })->all();
        expect($current)->toBe($rows);
    }
    expect(Enrollment::findOrFail($enrollment->id)->plan_id)->toBe($mapping->plan_id)
        ->and(Course::findOrFail($enrollment->course_id)->school_id)->toBe($enrollment->school_id)
        ->and(Plan::findOrFail($mapping->plan_id)->course_id)->toBe($enrollment->course_id);
});
