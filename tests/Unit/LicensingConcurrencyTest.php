<?php

use App\Jobs\CopyLicensedCourse;
use App\Jobs\SendEnrollmentNotice;
use App\Jobs\SendLicensingClaim;
use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\CertificateIssuer;
use App\Services\CourseFiles;
use App\Services\CourseRecordWriter;
use App\Services\CreditLedger;
use App\Services\EnrollmentWriter;
use App\Services\LicenseActivation;
use App\Services\LicenseBalance;
use App\Services\LicenseImport;
use App\Services\LicensingPaymentEvents;
use App\Services\SchoolCapabilities;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    if (getenv('EDUFLOW_LICENSING_CONCURRENCY_TESTS') !== '1' || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'eduflow_licensing_test' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requer banco local dedicado eduflow_licensing_test e processos PHP independentes.');
    }
    Artisan::call('migrate:fresh', ['--force' => true]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.enrollments_enabled' => true, 'eduflow.licensing.imports_enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    Http::preventStrayRequests();
    Queue::fake([SendEnrollmentNotice::class, SendLicensingClaim::class, CopyLicensedCourse::class]);
});

/** @param list<Closure> $operations */
function raceLicensingOperations(array $operations, ?int $lockSchool = null, int $firstWorker = 0): array
{
    DB::disconnect();
    $workers = [];
    foreach ($operations as $index => $operation) {
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();
        if ($pid === 0) {
            fclose($sockets[0]);
            DB::purge();
            $holdsLock = $lockSchool !== null && $index === $firstWorker;
            if ($holdsLock) {
                DB::beginTransaction();
                School::lockForUpdate()->findOrFail($lockSchool);
            }
            fwrite($sockets[1], 'R');
            fread($sockets[1], 1);
            try {
                $result = ['ok' => true, 'value' => $operation()];
                if ($holdsLock) {
                    DB::commit();
                }
            } catch (Throwable $error) {
                if ($holdsLock && DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                $result = ['ok' => false, 'type' => $error::class];
            }
            fwrite($sockets[1], json_encode($result, JSON_THROW_ON_ERROR)."\n");
            fclose($sockets[1]);
            DB::disconnect();
            exit(0);
        }
        if ($pid < 0) {
            throw new RuntimeException('Não foi possível iniciar processo concorrente.');
        }
        fclose($sockets[1]);
        stream_set_timeout($sockets[0], 30);
        $workers[] = [$pid, $sockets[0]];
    }
    foreach ($workers as [$pid, $socket]) {
        if (fread($socket, 1) !== 'R') {
            throw new RuntimeException('O processo não alcançou a barreira.');
        }
    }
    foreach ($workers as [$pid, $socket]) {
        fwrite($socket, 'G');
    }
    $results = [];
    foreach ($workers as [$pid, $socket]) {
        $line = fgets($socket);
        fclose($socket);
        pcntl_waitpid($pid, $status);
        if (! $line || ! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
            throw new RuntimeException('O processo concorrente não retornou.');
        }
        $results[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }
    DB::purge();

    return $results;
}

function pilotConcurrentLicense(Course $course, Plan $plan, School $producer): SchoolLicense
{
    $source = Course::factory()->for($producer)->create();
    $original = Content::factory()->for($source)->freeVideo()->create(['access_level' => 'paid']);
    $offer = LicensingOffer::factory()->for($source, 'sourceCourse')->create();
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $course->school_id]);
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $course->school_id, 'course_id' => $course->id]);
    $copy = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'paid']);
    $copy->plans()->attach($plan->id, ['school_id' => $course->school_id, 'course_id' => $course->id]);
    DB::table('licensed_contents')->insert(['course_license_id' => $link->id, 'course_id' => $course->id, 'content_id' => $copy->id, 'source_key' => 'content-'.$original->id, 'source_revision' => hash('sha256', 'original'), 'free_ceiling' => 'paid', 'imported_at' => now()]);

    return $license;
}

test('concurrent official registrations preserve the first school identity', function (): void {
    config(['eduflow.licensing.legacy_test_mode' => false]);
    $schools = School::factory()->count(2)->create();
    $results = raceLicensingOperations($schools->map(fn (School $school): Closure => function () use ($school): int {
        app(SchoolCapabilities::class)->registerOfficial($school, true);

        return $school->id;
    })->all());
    expect(collect($results)->where('ok', true)->count())->toBe(1)
        ->and(app(SchoolCapabilities::class)->officialSchoolId())->toBe(collect($results)->firstWhere('ok', true)['value']);
});

test('two concurrent API enrollments compete for the last credit under real row locks', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    $tokenHash = hash('sha256', 'synthetic-api-token');
    $school = School::factory()->create(['enrollment_api_token_hash' => $tokenHash]);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    if ($exclusive) {
        $producer = School::factory()->create(['licensing_producer_enabled' => true]);
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        $license = pilotConcurrentLicense($course, $plan, $producer);
    } else {
        $license = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
        CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $school->id, 'course_id' => $course->id]);
    }
    grantTestCredits($license, 1);
    $inputs = array_map(fn ($index): array => ['name' => 'Aluno '.$index, 'email' => 'student'.$index.'@example.test', 'whatsapp' => '2799999000'.$index, 'course_id' => $course->id, 'plan_id' => $plan->id, 'source' => 'synthetic-api', 'external_reference' => 'purchase-'.$index], [1, 2]);
    $results = raceLicensingOperations(array_map(fn (array $input): Closure => fn (): int => app(EnrollmentWriter::class)->createFromApi(School::findOrFail($school->id), $tokenHash, $input)[0]->id, $inputs));
    expect(collect($results)->where('ok', true)->count())->toBe(1)->and(Enrollment::count())->toBe(1)->and(DB::table('license_credit_uses')->count())->toBe(1)->and(app(LicenseBalance::class)->balance($license))->toBe(0);
    $winner = Enrollment::sole();
    [$same, $created] = app(EnrollmentWriter::class)->createFromApi($school, $tokenHash, $winner->external_reference === 'purchase-1' ? $inputs[0] : $inputs[1]);
    expect($same->id)->toBe($winner->id)->and($created)->toBeFalse();
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('concurrent redemptions of the same document grant only one free benefit', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $course = Course::factory()->for($producer)->create();
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        Content::factory()->for($course)->freeVideo()->create();
    }
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id, 'enabled' => true]);
    $package = LicensingPackage::factory()->free()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
    $activation = app(LicenseActivation::class);
    foreach ([1, 2] as $index) {
        $activation->requestFree($offer, $package->id, ['name' => 'Escola '.$index, 'email' => 'buyer'.$index.'@example.test', 'phone' => '2799999000'.$index, 'document' => '52998224725']);
    }
    $tokens = DB::table('licensing_orders')->orderBy('id')->pluck('id')->map(fn (int $id): string => $activation->issue($id))->all();
    $results = raceLicensingOperations(array_map(fn (string $token): Closure => fn (): int => app(LicenseActivation::class)->activate($token, null, ['password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123'])[0]->id, $tokens));
    expect(collect($results)->where('ok', true)->count())->toBe(1)->and(DB::table('licensing_free_redemptions')->count())->toBe(1)->and(DB::table('license_credit_lots')->count())->toBe(1)->and(User::count())->toBe(1);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('concurrent addition of an origin and the first enrollment cannot create a retroactive license', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
    }
    $school = School::factory()->create(['enrollment_api_token_hash' => hash('sha256', 'api-test')]);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    if ($exclusive) {
        $first = pilotConcurrentLicense($course, $plan, $producer);
    } else {
        $first = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
        CourseLicense::factory()->create(['school_license_id' => $first->id, 'course_id' => $course->id, 'licensee_school_id' => $school->id]);
    }
    grantTestCredits($first, 1);
    $source = Course::factory()->for($producer)->create();
    Content::factory()->for($source)->freeVideo()->create();
    $offer = LicensingOffer::factory()->create(['source_course_id' => $source->id, 'producer_school_id' => $producer->id]);
    $second = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $school->id]);
    grantTestCredits($second, 1);
    $id = app(LicenseImport::class)->prepare($second, 'race-import', $course->id, null, true);
    $results = raceLicensingOperations([
        function () use ($id): string {
            app(LicenseImport::class)->run($id);

            return DB::table('licensing_imports')->find($id)->state;
        },
        fn (): int => app(EnrollmentWriter::class)->createFromApi(School::findOrFail($school->id), hash('sha256', 'api-test'), ['name' => 'Aluno teste', 'email' => 'student@example.test', 'whatsapp' => '27999990001', 'course_id' => $course->id, 'plan_id' => $plan->id, 'source' => 'api-test', 'external_reference' => 'purchase'])[0]->id,
    ]);
    expect($results[1]['ok'])->toBeTrue()->and(Enrollment::count())->toBe(1);
    $links = $course->courseLicenses()->count();
    expect(DB::table('license_credit_uses')->count())->toBe($links)->and($links)->toBe($results[0]['value'] === 'complete' ? 2 : 1);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('certificate finalization and cancellation serialize on the same school in both arrival orders', function (int $firstWorker): void {
    fakeSchoolStorage();
    config(['app.url' => 'https://eduflow.example.test']);
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $license = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
    CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $school->id, 'course_id' => $course->id]);
    grantTestCredits($license, 1);
    $enrollment = Enrollment::factory()->for($course)->for($plan)->create();
    $enrollment->lead->forceFill(['password' => Hash::make('SyntheticPassword123'), 'must_change_password' => false])->save();
    app(CreditLedger::class)->consume($enrollment);
    $writer = app(CourseRecordWriter::class);
    $image = imagecreate(1000, 700);
    imagecolorallocate($image, 255, 255, 255);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    $certificate = $writer->save($course, Certificate::class, ['title' => 'Certificado de teste', 'hours' => 40, 'requirements' => 'Conclusão do curso', 'status' => 'published', 'plan_ids' => [$plan->id], 'model_image_path' => app(CourseFiles::class)->store(UploadedFile::fake()->image('modelo.png'), $course, 'certificates'), 'template_front_path' => UploadedFile::fake()->createWithContent('frente.png', $png)]);
    $text = ['page' => 'front', 'x' => 0.08, 'width' => 0.65, 'font_ratio' => 0.025, 'align' => 'left', 'color' => '#172033'];
    $layout = ['student_name' => $text + ['y' => 0.2], 'cpf' => $text + ['y' => 0.4], 'start_date' => $text + ['y' => 0.55], 'completion_date' => $text + ['y' => 0.7], 'qr_code' => ['page' => 'front', 'x' => 0.76, 'y' => 0.3, 'size' => 0.23]];
    $certificate = $writer->save($course, Certificate::class, ['issue_enabled' => true, 'layout_map' => $layout], $certificate);
    $issuer = app(CertificateIssuer::class);
    $revision = $issuer->conference($enrollment->lead->fresh(), $course, $certificate)['revision'];
    $results = raceLicensingOperations([
        fn (): int => app(CertificateIssuer::class)->issue($enrollment->lead->fresh(), $course->fresh(), $certificate->fresh(), $revision)->id,
        fn (): string => app(EnrollmentWriter::class)->cancel($admin, $enrollment, 'Teste concorrente')[0]['outcome'],
    ], $school->id, $firstWorker);
    expect($results[1]['ok'])->toBeTrue()->and($enrollment->fresh()->status)->toBe('cancelled');
    if ($firstWorker === 0) {
        expect($results[0]['ok'])->toBeTrue()->and($results[1]['value'])->toBe('retained')->and(app(LicenseBalance::class)->balance($license))->toBe(0);
    } else {
        expect($results[0]['ok'])->toBeFalse()->and($results[1]['value'])->toBe('recovered')->and(app(LicenseBalance::class)->balance($license))->toBe(1);
    }
})->with([0, 1]);

test('concurrent authenticated payment delivery and activation each produce one effect', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    config(['eduflow.licensing.paid_provider_verified' => true]);
    $secret = str_repeat('synthetic-secret-', 3);
    $producer = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'concurrent-account', 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
    }
    $course = Course::factory()->for($producer)->create();
    if ($exclusive) {
        Content::factory()->for($course)->freeVideo()->create();
    }
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id, 'enabled' => true]);
    $package = LicensingPackage::factory()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
    PaymentOfferMapping::factory()->create(['school_id' => $producer->id, 'purpose' => 'licensing', 'plan_id' => null, 'licensing_package_id' => $package->id, 'external_offer_id' => 'PAC20']);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $producer->id, 'enabled' => true]);
    $json = json_encode(['event' => 'approved', 'event_id' => 'concurrent-event', 'transaction' => ['code' => 'concurrent-payment', 'currency' => 'BRL'], 'customer' => ['name' => 'Comprador de teste', 'email' => 'payment@example.test'], 'items' => [['line_id' => 'line', 'offer_id' => 'PAC20', 'amount_cents' => 19700]]], JSON_THROW_ON_ERROR);
    $receive = fn (): array => DB::transaction(fn () => app(LicensingPaymentEvents::class)->receive($webhook, School::lockForUpdate()->findOrFail($producer->id), $json, hash_hmac('sha256', $json, $secret)), 3);
    $results = raceLicensingOperations([$receive, $receive]);
    expect(collect($results)->where('ok', true)->count())->toBe(2)->and(DB::table('licensing_events')->count())->toBe(1)->and(DB::table('licensing_orders')->count())->toBe(1)->and(DB::table('licensing_order_items')->count())->toBe(1);
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);
    $claim = fn (): int => app(LicenseActivation::class)->activate($token, null, ['password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123'])[0]->id;
    $results = raceLicensingOperations([$claim, $claim]);
    expect(collect($results)->where('ok', true)->count())->toBe(1)->and(User::count())->toBe(1)->and(SchoolLicense::count())->toBe(1)->and(DB::table('license_credit_lots')->count())->toBe(1)->and(app(LicenseBalance::class)->balance(SchoolLicense::sole()))->toBe(20);
})->with(['legacy' => false, 'exclusive pilot' => true]);
