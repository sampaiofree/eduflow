<?php

use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\SchoolStorage;
use Filament\Facades\Filament;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
