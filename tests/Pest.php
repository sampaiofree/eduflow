<?php

use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Services\SchoolStorage;
use Filament\Facades\Filament;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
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

function fakeSchoolStorage(bool $configure = true, bool $fakePurge = true): SchoolStorageFake
{
    $storage = new SchoolStorageFake;
    app()->instance(SchoolStorage::class, $storage);
    if ($configure) {
        config([
            'eduflow.media_url' => 'https://assets.example.test',
            'eduflow.media_zone_id' => str_repeat('a', 32),
            'eduflow.media_purge_token' => 'fake-purge-token',
            'filesystems.disks.r2_media.bucket' => 'public-media',
            'filesystems.disks.r2_media.endpoint' => 'https://central.r2.cloudflarestorage.com',
            'filesystems.disks.r2_media.key' => 'fake-key',
            'filesystems.disks.r2_media.secret' => 'fake-secret',
        ]);
        if ($fakePurge) {
            Http::fake([mediaPurgeEndpoint() => Http::response(['success' => true])]);
        }
    } else {
        config(['eduflow.media_url' => null]);
    }

    return $storage;
}

function mediaPurgeEndpoint(): string
{
    return 'https://api.cloudflare.com/client/v4/zones/'.str_repeat('a', 32).'/purge_cache';
}

function schoolMediaDisk(Course|School $owner): FilesystemAdapter
{
    return app(SchoolStorage::class)->disk();
}

function cdnUrl(string $path): string
{
    return 'https://assets.example.test/'.$path;
}
