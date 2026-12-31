<?php

use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\CertificateMedia;
use App\Services\CreditLedger;
use App\Services\SchoolStorage;
use Filament\Facades\Filament;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SchoolStorageFake;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function managedCourse(): array
{
    $user = User::factory()->create(['is_superadmin' => true]);
    $course = Course::factory()->create();
    test()->actingAs($user);

    return [$course, $user];
}

function setAdminPanel(): void
{
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::bootCurrentPanel();
}

function fakeSchoolStorage(bool $configureNewSchools = true): SchoolStorageFake
{
    $storage = new SchoolStorageFake;
    app()->instance(SchoolStorage::class, $storage);
    if ($configureNewSchools) {
        School::created(fn (School $school) => SchoolStorageSetting::factory()->for($school)->create());
    }

    return $storage;
}

function schoolMediaDisk(Course|School $owner): FilesystemAdapter
{
    $storage = app(SchoolStorage::class);

    return $storage->disk($storage->requireSettings($owner instanceof Course ? $owner->school_id : $owner->id));
}

function visualPageUrl(Course $course, Content $content, ContentPage $page, array $query = []): string
{
    return route('public.material.page', ['school' => $course->school->slug, 'course' => $course->slug, 'content' => $content->id, 'page' => $page->id] + $query + ['v' => $content->file_version]);
}

function grantTestCredits(SchoolLicense $license, int $quantity, ?int $validity = null): int
{
    $package = LicensingPackage::factory()->create(['offer_id' => $license->offer_id, 'quantity' => $quantity]);
    $order = DB::table('licensing_orders')->insertGetId(['producer_school_id' => $license->producer_school_id, 'integration_account_key' => 'synthetic', 'transaction_key' => (string) Str::uuid(), 'source' => 'paid', 'target_school_id' => $license->licensee_school_id]);
    $item = DB::table('licensing_order_items')->insertGetId(['order_id' => $order, 'item_key' => 'one', 'offer_id' => $license->offer_id, 'package_id' => $package->id, 'quantity' => $quantity, 'state' => 'approved', 'snapshot' => json_encode(['recovery_policy' => LicensingOffer::DEFAULT_RECOVERY_POLICY, 'validity_days' => $validity, 'is_free' => false])]);
    app(CreditLedger::class)->grant($license, $item);

    return $item;
}

function configureSchoolCertificate(School $school, bool $withBack = false): School
{
    if ($school->refresh()->certificate_template_front_path && (! $withBack || $school->certificate_template_back_path)) {
        return $school;
    }
    $media = app(CertificateMedia::class);
    $settings = app(SchoolStorage::class)->requireBrand($school->id);
    $art = UploadedFile::fake()->image('modelo.png', 1000, 700)->get();
    $text = ['page' => 'front', 'x' => 0.08, 'width' => 0.65, 'font_ratio' => 0.025, 'align' => 'center', 'color' => '#172033'];
    $school->certificate_layout_map = [
        'student_name' => $text + ['y' => 0.2], 'course_certificate_title' => $text + ['y' => 0.4],
        'hours' => $text + ['y' => 0.6], 'qr_code' => ['page' => 'front', 'x' => 0.76, 'y' => 0.3, 'size' => 0.23],
    ];
    foreach ($withBack ? ['front', 'back'] : ['front'] as $side) {
        $path = $media->path($school, 'templates');
        $media->write($settings, $path, $art);
        $school->{'certificate_template_'.$side.'_path'} = $path;
    }
    $school->save();

    return $school;
}
