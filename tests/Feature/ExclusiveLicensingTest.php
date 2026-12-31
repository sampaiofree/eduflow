<?php

use App\Filament\Pages\MyLicenses;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ManageLicensing;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Jobs\CopyLicensedCourse;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Content;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LicensingOffer;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\CourseDuplication;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\EnrollmentWriter;
use App\Services\LicenseBalance;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\LicensingSettings;
use App\Services\SchoolCapabilities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true]);
});

test('administrator list displays official school access for active superadministrators', function (string $officialName): void {
    $official = School::factory()->create(['name' => $officialName]);
    $partner = School::factory()->create(['name' => 'Escola Parceira']);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $superadmin = User::factory()->create(['is_superadmin' => true]);
    $admin = User::factory()->hasAttached($partner)->create();
    $inactive = User::factory()->create(['is_superadmin' => true, 'status' => 'inactive']);
    $this->actingAs($superadmin);
    setAdminPanel();

    Livewire::test(ListUsers::class)->assertOk()
        ->assertTableColumnStateSet('schools.name', [$officialName.' · Oficial', 'Todas as escolas'], $superadmin)
        ->assertTableColumnStateSet('schools.name', ['Escola Parceira'], $admin)
        ->assertTableColumnStateSet('schools.name', null, $inactive);
    $this->get(route('filament.admin.resources.users.index'))->assertOk()->assertSee($officialName.' · Oficial');
    expect($superadmin->schools()->exists())->toBeFalse();
})->with(['EduFlow', 'CR Cursos']);

test('one official school is registered explicitly and cannot be replaced', function (): void {
    $official = School::factory()->create();
    $other = School::factory()->create();
    $capabilities = app(SchoolCapabilities::class);

    $capabilities->registerOfficial($official);
    expect($capabilities->officialSchoolId())->toBeNull();
    $capabilities->registerOfficial($official, true);
    $capabilities->registerOfficial($official, true);

    expect(fn () => $capabilities->registerOfficial($other, true))->toThrow(ValidationException::class);
    expect($capabilities->officialSchoolId())->toBe($official->id);
    expect($other->operating_mode)->toBe('licensed');
});

test('only the official context can create originals and enable a producer even with flags disabled', function (): void {
    $official = School::factory()->create();
    $partner = School::factory()->create();
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $actor = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($actor)->withSession(['school_context_id' => $partner->id]);

    $partner->forceFill(['licensing_producer_enabled' => true])->save();
    expect(Gate::allows('create', Course::class))->toBeFalse()
        ->and(app(LicensingSettings::class)->producerEnabled($partner))->toBeFalse()
        ->and(Gate::allows('manageLicensingProducer', $partner))->toBeFalse();

    config(['eduflow.licensing.enabled' => false]);
    expect(Gate::allows('create', Course::class))->toBeFalse();

    session(['school_context_id' => $official->id]);
    expect(Gate::allows('create', Course::class))->toBeTrue();
});

test('the empty partner catalog uses the official offer and the original course stays in draft', function (): void {
    config(['eduflow.licensing.sales_enabled' => true]);
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $partner = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $actor = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($actor)->withSession(['school_context_id' => $official->id]);
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $writer = app(LicensingOfferWriter::class);
    $offer = $writer->save($source, ['headline' => 'Oferta oficial disponível', 'selection_mode' => 'all']);
    $writer->savePackage($offer, ['label' => 'Gratuito', 'quantity' => 5, 'price_cents' => 0, 'is_free' => true, 'enabled' => true]);
    $writer->publish($offer, true);
    $this->get(route('licensing.show', $offer->public_key))->assertOk();
    $this->get(route('public.course', [$official->slug, $source->slug]))->assertNotFound();

    $this->withSession(['school_context_id' => $partner->id]);
    setAdminPanel();
    Livewire::test(MyLicenses::class)->assertOk()
        ->assertSee('Escolha um curso do EduFlow para começar')->assertSee('Oferta oficial disponível');
    $this->get(route('filament.admin.resources.courses.create'))->assertForbidden();
    expect(fn () => $writer->save(Course::factory()->for($partner)->create(), ['headline' => 'Outra oferta', 'selection_mode' => 'all']))->toThrow(HttpException::class);

    $source->update(['status' => 'archived']);
    $this->get(route('licensing.show', $offer->public_key))->assertNotFound();
    Livewire::test(MyLicenses::class)->assertSee('Nenhuma oferta de licenciamento está disponível');
});

test('a licensed course needs a paid official item per active plan and rejects removal of the last eligible item', function (): void {
    fakeSchoolStorage();
    config(['eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    Queue::fake([CopyLicensedCourse::class, SendEnrollmentNotice::class]);
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create(['integrations_access' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $actor = User::factory()->hasAttached($partner)->create();
    $this->actingAs($actor);
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    $offer = LicensingOffer::factory()->for($source, 'sourceCourse')->create();
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $official->id, 'licensee_school_id' => $partner->id]);
    grantTestCredits($license, 5);
    $importer = app(LicenseImport::class);
    $first = $importer->prepare($license, 'first');
    expect($importer->prepare($license, 'first'))->toBe($first);
    $importer->run($first);
    $second = $importer->prepare($license, 'intentional-second');
    $importer->run($second);
    expect($second)->not->toBe($first)->and(app(LicenseBalance::class)->balance($license))->toBe(5);
    $course = Course::findOrFail(DB::table('licensing_imports')->find($first)->course_id);
    $licensed = $course->contents()->sole();
    $writer = app(CourseRecordWriter::class);
    $own = $writer->save($course, Content::class, ['type' => 'video', 'title' => 'Complemento', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'access_level' => 'paid', 'status' => 'published']);
    $planA = Plan::factory()->for($course)->active()->create();
    $planB = Plan::factory()->for($course)->active()->create(['name' => 'Plano B']);
    $writer->updateContentPlans($course, [$licensed->id], [$planA->id]);
    $writer->updateContentPlans($course, [$own->id], [$planB->id]);
    $publishing = app(CoursePublishing::class);
    expect(fn () => $publishing->publish($course))->toThrow(ValidationException::class, 'Plano B');
    $writer->updateContentPlans($course, [$licensed->id], [$planB->id]);
    configureSchoolCertificate($course->school);
    $publishing->publish($course);
    expect(fn () => $writer->updateContentPlans($course, [$licensed->id], [$planB->id], true))->toThrow(ValidationException::class, 'Plano B');
    expect($licensed->plans()->pluck('plans.id')->sort()->values()->all())->toBe([$planA->id, $planB->id]);

    $data = ['name' => 'Aluno teste', 'email' => 'student@example.test', 'whatsapp' => '27999990000', 'course_id' => $course->id, 'plan_id' => $planA->id, 'command_id' => 'first-enrollment'];
    $enrollment = app(EnrollmentWriter::class)->create($actor, $data);
    expect(app(LicenseBalance::class)->balance($license))->toBe(4);
    // Simulate inconsistent legacy data to exercise the admission and checkout gates.
    $licensed->plans()->detach($planB->id);
    $this->get(route('public.checkout', [$partner->slug, $course->slug, $planB->id]))->assertNotFound();
    expect(fn () => app(EnrollmentWriter::class)->create($actor, array_replace($data, ['plan_id' => $planB->id, 'command_id' => 'invalid'])))->toThrow(ValidationException::class);
    expect(app(EnrollmentWriter::class)->create($actor, $data)->id)->toBe($enrollment->id);
    expect(app(LicenseBalance::class)->balance($license))->toBe(4);
});

test('legacy original courses retain their data while classification and new origins are guarded', function (): void {
    $official = School::factory()->create();
    $legacy = School::factory()->create();
    $legacy->forceFill(['operating_mode' => null, 'licensing_producer_enabled' => true])->save();
    $course = Course::factory()->for($legacy)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $capabilities = app(SchoolCapabilities::class);
    $capabilities->registerOfficial($official, true);

    expect(fn () => $capabilities->classifyLicensed($legacy, true))->toThrow(ValidationException::class)
        ->and($legacy->fresh()->operating_mode)->toBeNull()
        ->and($course->fresh()->status)->toBe('published')
        ->and($plan->fresh()->course_id)->toBe($course->id)
        ->and(app(LicensingSettings::class)->producerEnabled($legacy))->toBeFalse();

    $this->actingAs(User::factory()->hasAttached($legacy)->create());
    expect(fn () => $capabilities->registerOfficial($legacy, true))->toThrow(HttpException::class)
        ->and(Gate::allows('create', Course::class))->toBeFalse();
});

test('a public licensed sample permits a storefront and staging a first paid plan', function (): void {
    fakeSchoolStorage();
    Queue::fake([CopyLicensedCourse::class]);
    config(['eduflow.licensing.imports_enabled' => true]);
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create(['whatsapp' => '5511999991234', 'whatsapp_verified_at' => now()]);
    $this->actingAs(User::factory()->hasAttached($partner)->create());
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $paidSource = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    $offer = LicensingOffer::factory()->for($source, 'sourceCourse')->create();
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $official->id, 'licensee_school_id' => $partner->id]);
    $importer = app(LicenseImport::class);
    $id = $importer->prepare($license, 'free-storefront');
    $importer->run($id);
    $course = Course::findOrFail(DB::table('licensing_imports')->find($id)->course_id);
    $paid = $course->contents()->where('access_level', 'paid')->sole();
    $sample = $course->contents()->where('access_level', 'public')->sole();
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Content::class, ['status' => 'draft'], $paid);
    $writer->save($course, Content::class, ['status' => 'draft'], $sample);
    $writer->save($course, Content::class, ['type' => 'video', 'title' => 'Amostra própria', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'access_level' => 'public', 'status' => 'published']);
    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class);
    $writer->save($course, Content::class, ['status' => 'published'], $sample);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    expect($course->fresh()->first_published_at)->not->toBeNull();
    $plan = $writer->save($course, Plan::class, ['name' => 'Primeiro plano', 'price_cents' => 4900, 'checkout_mode' => 'manual', 'delivery_info' => 'Matrícula pela escola', 'status' => 'inactive']);
    $writer->updateContentPlans($course, [$paid->id], [$plan->id]);
    $writer->save($course, Content::class, ['status' => 'published'], $paid);
    $writer->save($course, Plan::class, ['status' => 'active'], $plan);
    expect($plan->fresh()->status)->toBe('active')->and($plan->fresh()->checkout_url)->toBeNull();
    $this->artisan('eduflow:licensing-pilot-report')->assertSuccessful();
});

test('two official origins share credits and every enrollment debits all licenses atomically', function (): void {
    fakeSchoolStorage();
    Queue::fake([CopyLicensedCourse::class, SendEnrollmentNotice::class]);
    config(['eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create(['integrations_access' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $actor = User::factory()->hasAttached($partner)->create();
    $this->actingAs($actor);
    $licenses = collect(['Administrativo' => 20, 'Excel' => 5])->map(function (int $credits, string $title) use ($official, $partner): SchoolLicense {
        $source = Course::factory()->for($official)->create(['title' => $title]);
        Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
        $offer = LicensingOffer::factory()->for($source, 'sourceCourse')->create(['headline' => $title]);
        $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $official->id, 'licensee_school_id' => $partner->id]);
        grantTestCredits($license, $credits);

        return $license;
    });
    $administrative = $licenses['Administrativo'];
    $excel = $licenses['Excel'];
    $import = app(LicenseImport::class);
    $id = $import->prepare($administrative, 'course-a');
    $import->run($id);
    $a = Course::findOrFail(DB::table('licensing_imports')->find($id)->course_id);
    $b = app(CourseDuplication::class)->duplicate($a);
    $b->forceFill(['requires_commercial_review' => false])->save();
    $id = $import->prepare($excel, 'combo', $b->id, null, true);
    $import->run($id);
    $writer = app(CourseRecordWriter::class);
    $plans = collect([$a, $b])->map(function (Course $course) use ($writer): Plan {
        $plan = Plan::factory()->for($course)->active()->create();
        $writer->updateContentPlans($course, [$course->contents()->orderBy('id')->firstOrFail()->id], [$plan->id]);
        configureSchoolCertificate($course->school);
        app(CoursePublishing::class)->publish($course);

        return $plan;
    });
    $balance = app(LicenseBalance::class);
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([20, 5]);
    $enroll = function (int $i, Course $course, Plan $plan) use ($actor): Enrollment {
        return app(EnrollmentWriter::class)->create($actor, ['name' => 'Aluno '.$i, 'email' => 'student'.$i.'@example.test', 'whatsapp' => '2799999000'.$i, 'course_id' => $course->id, 'plan_id' => $plan->id, 'command_id' => 'enroll-'.$i]);
    };
    $enroll(1, $a, $plans[0]);
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([19, 5]);
    $enroll(2, $b, $plans[1]);
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([18, 4]);
    foreach (range(3, 6) as $i) {
        $enroll($i, $b, $plans[1]);
    }
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([14, 0]);
    expect(fn () => $enroll(7, $b, $plans[1]))->toThrow(ValidationException::class);
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([14, 0]);
    $enroll(8, $a, $plans[0]);
    expect([$balance->balance($administrative), $balance->balance($excel)])->toBe([13, 0])
        ->and($balance->capacity($b))->toBe(0)->and(Enrollment::count())->toBe(7);
    config(['eduflow.licensing.enabled' => false]);
    expect($enroll(1, $a, $plans[0])->id)->toBe(Enrollment::where('command_id', 'enroll-1')->sole()->id);
    expect(fn () => $enroll(9, $a, $plans[0]))->toThrow(ValidationException::class);
    expect(Gate::allows('create', Course::class))->toBeFalse()
        ->and($balance->balance($administrative))->toBe(13);
    $this->artisan('eduflow:reconcile-licensing-credits')->assertSuccessful();

});

test('the full course confirmation creates one import for each explicit intent', function (): void {
    Queue::fake([CopyLicensedCourse::class]);
    config(['eduflow.licensing.imports_enabled' => true]);
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create();
    $this->actingAs(User::factory()->hasAttached($partner)->create());
    $source = Course::factory()->for($official)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $offer = LicensingOffer::factory()->for($source, 'sourceCourse')->create();
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $official->id, 'licensee_school_id' => $partner->id]);
    setAdminPanel();
    $page = Livewire::test(MyLicenses::class);
    $page->callAction('fullImport', arguments: ['id' => $license->id])->assertHasNoActionErrors();
    expect(DB::table('licensing_imports')->count())->toBe(1);
    $page->callAction('fullImport', arguments: ['id' => $license->id])->assertHasNoActionErrors();
    expect(DB::table('licensing_imports')->count())->toBe(2);
    Queue::assertPushed(CopyLicensedCourse::class, 2);
});

test('a form opened in the official school cannot write after the selected context changes', function (): void {
    $official = School::factory()->create();
    $partner = School::factory()->create();
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $actor = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($actor)->withSession(['school_context_id' => $official->id]);
    $course = Course::factory()->for($official)->create(['title' => 'Original']);
    setAdminPanel();
    Livewire::test(EditCourse::class, ['record' => $course->id])->assertOk();

    session(['school_context_id' => $partner->id]);
    expect(fn () => app(CourseRecordWriter::class)->updateCourse($course, ['title' => 'Alteração indevida']))
        ->toThrow(AuthorizationException::class)
        ->and($course->fresh()->title)->toBe('Original');
    $this->get(route('filament.admin.resources.courses.create'))->assertForbidden();
    expect(fn () => app(CourseDuplication::class)->duplicate(Course::factory()->for($partner)->create()))->toThrow(AuthorizationException::class);
});

test('migration rollback is allowed before classification and refuses to remove an established identity', function (): void {
    $legacy = School::factory()->create();
    $legacy->forceFill(['operating_mode' => null])->save();
    $course = Course::factory()->for($legacy)->create();
    $migration = require database_path('migrations/2026_12_20_105314_add_exclusive_licensing_identity.php');
    $migration->down();
    expect(Schema::hasTable('platform_settings'))->toBeFalse();
    $migration->up();
    expect($legacy->fresh()->operating_mode)->toBeNull()
        ->and($course->fresh()->school_id)->toBe($legacy->id);
    app(SchoolCapabilities::class)->registerOfficial($legacy, true);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class)
        ->and(app(SchoolCapabilities::class)->officialSchoolId())->toBe($legacy->id);
});

test('a package can be saved from the licensing form and invalid packages show a notification', function (): void {
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $course = Course::factory()->for($official)->create();
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create();
    setAdminPanel();

    $page = Livewire::test(ManageLicensing::class, ['record' => $course->id]);
    $page->callAction('package', data: ['label' => 'Benefício gratuito', 'quantity' => 5, 'is_free' => true, 'enabled' => true])
        ->assertHasNoActionErrors()->assertNotified('Pacote salvo');
    expect($offer->packages()->sole()->price_cents)->toBe(0);
    $page->callAction('package', data: ['label' => 'Mais créditos', 'quantity' => 20, 'is_free' => false, 'price_cents' => '49,90', 'checkout_url' => 'https://checkout.example.test/credits', 'enabled' => true])
        ->assertHasNoActionErrors()->assertNotified('Pacote salvo');
    expect($offer->packages()->where('is_free', false)->sole()->price_cents)->toBe(4990);

    $page->callAction('package', data: ['label' => 'Outro benefício', 'quantity' => 5, 'is_free' => true, 'enabled' => true])
        ->assertHasActionErrors(['is_free'])->assertNotified('Confira os dados antes de continuar');
    expect($offer->packages()->count())->toBe(2);
});

test('a paid package without checkout displays a validation message in the licensing form', function (): void {
    $official = School::factory()->create(['licensing_producer_enabled' => true]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    $course = Course::factory()->for($official)->create();
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create();
    setAdminPanel();

    $page = Livewire::test(ManageLicensing::class, ['record' => $course->id]);
    $page
        ->callAction('package', data: ['label' => 'Mais créditos', 'quantity' => 20, 'is_free' => false, 'price_cents' => '49,90', 'checkout_url' => null, 'enabled' => true])
        ->assertHasActionErrors(['checkout_url' => 'required'])
        ->assertNotified('Confira os dados antes de continuar');
    $page->unmountAction()
        ->callAction('package', data: ['label' => 'Mais créditos', 'quantity' => 20, 'is_free' => false, 'price_cents' => '0,00', 'checkout_url' => 'https://checkout.example.test/credits', 'enabled' => true])
        ->assertHasActionErrors(['price_cents'])
        ->assertNotified('Confira os dados antes de continuar');
    expect($offer->packages()->exists())->toBeFalse();
});
