<?php

use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\CreditLedger;
use App\Services\LicenseBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('a shared license debit is atomic across origins and repeats do not consume again', function (): void {
    $school = School::factory()->create();
    $course = Course::factory()->for($school)->create();
    $licenses = SchoolLicense::factory()->count(3)->create(['licensee_school_id' => $school->id]);
    foreach ($licenses as $index => $license) {
        CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $school->id, 'course_id' => $course->id]);
        grantTestCredits($license, [20, 15, 10][$index]);
    }
    $ledger = app(CreditLedger::class);
    $balance = app(LicenseBalance::class);
    expect($balance->capacity($course))->toBe(10);
    $isolated = Course::factory()->for($school)->create();
    CourseLicense::factory()->create(['school_license_id' => $licenses[2]->id, 'licensee_school_id' => $school->id, 'course_id' => $isolated->id]);
    $ledger->consume(Enrollment::factory()->create(['course_id' => $isolated->id]));
    expect($balance->capacity($course))->toBe(9);
    $enrollments = Enrollment::factory()->count(9)->create(['course_id' => $course->id]);
    foreach ($enrollments as $enrollment) {
        $ledger->consume($enrollment);
    }
    $ledger->consume($enrollments->last());
    expect($balance->capacity($course))->toBe(0)->and($licenses->map(fn ($license) => $balance->balance($license))->all())->toBe([11, 6, 0]);
    $extra = Enrollment::factory()->create(['course_id' => $course->id]);
    expect(fn () => $ledger->consume($extra))->toThrow(ValidationException::class);
    expect(DB::table('license_credit_uses')->where('enrollment_id', $extra->id)->count())->toBe(0);
});

test('reversals open debt only for used units and repurchases compensate without an extra debit', function (): void {
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    $ledger = app(CreditLedger::class);
    $balance = app(LicenseBalance::class);
    $item = grantTestCredits($license, 50);
    foreach (Enrollment::factory()->count(20)->create(['course_id' => $link->course_id]) as $enrollment) {
        $ledger->consume($enrollment);
    }
    expect($balance->balance($license))->toBe(30);
    $ledger->reverse($item);
    $ledger->reverse($item);
    expect($balance->balance($license))->toBe(-20);
    $second = grantTestCredits($license, 50);
    $ledger->grant($license, $second);
    expect($balance->balance($license))->toBe(30)->and((int) DB::table('license_credit_entries')->where('license_id', $license->id)->sum('delta'))->toBe(30);
    $ledger->reverse($second);
    expect($balance->balance($license))->toBe(-20)->and(DB::table('license_credit_debts')->where('license_id', $license->id)->where('resolution', 'open')->count())->toBe(20);
});

test('recovery renews only the used credit and honors the limit', function (): void {
    $this->travelTo(now()->setDate(2027, 6, 30)->startOfDay());
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    $ledger = app(CreditLedger::class);
    grantTestCredits($license, 1, 1);
    $enrollment = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger->consume($enrollment);
    $this->travel(3)->days();
    $ledger->recover($enrollment);
    $ledger->recover($enrollment);
    expect(app(LicenseBalance::class)->balance($license))->toBe(1);
    $next = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger->consume($next);
    $ledger->recover($next);
    expect(app(LicenseBalance::class)->balance($license))->toBe(0);
});

test('the nearest expiration is consumed first and expired available units never fund a new enrollment', function (): void {
    $this->travelTo(Carbon::parse('2027-06-01 12:00:00', 'UTC'));
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    grantTestCredits($license, 1);
    $short = grantTestCredits($license, 1, 1);
    $long = grantTestCredits($license, 1, 10);
    $ledger = app(CreditLedger::class);
    $student = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger->consume($student);
    $lot = DB::table('license_credit_uses')->join('license_credit_units', 'license_credit_units.id', '=', 'license_credit_uses.unit_id')->join('license_credit_lots', 'license_credit_lots.id', '=', 'license_credit_units.lot_id')->where('enrollment_id', $student->id)->value('order_item_id');
    expect($lot)->toBe($short);
    $this->travel(12)->days();
    $next = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger->consume($next);
    $ledger->expire($license);
    expect(DB::table('license_credit_units')->where('lot_id', DB::table('license_credit_lots')->where('order_item_id', $long)->value('id'))->value('state'))->toBe('expired')->and(app(LicenseBalance::class)->balance($license))->toBe(0);
});

test('the ten day recovery window is inclusive in the commercial timezone', function (): void {
    $this->travelTo(Carbon::parse('2027-06-01 12:00:00', 'America/Sao_Paulo'));
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    grantTestCredits($license, 2);
    $ledger = app(CreditLedger::class);
    [$first, $second] = Enrollment::factory()->count(2)->create(['course_id' => $link->course_id]);
    $ledger->consume($first);
    $ledger->consume($second);
    $this->travelTo(Carbon::parse('2027-06-11 23:59:59', 'America/Sao_Paulo'));
    expect($ledger->recover($first)[0]['outcome'])->toBe('recovered');
    $this->travelTo(Carbon::parse('2027-06-12 00:00:00', 'America/Sao_Paulo'));
    expect($ledger->recover($second)[0]['outcome'])->toBe('retained')->and(app(LicenseBalance::class)->balance($license))->toBe(1);
});

test('finalized and disabled certificates block recovery but a draft does not', function (): void {
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    grantTestCredits($license, 3);
    $ledger = app(CreditLedger::class);
    foreach (['issued', 'disabled', 'draft'] as $state) {
        $enrollment = Enrollment::factory()->create(['course_id' => $link->course_id]);
        $ledger->consume($enrollment);
        IssuedCertificate::factory()->create(['enrollment_id' => $enrollment->id, 'status' => $state]);
        expect($ledger->recover($enrollment)[0]['outcome'])->toBe($state === 'draft' ? 'recovered' : 'retained');
    }
    expect(app(LicenseBalance::class)->balance($license))->toBe(1);
});

test('a reversal excludes the units that expired without use', function (): void {
    $this->travelTo(Carbon::parse('2027-06-01 12:00:00', 'UTC'));
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    $item = grantTestCredits($license, 50, 1);
    $ledger = app(CreditLedger::class);
    foreach (Enrollment::factory()->count(20)->create(['course_id' => $link->course_id]) as $enrollment) {
        $ledger->consume($enrollment);
    }
    DB::table('license_credit_units')->where('license_id', $license->id)->where('state', 'available')->where('ordinal', '>', 45)->update(['expires_at' => now()->addDays(30), 'recovery_count' => 1]);
    $this->travel(3)->days();
    $ledger->expire($license);
    expect(app(LicenseBalance::class)->balance($license))->toBe(5);
    $ledger->reverse($item);
    expect(app(LicenseBalance::class)->balance($license))->toBe(-20)->and((int) DB::table('license_credit_entries')->where('license_id', $license->id)->sum('delta'))->toBe(-20);
});

test('suspension preserves the remaining validity and recovered credits are frozen until reactivation', function (): void {
    config(['eduflow.licensing.enabled' => true]);
    $this->travelTo(Carbon::parse('2027-06-01 12:00:00', 'UTC'));
    $license = SchoolLicense::factory()->create();
    $producer = $license->producer;
    $producer->forceFill(['licensing_producer_enabled' => true])->save();
    $this->actingAs(User::factory()->hasAttached($producer)->create());
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    grantTestCredits($license, 2, 3);
    $ledger = app(CreditLedger::class);
    $enrollment = Enrollment::factory()->create(['course_id' => $link->course_id]);
    $ledger->consume($enrollment);
    $ledger->suspend($license, 'Pausa de demonstração');
    $ledger->suspend($license, 'Repetição');
    $this->travel(5)->days();
    $ledger->recover($enrollment);
    $ledger->expire($license);
    expect(app(LicenseBalance::class)->available($license->fresh()))->toBe(0)->and(app(LicenseBalance::class)->balance($license->fresh()))->toBe(2);
    $ledger->reactivate($license);
    $ledger->reactivate($license);
    expect(app(LicenseBalance::class)->available($license->fresh()))->toBe(2)->and(DB::table('licensing_audits')->where('license_id', $license->id)->count())->toBe(2);
});

test('recoveries apply the four expiry examples from the MVP calendar', function (): void {
    $this->travelTo(Carbon::parse('2027-06-29 10:00:00', 'America/Sao_Paulo'));
    $license = SchoolLicense::factory()->create();
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id]);
    grantTestCredits($license, 4);
    $initial = ['2027-07-01', '2027-07-06', '2027-08-01', null];
    foreach ($initial as $index => $date) {
        DB::table('license_credit_units')->where('license_id', $license->id)->where('ordinal', $index + 1)->update(['expires_at' => $date ? Carbon::parse($date, 'America/Sao_Paulo')->utc() : null]);
    }
    $ledger = app(CreditLedger::class);
    $enrollments = Enrollment::factory()->count(4)->create(['course_id' => $link->course_id]);
    foreach ($enrollments as $enrollment) {
        $ledger->consume($enrollment);
    }
    $this->travelTo(Carbon::parse('2027-07-03 10:00:00', 'America/Sao_Paulo'));
    foreach ($enrollments as $enrollment) {
        $ledger->recover($enrollment);
    }
    $dates = DB::table('license_credit_units')->where('license_id', $license->id)->orderBy('ordinal')->pluck('expires_at')->map(fn ($date) => $date ? Carbon::parse($date, 'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->toDateString() : null)->all();
    expect($dates)->toBe(['2027-07-10', '2027-07-10', '2027-07-31', null]);
});
